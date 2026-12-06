<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Strictly restrict access to admin only
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login-admin.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/logger.php';

$activeTab = $_GET['tab'] ?? 'po'; // 'po' or 'suppliers'
$message = '';
$messageType = 'success';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. TAMBAH / EDIT SUPPLIER
    if ($action === 'save_supplier') {
        $id = (int)($_POST['supplier_id'] ?? 0);
        $code = trim($_POST['code'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $contact = trim($_POST['contact_person'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $status = $_POST['status'] ?? 'active';

        if (empty($code)) {
            $code = 'SUP-' . sprintf('%03d', rand(100, 999));
        }

        try {
            if ($id > 0) {
                $stmt = $pdo->prepare("
                    UPDATE `suppliers` 
                    SET `name` = ?, `contact_person` = ?, `phone` = ?, `email` = ?, `address` = ?, `category` = ?, `status` = ?
                    WHERE `id` = ?
                ");
                $stmt->execute([$name, $contact, $phone, $email, $address, $category, $status, $id]);
                logActivity('UPDATE_SUPPLIER', 'Pengadaan', "Memperbarui data supplier {$name} (#{$code})", 'info');
                $message = "Data supplier {$name} berhasil diperbarui.";
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO `suppliers` (`code`, `name`, `contact_person`, `phone`, `email`, `address`, `category`, `status`) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$code, $name, $contact, $phone, $email, $address, $category, $status]);
                logActivity('CREATE_SUPPLIER', 'Pengadaan', "Menambahkan supplier baru {$name} (#{$code})", 'info');
                $message = "Supplier baru {$name} berhasil ditambahkan.";
            }
        } catch (PDOException $e) {
            $message = "Gagal menyimpan supplier: " . $e->getMessage();
            $messageType = 'error';
        }
    }

    // 2. BUAT PURCHASE ORDER (PO) / CATAT BELANJA BAHAN
    elseif ($action === 'create_po') {
        $supplier_id = (int)($_POST['supplier_id'] ?? 0);
        $order_date = trim($_POST['order_date'] ?? date('Y-m-d'));
        $notes = trim($_POST['notes'] ?? '');
        $rawItems = json_decode($_POST['items_json'] ?? '[]', true);
        $directReceived = isset($_POST['direct_received']) && $_POST['direct_received'] == '1';

        if ($supplier_id > 0 && !empty($rawItems)) {
            try {
                $pdo->beginTransaction();

                // Generate PO / Nota Number
                $poCountToday = (int)$pdo->query("SELECT COUNT(*) FROM purchase_orders WHERE DATE(created_at) = CURDATE()")->fetchColumn() + 1;
                $poNumber = 'NOTA-' . date('Ymd') . '-' . sprintf('%03d', $poCountToday);

                $totalCost = 0;
                foreach ($rawItems as $it) {
                    $qty = (float)($it['qty'] ?? 1);
                    $cost = (float)($it['unit_cost'] ?? 0);
                    $totalCost += ($qty * $cost);
                }

                $status = $directReceived ? 'received' : 'ordered';
                $receivedDate = $directReceived ? date('Y-m-d H:i:s') : null;

                $stmt = $pdo->prepare("
                    INSERT INTO `purchase_orders` (`po_number`, `supplier_id`, `total_cost`, `status`, `order_date`, `received_date`, `notes`, `created_by`, `created_at`) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$poNumber, $supplier_id, $totalCost, $status, $order_date, $receivedDate, $notes, $_SESSION['user_id'] ?? 1]);
                $poId = $pdo->lastInsertId();

                $stmtItem = $pdo->prepare("
                    INSERT INTO `purchase_order_items` (`purchase_order_id`, `material_id`, `material_name`, `quantity`, `unit_cost`, `subtotal`) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                foreach ($rawItems as $it) {
                    $matId = (int)$it['material_id'];
                    $matName = trim($it['material_name']);
                    $qty = (float)$it['qty'];
                    $cost = (float)$it['unit_cost'];
                    $subtotal = $qty * $cost;
                    $stmtItem->execute([$poId, $matId, $matName, $qty, $cost, $subtotal]);

                    // Jika langsung diterima (pembelian langsung / direct purchase), langsung tambahkan stok bahan dapur
                    if ($directReceived) {
                        $curStmt = $pdo->prepare("SELECT current_stock, name FROM raw_materials WHERE id = ?");
                        $curStmt->execute([$matId]);
                        $mat = $curStmt->fetch(PDO::FETCH_ASSOC);

                        if ($mat) {
                            $prev = (float)$mat['current_stock'];
                            $next = $prev + $qty;

                            $updMat = $pdo->prepare("UPDATE raw_materials SET current_stock = ? WHERE id = ?");
                            $updMat->execute([$next, $matId]);

                            $movStmt = $pdo->prepare("
                                INSERT INTO `stock_movements` 
                                (`item_type`, `item_id`, `item_name`, `movement_type`, `quantity`, `previous_stock`, `new_stock`, `reference_no`, `notes`, `created_by`, `created_at`) 
                                VALUES ('raw_material', ?, ?, 'in', ?, ?, ?, ?, ?, ?, NOW())
                            ");
                            $movStmt->execute([
                                $matId,
                                $mat['name'],
                                $qty,
                                $prev,
                                $next,
                                $poNumber,
                                "Penerimaan pembelian bahan baku #{$poNumber}",
                                $_SESSION['user_id'] ?? 1
                            ]);
                        }
                    }
                }

                // Catat Jurnal Akuntansi otomatis jika langsung diterima
                if ($directReceived) {
                    require_once __DIR__ . '/../includes/accounting.php';
                    postJournalEntry(
                        $pdo,
                        $order_date,
                        'purchase_order',
                        $poId,
                        $poNumber,
                        "Pembelian Bahan Baku #{$poNumber}",
                        [
                            ['code' => '1140', 'debit' => (float)$totalCost, 'credit' => 0, 'memo' => "Stok bahan baku masuk dari {$poNumber}"],
                            ['code' => '1110', 'debit' => 0, 'credit' => (float)$totalCost, 'memo' => "Dibayar tunai dari kas toko {$poNumber}"]
                        ],
                        'Admin Pengadaan'
                    );
                }

                $pdo->commit();
                $suppName = $pdo->query("SELECT name FROM suppliers WHERE id = {$supplier_id}")->fetchColumn() ?: "Supplier";
                logActivity('CREATE_PO', 'Pengadaan', "Mencatat pembelian bahan baku #{$poNumber} dari {$suppName} senilai Rp " . number_format($totalCost, 0, ',', '.'), 'info');
                
                $message = $directReceived 
                    ? "Pembelian bahan #{$poNumber} dari {$suppName} berhasil dicatat dan stok persediaan telah diperbarui!" 
                    : "Pesanan pembelian #{$poNumber} berhasil dicatat dengan status Menunggu Penerimaan.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "Gagal mencatat pembelian: " . $e->getMessage();
                $messageType = 'error';
            }
        } else {
            $message = "Harap pilih mitra supplier dan minimal 1 jenis bahan baku.";
            $messageType = 'error';
        }
    }

    // 3. TERIMA BARANG PURCHASE ORDER (AUTO-STOCK IN)
    elseif ($action === 'receive_po') {
        $poId = (int)($_POST['po_id'] ?? 0);
        if ($poId > 0) {
            try {
                $pdo->beginTransaction();

                $poStmt = $pdo->prepare("SELECT * FROM purchase_orders WHERE id = ? FOR UPDATE");
                $poStmt->execute([$poId]);
                $po = $poStmt->fetch(PDO::FETCH_ASSOC);

                if ($po && $po['status'] === 'ordered') {
                    // Update status PO
                    $stmtUp = $pdo->prepare("UPDATE purchase_orders SET status = 'received', received_date = NOW() WHERE id = ?");
                    $stmtUp->execute([$poId]);

                    // Fetch PO Items to restock raw materials
                    $itemStmt = $pdo->prepare("SELECT * FROM purchase_order_items WHERE purchase_order_id = ?");
                    $itemStmt->execute([$poId]);
                    $poItems = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($poItems as $it) {
                        $matId = (int)$it['material_id'];
                        $qty = (float)$it['quantity'];

                        // Fetch current stock
                        $curStmt = $pdo->prepare("SELECT current_stock, name FROM raw_materials WHERE id = ?");
                        $curStmt->execute([$matId]);
                        $mat = $curStmt->fetch(PDO::FETCH_ASSOC);

                        if ($mat) {
                            $prev = (float)$mat['current_stock'];
                            $next = $prev + $qty;

                            // Update stock
                            $updMat = $pdo->prepare("UPDATE raw_materials SET current_stock = ? WHERE id = ?");
                            $updMat->execute([$next, $matId]);

                            // Insert stock movement
                            $movStmt = $pdo->prepare("
                                INSERT INTO `stock_movements` 
                                (`item_type`, `item_id`, `item_name`, `movement_type`, `quantity`, `previous_stock`, `new_stock`, `reference_no`, `notes`, `created_by`, `created_at`) 
                                VALUES ('raw_material', ?, ?, 'in', ?, ?, ?, ?, ?, ?, NOW())
                            ");
                            $movStmt->execute([
                                $matId,
                                $mat['name'],
                                $qty,
                                $prev,
                                $next,
                                $po['po_number'],
                                "Penerimaan Purchase Order #{$po['po_number']}",
                                $_SESSION['user_id'] ?? 1
                            ]);
                        }
                    }

                    // Pencatatan Jurnal Akuntansi Pengadaan (Debit: Persediaan Bahan Baku, Kredit: Hutang Usaha)
                    require_once __DIR__ . '/../includes/accounting.php';
                    postJournalEntry(
                        $pdo,
                        date('Y-m-d'),
                        'purchase_order',
                        $poId,
                        $po['po_number'],
                        "Penerimaan Bahan Baku PO #{$po['po_number']}",
                        [
                            ['code' => '1140', 'debit' => (float)$po['total_cost'], 'credit' => 0, 'memo' => "Stok bahan baku masuk PO {$po['po_number']}"],
                            ['code' => '2110', 'debit' => 0, 'credit' => (float)$po['total_cost'], 'memo' => "Hutang pembelian ke vendor PO {$po['po_number']}"]
                        ],
                        'Admin Pengadaan'
                    );

                    $pdo->commit();
                    logActivity('RECEIVE_PO', 'Pengadaan', "Menerima barang Purchase Order #{$po['po_number']}. Seluruh stok bahan baku telah disinkronkan ke gudang.", 'info');
                    $message = "Barang PO #{$po['po_number']} berhasil diterima! Stok gudang telah bertambah secara otomatis.";
                } else {
                    $pdo->rollBack();
                    $message = "PO tidak dapat diterima karena status sudah " . ($po['status'] ?? 'tidak diketahui');
                    $messageType = 'error';
                }
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "Gagal memproses penerimaan PO: " . $e->getMessage();
                $messageType = 'error';
            }
        }
    }

    // 4. BATALKAN PO
    elseif ($action === 'cancel_po') {
        $poId = (int)($_POST['po_id'] ?? 0);
        if ($poId > 0) {
            $stmt = $pdo->prepare("UPDATE purchase_orders SET status = 'cancelled' WHERE id = ? AND status = 'ordered'");
            $stmt->execute([$poId]);
            logActivity('CANCEL_PO', 'Pengadaan', "Membatalkan Purchase Order ID #{$poId}", 'warning');
            $message = "Purchase Order berhasil dibatalkan.";
        }
    }
}

// Fetch Suppliers
$suppliers = $pdo->query("SELECT * FROM suppliers ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Raw Materials
$rawMaterials = $pdo->query("SELECT * FROM raw_materials ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Purchase Orders
$poStatusFilter = trim($_GET['po_status'] ?? '');
$poWhere = ["1=1"];
$poParams = [];
if (!empty($poStatusFilter)) {
    $poWhere[] = "po.status = ?";
    $poParams[] = $poStatusFilter;
}
$poWhereSql = implode(" AND ", $poWhere);

$poSql = "
    SELECT po.*, s.name as supplier_name, s.phone as supplier_phone,
           COUNT(poi.id) as total_items_count
    FROM purchase_orders po
    JOIN suppliers s ON po.supplier_id = s.id
    LEFT JOIN purchase_order_items poi ON po.id = poi.purchase_order_id
    WHERE $poWhereSql
    GROUP BY po.id
    ORDER BY po.id DESC
";
$poStmt = $pdo->prepare($poSql);
$poStmt->execute($poParams);
$purchaseOrders = $poStmt->fetchAll(PDO::FETCH_ASSOC);

// Metrics
$totalPoMonth = (float)$pdo->query("SELECT COALESCE(SUM(total_cost), 0) FROM purchase_orders WHERE MONTH(order_date) = MONTH(CURDATE()) AND YEAR(order_date) = YEAR(CURDATE()) AND status != 'cancelled'")->fetchColumn();
$activePoCount = (int)$pdo->query("SELECT COUNT(*) FROM purchase_orders WHERE status = 'ordered'")->fetchColumn();
$completedPoCount = (int)$pdo->query("SELECT COUNT(*) FROM purchase_orders WHERE status = 'received'")->fetchColumn();
$totalSuppliersCount = count($suppliers);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengadaan &amp; Supply Chain - Donat Oyan Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin-sidebar.css?v=2.2">

    <style>
        :root {
            --bg-canvas: #FAF7F2;
            --card-bg: #FFFFFF;
            --brand-dark: #3B1E16;
            --brand-orange: #D95328;
            --brand-orange-hover: #BF441D;
            --text-main: #231815;
            --text-muted: #8E7C77;
            --border-subtle: #F0EAE1;
            --table-header-tint: #F7EFE6;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', -apple-system, sans-serif; }
        body { background-color: var(--bg-canvas); color: var(--text-main); min-height: 100vh; display: flex; overflow-x: hidden; }

        .main-content { flex: 1; padding: 30px 40px; overflow-y: auto; min-height: 100vh; }

        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px; }
        .page-title { font-size: 1.7em; font-weight: 800; color: var(--brand-dark); letter-spacing: -0.5px; }
        .page-subtitle { font-size: 0.9em; color: var(--text-muted); margin-top: 4px; }

        /* KPI Cards */
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 18px; margin-bottom: 28px; }
        .kpi-card { background: var(--card-bg); border-radius: 18px; padding: 20px 22px; border: 1px solid var(--border-subtle); box-shadow: 0 4px 20px rgba(59, 30, 22, 0.03); display: flex; align-items: center; gap: 16px; }
        .kpi-icon-box { width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .kpi-value { font-size: 1.55em; font-weight: 800; color: var(--brand-dark); line-height: 1.1; }
        .kpi-label { font-size: 0.82em; color: var(--text-muted); font-weight: 600; margin-top: 4px; }

        /* Tab Switcher */
        .tab-switcher { display: flex; gap: 8px; margin-bottom: 22px; border-bottom: 1px solid var(--border-subtle); padding-bottom: 14px; }
        .tab-btn { background: transparent; border: none; padding: 10px 20px; border-radius: 10px; font-size: 0.95em; font-weight: 700; color: var(--text-muted); cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; }
        .tab-btn.active { background: var(--brand-dark); color: #FFFFFF; }

        /* Tables & Cards */
        .content-card { background: var(--card-bg); border-radius: 18px; border: 1px solid var(--border-subtle); box-shadow: 0 4px 20px rgba(59, 30, 22, 0.03); overflow: hidden; margin-bottom: 30px; }
        .card-header-bar { padding: 18px 24px; border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        
        table.doyan-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9em; }
        table.doyan-table th { background: var(--table-header-tint); color: var(--brand-dark); font-weight: 700; padding: 14px 18px; font-size: 0.82em; text-transform: uppercase; border-bottom: 1px solid var(--border-subtle); white-space: nowrap; }
        table.doyan-table td { padding: 14px 18px; border-bottom: 1px solid #F8F4EE; color: var(--text-main); vertical-align: middle; }
        table.doyan-table tr:hover td { background-color: #FDFAF6; }

        /* Badges */
        .badge { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 20px; font-size: 0.78em; font-weight: 700; }
        .badge-ordered { background: #FEF3C7; color: #D97706; }
        .badge-received { background: #DCFCE7; color: #16A34A; }
        .badge-cancelled { background: #FEE2E2; color: #DC2626; }

        /* Action Buttons */
        .btn-action-primary { background: var(--brand-orange); color: #FFFFFF; border: none; padding: 9px 16px; border-radius: 10px; font-size: 0.88em; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
        .btn-action-primary:hover { background: var(--brand-orange-hover); }
        .btn-action-sm { padding: 6px 12px; border-radius: 8px; font-size: 0.8em; font-weight: 700; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }
        .btn-receive { background: #DCFCE7; color: #15803D; }
        .btn-receive:hover { background: #BBF7D0; }
        .btn-cancel { background: #FEE2E2; color: #B91C1C; }

        /* Alert Banner */
        .alert-banner { padding: 14px 20px; border-radius: 12px; margin-bottom: 22px; font-size: 0.9em; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .alert-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }

        /* Modal Styles */
        .modal-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(35, 24, 21, 0.6); backdrop-filter: blur(4px); display: none; align-items: center; justify-content: center; z-index: 99999; padding: 20px; }
        .modal-overlay.active { display: flex; }
        .modal-box { background: #FFFFFF; width: 100%; max-width: 680px; border-radius: 20px; box-shadow: 0 25px 60px rgba(0,0,0,0.25); overflow: hidden; animation: modalFadeIn 0.25s ease-out; }
        @keyframes modalFadeIn { from { opacity: 0; transform: translateY(15px); } to { opacity: 1; transform: translateY(0); } }
        .modal-header { padding: 20px 24px; border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; background: #FAF7F2; }
        .modal-body { padding: 24px; max-height: 75vh; overflow-y: auto; }
        .form-group { margin-bottom: 16px; }
        .form-label { font-size: 0.88em; font-weight: 700; color: var(--brand-dark); margin-bottom: 6px; display: block; }
        .form-input, .form-select { width: 100%; background: #FAF7F2; border: 1px solid var(--border-subtle); border-radius: 10px; padding: 10px 14px; font-size: 0.9em; outline: none; }
        .form-input:focus, .form-select:focus { border-color: var(--brand-orange); background: #FFFFFF; }
        .item-row { display: grid; grid-template-columns: 2fr 1fr 1.2fr auto; gap: 10px; align-items: center; margin-bottom: 10px; }
    </style>
</head>
<body>

    <!-- UNIFIED SIDEBAR -->
        <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Pengadaan &amp; Pembelian Bahan Baku</h1>
                <p class="page-subtitle">Pencatatan pesanan pembelian (*Purchase Orders*), manajemen mitra supplier pemasok, dan penerimaan stok dapur.</p>
            </div>
            <div>
                <?php if ($activeTab === 'po'): ?>
                    <button type="button" class="btn-action-primary" onclick="openCreatePoModal()">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        <span>+ Catat Pembelian Bahan</span>
                    </button>
                <?php else: ?>
                    <button type="button" class="btn-action-primary" onclick="openSupplierModal()">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        <span>+ Tambah Mitra Supplier</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert-banner <?php echo $messageType === 'success' ? 'alert-success' : 'alert-error'; ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <!-- KPI Metrics -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #E0F2FE; color: #0284C7;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
                </div>
                <div>
                    <div class="kpi-value">Rp <?php echo number_format($totalPoMonth, 0, ',', '.'); ?></div>
                    <div class="kpi-label">Total Pembelian Bulan Ini</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #FEF3C7; color: #D97706;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo $activePoCount; ?> Nota</div>
                    <div class="kpi-label">Menunggu Penerimaan</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #DCFCE7; color: #16A34A;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo $completedPoCount; ?> Nota</div>
                    <div class="kpi-label">Selesai Masuk Stok</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #F3E8FF; color: #7E22CE;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo $totalSuppliersCount; ?> Pemasok</div>
                    <div class="kpi-label">Mitra Supplier Aktif</div>
                </div>
            </div>
        </div>

        <!-- Tab Switcher -->
        <div class="tab-switcher">
            <a href="?tab=po" class="tab-btn <?php echo $activeTab === 'po' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                <span>Riwayat Pembelian (PO)</span>
            </a>
            <a href="?tab=suppliers" class="tab-btn <?php echo $activeTab === 'suppliers' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                <span>Mitra Supplier &amp; Pemasok</span>
            </a>
        </div>

        <?php if ($activeTab === 'po'): ?>
            <!-- TAB 1: PURCHASE ORDERS -->
            <div class="content-card">
                <div class="card-header-bar">
                    <div style="font-weight: 700; color: var(--brand-dark); font-size: 1.1em;">
                        Daftar Pesanan Pembelian Bahan Baku
                    </div>
                    <div style="display: flex; gap: 8px;">
                        <a href="?tab=po" class="btn-action-sm <?php echo empty($poStatusFilter) ? 'btn-receive' : ''; ?>" style="text-decoration:none;">Semua</a>
                        <a href="?tab=po&po_status=ordered" class="btn-action-sm <?php echo $poStatusFilter === 'ordered' ? 'btn-receive' : ''; ?>" style="text-decoration:none;">Dipesan</a>
                        <a href="?tab=po&po_status=received" class="btn-action-sm <?php echo $poStatusFilter === 'received' ? 'btn-receive' : ''; ?>" style="text-decoration:none;">Diterima</a>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="doyan-table">
                        <thead>
                            <tr>
                                <th>No. PO</th>
                                <th>Supplier / Vendor</th>
                                <th>Tgl Pesan</th>
                                <th>Total Biaya</th>
                                <th>Status</th>
                                <th>Tgl Diterima</th>
                                <th style="text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($purchaseOrders)): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 40px; color: var(--text-muted);">
                                        Belum ada Purchase Order (PO) yang tercatat.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($purchaseOrders as $po): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 800; font-family: 'Consolas', monospace; color: var(--brand-dark);">
                                                #<?php echo htmlspecialchars($po['po_number']); ?>
                                            </div>
                                            <div style="font-size: 0.8em; color: var(--text-muted);">
                                                <?php echo $po['total_items_count']; ?> jenis bahan
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-weight: 700; color: var(--brand-dark);">
                                                <?php echo htmlspecialchars($po['supplier_name']); ?>
                                            </div>
                                            <div style="font-size: 0.82em; color: var(--text-muted);">
                                                <?php echo htmlspecialchars($po['supplier_phone'] ?? '-'); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php echo date('d M Y', strtotime($po['order_date'])); ?>
                                        </td>
                                        <td>
                                            <strong style="color: var(--brand-dark);">Rp <?php echo number_format($po['total_cost'], 0, ',', '.'); ?></strong>
                                        </td>
                                        <td>
                                            <?php if ($po['status'] === 'ordered'): ?>
                                                <span class="badge badge-ordered">DIPESAN (IN TRANSIT)</span>
                                            <?php elseif ($po['status'] === 'received'): ?>
                                                <span class="badge badge-received">SELESAI DITERIMA</span>
                                            <?php else: ?>
                                                <span class="badge badge-cancelled">DIBATALKAN</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo !empty($po['received_date']) ? date('d M Y, H:i', strtotime($po['received_date'])) : '<span style="color:#A0AEC0;">-</span>'; ?>
                                        </td>
                                        <td style="text-align: right;">
                                            <?php if ($po['status'] === 'ordered'): ?>
                                                <form method="POST" style="display: inline-block;" onsubmit="return confirm('Konfirmasi bahwa barang PO #<?php echo $po['po_number']; ?> telah sampai di gudang?\n\nStok bahan baku akan bertambah otomatis.');">
                                                    <input type="hidden" name="action" value="receive_po">
                                                    <input type="hidden" name="po_id" value="<?php echo $po['id']; ?>">
                                                    <button type="submit" class="btn-action-sm btn-receive" title="Barang sampai & tambah stok gudang">
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                        <span>Terima Barang</span>
                                                    </button>
                                                </form>

                                                <form method="POST" style="display: inline-block; margin-left: 4px;" onsubmit="return confirm('Yakin ingin membatalkan PO ini?');">
                                                    <input type="hidden" name="action" value="cancel_po">
                                                    <input type="hidden" name="po_id" value="<?php echo $po['id']; ?>">
                                                    <button type="submit" class="btn-action-sm btn-cancel">Batal</button>
                                                </form>
                                            <?php else: ?>
                                                <span style="font-size: 0.82em; color: var(--text-muted); font-weight: 600;">Arsip Selesai</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php else: ?>
            <!-- TAB 2: SUPPLIERS LIST -->
            <div class="content-card">
                <div class="card-header-bar">
                    <div style="font-weight: 700; color: var(--brand-dark); font-size: 1.1em;">
                        Daftar Vendor &amp; Supplier Bahan Baku
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="doyan-table">
                        <thead>
                            <tr>
                                <th>Kode Vendor</th>
                                <th>Nama Perusahaan</th>
                                <th>Kontak Person</th>
                                <th>Telepon / Email</th>
                                <th>Kategori Bahan</th>
                                <th>Status</th>
                                <th style="text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($suppliers as $sup): ?>
                                <tr>
                                    <td>
                                        <span style="font-weight: 800; font-family: 'Consolas', monospace; color: var(--brand-dark);">
                                            #<?php echo htmlspecialchars($sup['code']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="font-weight: 700; color: var(--brand-dark);"><?php echo htmlspecialchars($sup['name']); ?></div>
                                        <div style="font-size: 0.8em; color: var(--text-muted); max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <?php echo htmlspecialchars($sup['address'] ?? '-'); ?>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($sup['contact_person'] ?? '-'); ?></td>
                                    <td>
                                        <div><?php echo htmlspecialchars($sup['phone'] ?? '-'); ?></div>
                                        <div style="font-size: 0.8em; color: var(--text-muted);"><?php echo htmlspecialchars($sup['email'] ?? '-'); ?></div>
                                    </td>
                                    <td><span class="badge" style="background:#F1F5F9; color:#475569;"><?php echo htmlspecialchars($sup['category'] ?? 'Umum'); ?></span></td>
                                    <td>
                                        <?php if ($sup['status'] === 'active'): ?>
                                            <span class="badge badge-received">AKTIF</span>
                                        <?php else: ?>
                                            <span class="badge badge-cancelled">NON-AKTIF</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <button type="button" class="btn-action-sm btn-receive" onclick="editSupplier(<?php echo htmlspecialchars(json_encode($sup), ENT_QUOTES, 'UTF-8'); ?>)">
                                            Edit
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Modal Buat Purchase Order (PO) / Pembelian Bahan -->
    <div class="modal-overlay" id="createPoModal" onclick="handlePoModalOverlay(event)">
        <div class="modal-box">
            <div class="modal-header">
                <div>
                    <h3 style="font-size: 1.2em; font-weight: 800; color: var(--brand-dark);">Pencatatan Pembelian Bahan Baku</h3>
                    <p style="font-size: 0.82em; color: var(--text-muted);">Pencatatan penerimaan bahan baku dapur dan mutasi pengeluaran kas persediaan</p>
                </div>
                <button type="button" onclick="closeCreatePoModal()" style="background: none; border: none; font-size: 1.4em; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>
            <form method="POST" id="formCreatePo" onsubmit="submitPoForm(event)">
                <input type="hidden" name="action" value="create_po">
                <input type="hidden" name="items_json" id="poItemsJson">

                <div class="modal-body">
                    <!-- Direct Purchase Option -->
                    <div style="background: #ECFDF5; border: 1px solid #A7F3D0; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px;">
                        <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; margin: 0;">
                            <input type="checkbox" name="direct_received" value="1" checked style="margin-top: 3px; accent-color: #10B981; width: 18px; height: 18px;">
                            <div>
                                <div style="font-weight: 700; color: #065F46; font-size: 0.9em;">Pembelian Langsung / Direct Purchase (Stok Dapur &amp; Kas Otomatis Terupdate)</div>
                                <div style="font-size: 0.78em; color: #047857; margin-top: 2px;">
                                    Bahan baku langsung diterima di dapur toko. Saldo persediaan bahan baku bertambah dan kas toko terpotong otomatis.
                                </div>
                            </div>
                        </label>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Pilih Mitra Supplier / Toko Pemasok *</label>
                        <select name="supplier_id" class="form-select" required>
                            <option value="">-- Pilih Supplier Pemasok --</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?> (<?php echo htmlspecialchars($s['category'] ?? ''); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label">Tanggal Pembelian *</label>
                            <input type="date" name="order_date" class="form-input" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Catatan Nota / Faktur</label>
                            <input type="text" name="notes" class="form-input" placeholder="Contoh: Pembelian tunai bahan baku">
                        </div>
                    </div>

                    <div style="margin-top: 15px; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center;">
                        <label class="form-label" style="margin: 0;">Rincian Bahan Baku yang Dibeli *</label>
                        <button type="button" class="btn-action-sm btn-receive" onclick="addPoItemRow()">+ Tambah Baris Bahan</button>
                    </div>

                    <div id="poItemsContainer">
                        <!-- Populated by JavaScript -->
                    </div>

                    <div style="background: #FAF7F2; padding: 14px 18px; border-radius: 12px; margin-top: 16px; display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-weight: 700; color: var(--brand-dark);">Total Estimasi Biaya Pembelian:</span>
                        <span style="font-size: 1.25em; font-weight: 800; color: var(--brand-orange);" id="poGrandTotalText">Rp 0</span>
                    </div>
                </div>

                <div style="padding: 16px 24px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: flex-end; gap: 10px; background: #FAF7F2;">
                    <button type="button" onclick="closeCreatePoModal()" class="btn-action-sm" style="background:#E2E8F0; color:#334155;">Batal</button>
                    <button type="submit" class="btn-action-primary">Simpan &amp; Perbarui Stok Dapur</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Tambah / Edit Supplier -->
    <div class="modal-overlay" id="supplierModal" onclick="handleSupplierModalOverlay(event)">
        <div class="modal-box" style="max-width: 520px;">
            <div class="modal-header">
                <div>
                    <h3 style="font-size: 1.2em; font-weight: 800; color: var(--brand-dark);" id="supModalTitle">Tambah Mitra Supplier</h3>
                    <p style="font-size: 0.82em; color: var(--text-muted);">Informasi vendor bahan baku & kemasan</p>
                </div>
                <button type="button" onclick="closeSupplierModal()" style="background: none; border: none; font-size: 1.4em; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="save_supplier">
                <input type="hidden" name="supplier_id" id="supFormId" value="0">

                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Nama Perusahaan / Toko *</label>
                        <input type="text" name="name" id="supFormName" class="form-input" required placeholder="PT Gandum Perkasa">
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label">Nama Kontak (PIC)</label>
                            <input type="text" name="contact_person" id="supFormContact" class="form-input" placeholder="Pak Budi">
                        </div>
                        <div class="form-group">
                            <label class="form-label">No. Telepon / WhatsApp *</label>
                            <input type="text" name="phone" id="supFormPhone" class="form-input" required placeholder="081234567890">
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" id="supFormEmail" class="form-input" placeholder="sales@vendor.com">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Kategori Bahan</label>
                            <input type="text" name="category" id="supFormCategory" class="form-input" placeholder="Tepung / Cokelat / Kemasan">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Alamat Kantor / Pabrik</label>
                        <textarea name="address" id="supFormAddress" class="form-input" rows="2" placeholder="Jl. Industri No..."></textarea>
                    </div>
                </div>

                <div style="padding: 16px 24px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: flex-end; gap: 10px; background: #FAF7F2;">
                    <button type="button" onclick="closeSupplierModal()" class="btn-action-sm" style="background:#E2E8F0; color:#334155;">Batal</button>
                    <button type="submit" class="btn-action-primary">Simpan Supplier</button>
                </div>
            </form>
        </div>
    </div>

    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>

    <script>
        const rawMaterialsList = <?php echo json_encode($rawMaterials); ?>;

        function openCreatePoModal() {
            const container = document.getElementById('poItemsContainer');
            container.innerHTML = '';
            addPoItemRow();
            document.getElementById('createPoModal').classList.add('active');
        }

        function closeCreatePoModal() {
            document.getElementById('createPoModal').classList.remove('active');
        }

        function handlePoModalOverlay(e) {
            if (e.target.id === 'createPoModal') closeCreatePoModal();
        }

        let poRowCounter = 0;
        function addPoItemRow() {
            poRowCounter++;
            const container = document.getElementById('poItemsContainer');
            const rowId = `po-row-${poRowCounter}`;

            const row = document.createElement('div');
            row.className = 'item-row';
            row.id = rowId;

            let optionsHtml = '<option value="">-- Pilih Bahan --</option>';
            rawMaterialsList.forEach(m => {
                optionsHtml += `<option value="${m.id}" data-name="${m.name}" data-unit="${m.unit}" data-cost="${m.cost_per_unit}">${m.name} (${m.unit})</option>`;
            });

            row.innerHTML = `
                <select class="form-select po-mat-select" onchange="handlePoMatChange(this)" required>
                    ${optionsHtml}
                </select>
                <input type="number" class="form-input po-qty-input" min="0.1" step="any" placeholder="Qty" value="1" oninput="calculatePoTotal()" required>
                <input type="number" class="form-input po-cost-input" min="0" placeholder="Harga Beli" value="0" oninput="calculatePoTotal()" required>
                <button type="button" style="background:none; border:none; color:#DC2626; cursor:pointer; font-size:1.2em;" onclick="removePoRow('${rowId}')" title="Hapus baris">&times;</button>
            `;
            container.appendChild(row);
            calculatePoTotal();
        }

        function removePoRow(rowId) {
            const container = document.getElementById('poItemsContainer');
            if (container.children.length <= 1) {
                alert('Purchase Order minimal harus memiliki 1 item bahan!');
                return;
            }
            const el = document.getElementById(rowId);
            if (el) el.remove();
            calculatePoTotal();
        }

        function handlePoMatChange(select) {
            const row = select.closest('.item-row');
            const opt = select.options[select.selectedIndex];
            const cost = opt.getAttribute('data-cost') || 0;
            const costInput = row.querySelector('.po-cost-input');
            if (costInput) costInput.value = cost;
            calculatePoTotal();
        }

        function calculatePoTotal() {
            const rows = document.querySelectorAll('.item-row');
            let total = 0;
            rows.forEach(r => {
                const qty = parseFloat(r.querySelector('.po-qty-input')?.value || 0);
                const cost = parseFloat(r.querySelector('.po-cost-input')?.value || 0);
                total += (qty * cost);
            });
            document.getElementById('poGrandTotalText').textContent = 'Rp ' + total.toLocaleString('id-ID');
        }

        function submitPoForm(e) {
            e.preventDefault();
            const rows = document.querySelectorAll('.item-row');
            const items = [];
            for (let r of rows) {
                const sel = r.querySelector('.po-mat-select');
                const opt = sel.options[sel.selectedIndex];
                const matId = sel.value;
                const matName = opt.getAttribute('data-name');
                const qty = parseFloat(r.querySelector('.po-qty-input').value || 0);
                const unitCost = parseFloat(r.querySelector('.po-cost-input').value || 0);

                if (!matId) {
                    alert('Harap pilih bahan baku pada setiap baris PO!');
                    return;
                }
                items.push({ material_id: matId, material_name: matName, qty: qty, unit_cost: unitCost });
            }

            document.getElementById('poItemsJson').value = JSON.stringify(items);
            document.getElementById('formCreatePo').submit();
        }

        // Supplier Modal
        function openSupplierModal() {
            document.getElementById('supModalTitle').textContent = 'Tambah Mitra Supplier';
            document.getElementById('supFormId').value = '0';
            document.getElementById('supFormName').value = '';
            document.getElementById('supFormContact').value = '';
            document.getElementById('supFormPhone').value = '';
            document.getElementById('supFormEmail').value = '';
            document.getElementById('supFormCategory').value = '';
            document.getElementById('supFormAddress').value = '';
            document.getElementById('supplierModal').classList.add('active');
        }

        function editSupplier(s) {
            document.getElementById('supModalTitle').textContent = 'Edit Data Supplier';
            document.getElementById('supFormId').value = s.id;
            document.getElementById('supFormName').value = s.name;
            document.getElementById('supFormContact').value = s.contact_person || '';
            document.getElementById('supFormPhone').value = s.phone || '';
            document.getElementById('supFormEmail').value = s.email || '';
            document.getElementById('supFormCategory').value = s.category || '';
            document.getElementById('supFormAddress').value = s.address || '';
            document.getElementById('supplierModal').classList.add('active');
        }

        function closeSupplierModal() {
            document.getElementById('supplierModal').classList.remove('active');
        }

        function handleSupplierModalOverlay(e) {
            if (e.target.id === 'supplierModal') closeSupplierModal();
        }
    </script>
</body>
</html>
