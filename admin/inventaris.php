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
require_once __DIR__ . '/../includes/accounting.php';

$activeTab = $_GET['tab'] ?? 'stock'; // 'stock', 'movements', 'opname'
$message = '';
$messageType = 'success';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. MANUAL STOCK IN / STOCK OUT (WASTE)
    if ($action === 'manual_adjust') {
        $itemType = $_POST['item_type'] ?? 'product'; // 'product' or 'raw_material'
        $itemId = (int)($_POST['item_id'] ?? 0);
        $moveType = $_POST['movement_type'] ?? 'in'; // 'in' or 'waste'
        $qty = (float)($_POST['quantity'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if ($itemId > 0 && $qty > 0) {
            try {
                $pdo->beginTransaction();

                if ($itemType === 'product') {
                    $stmt = $pdo->prepare("SELECT id, name, stock FROM products WHERE id = ? FOR UPDATE");
                    $stmt->execute([$itemId]);
                    $item = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($item) {
                        $prevStock = (float)$item['stock'];
                        $newStock = ($moveType === 'in') ? ($prevStock + $qty) : max(0, $prevStock - $qty);

                        $pdo->prepare("UPDATE products SET stock = ? WHERE id = ?")->execute([$newStock, $itemId]);

                        $ref = ($moveType === 'in') ? 'MANUAL-IN-' . date('YmdHis') : 'WASTE-' . date('YmdHis');
                        $pdo->prepare("
                            INSERT INTO `stock_movements` 
                            (`item_type`, `item_id`, `item_name`, `movement_type`, `quantity`, `previous_stock`, `new_stock`, `reference_no`, `notes`, `created_by`, `created_at`) 
                            VALUES ('product', ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ")->execute([$itemId, $item['name'], $moveType, $qty, $prevStock, $newStock, $ref, $notes, $_SESSION['user_id'] ?? 1]);

                        logActivity(
                            ($moveType === 'in' ? 'STOCK_IN_MANUAL' : 'STOCK_WASTE'),
                            'Inventaris',
                            "Penyesuaian stok produk '{$item['name']}': {$moveType} {$qty} pcs (Stok: {$prevStock} -> {$newStock})",
                            ($moveType === 'in' ? 'info' : 'warning')
                        );

                        // Integrasi Jurnal Akuntansi Kerusakan / Waste Donat Jadi
                        if ($moveType === 'waste') {
                            recordWasteJournal($pdo, 'product', $itemId, $item['name'], $qty, $notes ?: 'Donat rusak / kedaluwarsa etalase', $ref, $_SESSION['user_name'] ?? 'Admin');
                        }

                        $pdo->commit();
                        $message = "Stok produk '{$item['name']}' berhasil diperbarui menjadi {$newStock} pcs.";
                    }
                } else {
                    // Raw Material
                    $stmt = $pdo->prepare("SELECT id, name, current_stock, unit FROM raw_materials WHERE id = ? FOR UPDATE");
                    $stmt->execute([$itemId]);
                    $mat = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($mat) {
                        $prevStock = (float)$mat['current_stock'];
                        $newStock = ($moveType === 'in') ? ($prevStock + $qty) : max(0, $prevStock - $qty);

                        $pdo->prepare("UPDATE raw_materials SET current_stock = ? WHERE id = ?")->execute([$newStock, $itemId]);

                        $ref = ($moveType === 'in') ? 'MAT-IN-' . date('YmdHis') : 'MAT-WASTE-' . date('YmdHis');
                        $pdo->prepare("
                            INSERT INTO `stock_movements` 
                            (`item_type`, `item_id`, `item_name`, `movement_type`, `quantity`, `previous_stock`, `new_stock`, `reference_no`, `notes`, `created_by`, `created_at`) 
                            VALUES ('raw_material', ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                        ")->execute([$itemId, $mat['name'], $moveType, $qty, $prevStock, $newStock, $ref, $notes, $_SESSION['user_id'] ?? 1]);

                        logActivity(
                            ($moveType === 'in' ? 'STOCK_IN_MANUAL' : 'STOCK_WASTE'),
                            'Inventaris',
                            "Penyesuaian stok bahan baku '{$mat['name']}': {$moveType} {$qty} {$mat['unit']} (Stok: {$prevStock} -> {$newStock})",
                            ($moveType === 'in' ? 'info' : 'warning')
                        );

                        // Integrasi Jurnal Akuntansi Kerusakan / Waste Bahan Baku
                        if ($moveType === 'waste') {
                            recordWasteJournal($pdo, 'raw_material', $itemId, $mat['name'], $qty, $notes ?: 'Bahan baku rusak / kedaluwarsa', $ref, $_SESSION['user_name'] ?? 'Admin');
                        }

                        $pdo->commit();
                        $message = "Stok bahan baku '{$mat['name']}' berhasil diperbarui menjadi {$newStock} {$mat['unit']}.";
                    }
                }
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "Gagal memperbarui stok: " . $e->getMessage();
                $messageType = 'error';
            }
        }
    }

    // 2. SUBMIT STOCK OPNAME
    elseif ($action === 'submit_stock_opname') {
        $itemType = $_POST['opname_type'] ?? 'product'; // 'product' or 'raw_material'
        $notes = trim($_POST['opname_notes'] ?? '');
        $opnameItems = json_decode($_POST['opname_items_json'] ?? '[]', true);

        if (!empty($opnameItems)) {
            try {
                $pdo->beginTransaction();

                $soCount = (int)$pdo->query("SELECT COUNT(*) FROM stock_opname WHERE DATE(created_at) = CURDATE()")->fetchColumn() + 1;
                $soNumber = 'SO-' . date('Ymd') . '-' . sprintf('%03d', $soCount);

                $totalChecked = count($opnameItems);
                $totalDiscrepancy = 0;
                $opnameDiscrepancies = [];

                $stmtSo = $pdo->prepare("
                    INSERT INTO `stock_opname` (`opname_number`, `opname_date`, `item_type`, `total_items_checked`, `total_discrepancy`, `notes`, `created_by`, `created_at`) 
                    VALUES (?, CURDATE(), ?, ?, 0, ?, ?, NOW())
                ");
                $stmtSo->execute([$soNumber, $itemType, $totalChecked, $notes, $_SESSION['user_id'] ?? 1]);
                $opnameId = $pdo->lastInsertId();

                $stmtSoItem = $pdo->prepare("
                    INSERT INTO `stock_opname_items` (`stock_opname_id`, `item_id`, `item_name`, `system_stock`, `physical_stock`, `difference`, `reason`) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                foreach ($opnameItems as $oi) {
                    $itemId = (int)$oi['item_id'];
                    $itemName = trim($oi['name']);
                    $sysStock = (float)$oi['system_stock'];
                    $physStock = (float)$oi['physical_stock'];
                    $diff = $physStock - $sysStock;
                    $reason = trim($oi['reason'] ?? 'Rekonsiliasi Stock Opname');

                    if ($diff != 0) {
                        $totalDiscrepancy++;
                        $opnameDiscrepancies[] = [
                            'item_id' => $itemId,
                            'name' => $itemName,
                            'difference' => $diff,
                            'reason' => $reason
                        ];
                    }

                    $stmtSoItem->execute([$opnameId, $itemId, $itemName, $sysStock, $physStock, $diff, $reason]);

                    // Adjust real stock to match physical stock
                    if ($diff != 0) {
                        if ($itemType === 'product') {
                            $pdo->prepare("UPDATE products SET stock = ? WHERE id = ?")->execute([$physStock, $itemId]);
                        } else {
                            $pdo->prepare("UPDATE raw_materials SET current_stock = ? WHERE id = ?")->execute([$physStock, $itemId]);
                        }

                        // Record movement
                        $pdo->prepare("
                            INSERT INTO `stock_movements` 
                            (`item_type`, `item_id`, `item_name`, `movement_type`, `quantity`, `previous_stock`, `new_stock`, `reference_no`, `notes`, `created_by`, `created_at`) 
                            VALUES (?, ?, ?, 'opname_adjustment', ?, ?, ?, ?, ?, ?, NOW())
                        ")->execute([
                            $itemType,
                            $itemId,
                            $itemName,
                            abs($diff),
                            $sysStock,
                            $physStock,
                            $soNumber,
                            "Koreksi Opname ({$reason})",
                            $_SESSION['user_id'] ?? 1
                        ]);
                    }
                }

                // Update total discrepancy count
                $pdo->prepare("UPDATE stock_opname SET total_discrepancy = ? WHERE id = ?")->execute([$totalDiscrepancy, $opnameId]);

                // Terbitkan Jurnal Akuntansi Penyesuaian Selisih Opname (Beban Waste & Kerusakan vs Persediaan)
                if (!empty($opnameDiscrepancies)) {
                    recordOpnameJournal($pdo, (int)$opnameId, $soNumber, $itemType, $opnameDiscrepancies, $_SESSION['user_name'] ?? 'Admin');
                }

                $pdo->commit();
                logActivity(
                    'STOCK_OPNAME',
                    'Inventaris',
                    "Menyelesaikan Stock Opname #{$soNumber} ({$totalChecked} item dicek, {$totalDiscrepancy} selisih)",
                    ($totalDiscrepancy > 0 ? 'warning' : 'info')
                );

                $message = "Stock Opname #{$soNumber} berhasil dibukukan! Seluruh stok sistem telah direkonsiliasi.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "Gagal memproses Stock Opname: " . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

// Fetch Products Stock
$products = $pdo->query("SELECT id, name, sku, price, stock, image_url FROM products ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Raw Materials Stock
$rawMaterials = $pdo->query("SELECT id, code, name, category, unit, current_stock, min_stock_alert, cost_per_unit FROM raw_materials ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Low Stock Items Counter
$lowProductsCount = 0;
foreach ($products as $p) {
    if ((int)$p['stock'] <= 5) $lowProductsCount++;
}
$lowMaterialsCount = 0;
foreach ($rawMaterials as $m) {
    if ((float)$m['current_stock'] <= (float)$m['min_stock_alert']) $lowMaterialsCount++;
}

// Fetch Stock Movements (Last 100)
$movements = $pdo->query("
    SELECT sm.*, u.full_name as user_name
    FROM stock_movements sm
    LEFT JOIN users u ON sm.created_by = u.id
    ORDER BY sm.id DESC
    LIMIT 100
")->fetchAll(PDO::FETCH_ASSOC);

// Total Movements This Month
$totalMovementsMonth = (int)$pdo->query("SELECT COUNT(*) FROM stock_movements WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventaris &amp; Gudang - Donat Oyan Admin</title>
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

        /* Content Card */
        .content-card { background: var(--card-bg); border-radius: 18px; border: 1px solid var(--border-subtle); box-shadow: 0 4px 20px rgba(59, 30, 22, 0.03); overflow: hidden; margin-bottom: 30px; }
        .card-header-bar { padding: 18px 24px; border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }

        table.doyan-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9em; }
        table.doyan-table th { background: var(--table-header-tint); color: var(--brand-dark); font-weight: 700; padding: 14px 18px; font-size: 0.82em; text-transform: uppercase; border-bottom: 1px solid var(--border-subtle); white-space: nowrap; }
        table.doyan-table td { padding: 14px 18px; border-bottom: 1px solid #F8F4EE; color: var(--text-main); vertical-align: middle; }
        table.doyan-table tr:hover td { background-color: #FDFAF6; }

        /* Badges */
        .badge { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 20px; font-size: 0.78em; font-weight: 700; }
        .badge-safe { background: #DCFCE7; color: #16A34A; }
        .badge-warning { background: #FEF3C7; color: #D97706; }
        .badge-danger { background: #FEE2E2; color: #DC2626; }
        .badge-in { background: #E0F2FE; color: #0284C7; }
        .badge-out { background: #FEE2E2; color: #DC2626; }
        .badge-opname { background: #F3E8FF; color: #7E22CE; }

        .btn-action-primary { background: var(--brand-orange); color: #FFFFFF; border: none; padding: 9px 16px; border-radius: 10px; font-size: 0.88em; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
        .btn-action-primary:hover { background: var(--brand-orange-hover); }
        .btn-action-sm { padding: 6px 12px; border-radius: 8px; font-size: 0.8em; font-weight: 700; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }
        .btn-stock-in { background: #DCFCE7; color: #15803D; }
        .btn-stock-waste { background: #FEE2E2; color: #B91C1C; }

        .alert-banner { padding: 14px 20px; border-radius: 12px; margin-bottom: 22px; font-size: 0.9em; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .alert-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }

        /* Modal Styles */
        .modal-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(35, 24, 21, 0.6); backdrop-filter: blur(4px); display: none; align-items: center; justify-content: center; z-index: 99999; padding: 20px; }
        .modal-overlay.active { display: flex; }
        .modal-box { background: #FFFFFF; width: 100%; max-width: 580px; border-radius: 20px; box-shadow: 0 25px 60px rgba(0,0,0,0.25); overflow: hidden; animation: modalFadeIn 0.25s ease-out; }
        @keyframes modalFadeIn { from { opacity: 0; transform: translateY(15px); } to { opacity: 1; transform: translateY(0); } }
        .modal-header { padding: 20px 24px; border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; background: #FAF7F2; }
        .modal-body { padding: 24px; max-height: 75vh; overflow-y: auto; }
        .form-group { margin-bottom: 16px; }
        .form-label { font-size: 0.88em; font-weight: 700; color: var(--brand-dark); margin-bottom: 6px; display: block; }
        .form-input, .form-select { width: 100%; background: #FAF7F2; border: 1px solid var(--border-subtle); border-radius: 10px; padding: 10px 14px; font-size: 0.9em; outline: none; }
        .form-input:focus, .form-select:focus { border-color: var(--brand-orange); background: #FFFFFF; }
    </style>
</head>
<body>

    <!-- UNIFIED SIDEBAR -->
        <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <div class="page-header">
            <div>
                <h1 class="page-title">Inventaris &amp; Manajemen Gudang</h1>
                <p class="page-subtitle">Pelacakan stok barang masuk/keluar, audit persediaan (*Stock Opname*), dan peringatan stok menipis.</p>
            </div>
            <div style="display: flex; gap: 10px;">
                <button type="button" class="btn-action-primary" onclick="openManualAdjustModal('in')">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    <span>+ Catat Barang Masuk</span>
                </button>
                <button type="button" class="btn-action-sm btn-stock-waste" style="font-size:0.88em; padding: 9px 16px; border-radius:10px;" onclick="openManualAdjustModal('waste')">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                    <span>Catat Rusak/Waste</span>
                </button>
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
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo count($products); ?> Varian</div>
                    <div class="kpi-label">Produk Donat Siap Jual</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #F3E8FF; color: #7E22CE;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo count($rawMaterials); ?> Item</div>
                    <div class="kpi-label">Bahan Baku &amp; Kemasan</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #FEF3C7; color: #D97706;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo ($lowProductsCount + $lowMaterialsCount); ?> Item</div>
                    <div class="kpi-label">Peringatan Stok Menipis</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #DCFCE7; color: #16A34A;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo $totalMovementsMonth; ?>x</div>
                    <div class="kpi-label">Arus Mutasi Bulan Ini</div>
                </div>
            </div>
        </div>

        <!-- Tab Switcher -->
        <div class="tab-switcher">
            <a href="?tab=stock" class="tab-btn <?php echo $activeTab === 'stock' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
                <span>Status Stok Gudang</span>
            </a>
            <a href="?tab=movements" class="tab-btn <?php echo $activeTab === 'movements' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="17 1 21 5 17 9"></polyline><path d="M3 11V9a4 4 0 0 1 4-4h14"></path><polyline points="7 23 3 19 7 15"></polyline><path d="M21 13v2a4 4 0 0 1-4 4H3"></path></svg>
                <span>Arus Barang (Mutasi)</span>
            </a>
            <a href="?tab=opname" class="tab-btn <?php echo $activeTab === 'opname' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                <span>Stock Opname (Cek Fisik)</span>
            </a>
        </div>

        <?php if ($activeTab === 'stock'): ?>
            <!-- TAB 1: STOK GUDANG -->
            <div style="display: flex; gap: 20px; flex-direction: column;">
                <!-- 1.1 Produk Donat -->
                <div class="content-card">
                    <div class="card-header-bar">
                        <div style="font-weight: 700; color: var(--brand-dark); font-size: 1.1em;">
                            Stok Donat Siap Jual (Display &amp; Etalase)
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="doyan-table">
                            <thead>
                                <tr>
                                    <th>Nama Produk</th>
                                    <th>SKU</th>
                                    <th>Harga Jual</th>
                                    <th>Stok Saat Ini</th>
                                    <th>Status Persediaan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($products as $p): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 700; color: var(--brand-dark);"><?php echo htmlspecialchars($p['name']); ?></div>
                                        </td>
                                        <td><span style="font-family:'Consolas', monospace; color:var(--text-muted);"><?php echo htmlspecialchars($p['sku'] ?? 'DN-00' . $p['id']); ?></span></td>
                                        <td>Rp <?php echo number_format($p['price'], 0, ',', '.'); ?></td>
                                        <td>
                                            <strong style="font-size: 1.1em; color: var(--brand-dark);"><?php echo (int)$p['stock']; ?></strong> pcs
                                        </td>
                                        <td>
                                            <?php 
                                            $stk = (int)$p['stock'];
                                            if ($stk <= 0): ?>
                                                <span class="badge badge-danger">HABIS</span>
                                            <?php elseif ($stk <= 5): ?>
                                                <span class="badge badge-warning">MENIPIS (<= 5 pcs)</span>
                                            <?php else: ?>
                                                <span class="badge badge-safe">STOK AMAN</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 1.2 Bahan Baku Dapur -->
                <div class="content-card">
                    <div class="card-header-bar">
                        <div style="font-weight: 700; color: var(--brand-dark); font-size: 1.1em;">
                            Stok Bahan Baku &amp; Kemasan Gudang Dapur
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="doyan-table">
                            <thead>
                                <tr>
                                    <th>Kode Bahan</th>
                                    <th>Nama Bahan Baku</th>
                                    <th>Kategori</th>
                                    <th>Stok Gudang</th>
                                    <th>Ambang Batas Minimum</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rawMaterials as $m): ?>
                                    <tr>
                                        <td><span style="font-family:'Consolas', monospace; font-weight:700; color:var(--brand-dark);">#<?php echo htmlspecialchars($m['code']); ?></span></td>
                                        <td><div style="font-weight: 700; color: var(--brand-dark);"><?php echo htmlspecialchars($m['name']); ?></div></td>
                                        <td><span class="badge" style="background:#F1F5F9; color:#475569;"><?php echo htmlspecialchars($m['category']); ?></span></td>
                                        <td>
                                            <strong style="font-size: 1.1em; color: var(--brand-dark);"><?php echo (float)$m['current_stock']; ?></strong> <?php echo htmlspecialchars($m['unit']); ?>
                                        </td>
                                        <td><?php echo (float)$m['min_stock_alert']; ?> <?php echo htmlspecialchars($m['unit']); ?></td>
                                        <td>
                                            <?php 
                                            $curr = (float)$m['current_stock'];
                                            $min = (float)$m['min_stock_alert'];
                                            if ($curr <= 0): ?>
                                                <span class="badge badge-danger">HABIS</span>
                                            <?php elseif ($curr <= $min): ?>
                                                <span class="badge badge-warning">REORDER POINT (PERLU PO)</span>
                                            <?php else: ?>
                                                <span class="badge badge-safe">TERSEDIA CUKUP</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($activeTab === 'movements'): ?>
            <!-- TAB 2: STOCK MOVEMENTS -->
            <div class="content-card">
                <div class="card-header-bar">
                    <div style="font-weight: 700; color: var(--brand-dark); font-size: 1.1em;">
                        Riwayat Arus Barang Masuk &amp; Keluar (Audit Persediaan)
                    </div>
                    <span style="font-size: 0.85em; color: var(--text-muted);">Menampilkan 100 aktivitas mutasi terakhir</span>
                </div>

                <div class="table-responsive">
                    <table class="doyan-table">
                        <thead>
                            <tr>
                                <th>Waktu Mutasi</th>
                                <th>Item Barang</th>
                                <th>Tipe Arus</th>
                                <th>Jumlah</th>
                                <th>Sebelum &rarr; Sesudah</th>
                                <th>No. Referensi</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($movements)): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 40px; color: var(--text-muted);">
                                        Belum ada rekaman arus barang.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($movements as $mov): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 700; color: var(--brand-dark);"><?php echo date('d M Y, H:i', strtotime($mov['created_at'])); ?></div>
                                            <div style="font-size: 0.78em; color: var(--text-muted);">Oleh: <?php echo htmlspecialchars($mov['user_name'] ?? 'Sistem'); ?></div>
                                        </td>
                                        <td>
                                            <div style="font-weight: 700; color: var(--brand-dark);"><?php echo htmlspecialchars($mov['item_name']); ?></div>
                                            <div style="font-size: 0.78em; color: var(--text-muted);"><?php echo $mov['item_type'] === 'product' ? 'Produk Siap Jual' : 'Bahan Baku'; ?></div>
                                        </td>
                                        <td>
                                            <?php 
                                            $mt = $mov['movement_type'];
                                            if ($mt === 'in'): ?>
                                                <span class="badge badge-in">+ MASUK (RESTOCK)</span>
                                            <?php elseif ($mt === 'order_sale'): ?>
                                                <span class="badge badge-out">- TERJUAL (PESANAN)</span>
                                            <?php elseif ($mt === 'waste'): ?>
                                                <span class="badge badge-danger">- RUSAK / WASTE</span>
                                            <?php else: ?>
                                                <span class="badge badge-opname">KOREKSI OPNAME</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong style="font-size: 1.05em;"><?php echo (float)$mov['quantity']; ?></strong>
                                        </td>
                                        <td>
                                            <span style="color: var(--text-muted);"><?php echo (float)$mov['previous_stock']; ?></span>
                                            &rarr;
                                            <strong style="color: var(--brand-dark);"><?php echo (float)$mov['new_stock']; ?></strong>
                                        </td>
                                        <td>
                                            <span style="font-family:'Consolas', monospace; font-size:0.88em; font-weight:700; color:var(--brand-dark);">
                                                <?php echo htmlspecialchars($mov['reference_no'] ?? '-'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div style="font-size: 0.85em; color: var(--text-muted);"><?php echo htmlspecialchars($mov['notes'] ?? '-'); ?></div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php else: ?>
            <!-- TAB 3: STOCK OPNAME -->
            <div class="content-card">
                <div class="card-header-bar">
                    <div>
                        <div style="font-weight: 700; color: var(--brand-dark); font-size: 1.15em;">
                            Form Rekonsiliasi Stock Opname (Audit Fisik vs Sistem)
                        </div>
                        <p style="font-size: 0.82em; color: var(--text-muted); margin-top: 3px;">
                            Hitung fisik barang nyata di rak/dapur, masukkan ke kolom "Stok Fisik", dan sistem akan menghitung selisih secara otomatis.
                        </p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <label style="font-size: 0.88em; font-weight: 700; color: var(--brand-dark);">Kategori Opname:</label>
                        <select id="opnameCategorySelect" class="form-select" style="width: auto; padding: 6px 14px;" onchange="renderOpnameRows()">
                            <option value="product">Produk Donat Siap Jual</option>
                            <option value="raw_material">Bahan Baku Dapur</option>
                        </select>
                    </div>
                </div>

                <form method="POST" id="formStockOpname" onsubmit="submitOpnameForm(event)">
                    <input type="hidden" name="action" value="submit_stock_opname">
                    <input type="hidden" name="opname_type" id="opnameTypeInput" value="product">
                    <input type="hidden" name="opname_items_json" id="opnameItemsJson">

                    <div style="padding: 16px 24px; background: #FAF7F2; border-bottom: 1px solid var(--border-subtle); display: flex; gap: 16px; align-items: center;">
                        <div style="flex: 1;">
                            <label class="form-label" style="margin-bottom: 4px;">Catatan Pelaksanaan Opname</label>
                            <input type="text" name="opname_notes" class="form-input" placeholder="Contoh: Audit stok akhir pekan / pergantian shift kasir" value="Audit berkala gudang Donat Oyan">
                        </div>
                        <div style="text-align: right; min-width: 200px;">
                            <div style="font-size: 0.82em; color: var(--text-muted); font-weight: 600;">Total Selisih Terdeteksi:</div>
                            <div style="font-size: 1.3em; font-weight: 800; color: var(--brand-orange);" id="opnameDiscrepancyCount">0 Item Selisih</div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="doyan-table" id="opnameTable">
                            <thead>
                                <tr>
                                    <th>Nama Barang</th>
                                    <th>Satuan</th>
                                    <th>Stok Sistem</th>
                                    <th style="width: 170px;">Stok Fisik (Nyata) *</th>
                                    <th>Selisih (Diff)</th>
                                    <th>Alasan / Keterangan Selisih</th>
                                </tr>
                            </thead>
                            <tbody id="opnameTbody">
                                <!-- Populated dynamically by JS -->
                            </tbody>
                        </table>
                    </div>

                    <div style="padding: 20px 24px; background: #FAF7F2; border-top: 1px solid var(--border-subtle); display: flex; justify-content: flex-end; gap: 12px;">
                        <button type="submit" class="btn-action-primary" style="padding: 11px 24px; font-size: 0.95em;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span>Proses &amp; Rekonsiliasi Stock Opname</span>
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </main>

    <!-- Modal Catat Barang Masuk / Rusak -->
    <div class="modal-overlay" id="manualAdjustModal" onclick="handleAdjustModalOverlay(event)">
        <div class="modal-box">
            <div class="modal-header">
                <div>
                    <h3 style="font-size: 1.2em; font-weight: 800; color: var(--brand-dark);" id="adjustModalTitle">Catat Barang Masuk</h3>
                    <p style="font-size: 0.82em; color: var(--text-muted);">Penyesuaian stok manual di gudang</p>
                </div>
                <button type="button" onclick="closeManualAdjustModal()" style="background: none; border: none; font-size: 1.4em; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="manual_adjust">
                <input type="hidden" name="movement_type" id="adjustMoveType" value="in">

                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Tipe Item *</label>
                        <select name="item_type" id="adjustItemType" class="form-select" onchange="renderAdjustItemsDropdown()" required>
                            <option value="product">Produk Donat Siap Jual</option>
                            <option value="raw_material">Bahan Baku Dapur</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Pilih Barang / Item *</label>
                        <select name="item_id" id="adjustItemId" class="form-select" required>
                            <!-- Populated by JS -->
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Jumlah / Quantity *</label>
                        <input type="number" name="quantity" class="form-input" step="any" min="0.1" value="1" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Catatan / Alasan</label>
                        <textarea name="notes" class="form-input" rows="2" placeholder="Contoh: Produksi batch subuh / Kemasan rusak saat pengiriman"></textarea>
                    </div>
                </div>

                <div style="padding: 16px 24px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: flex-end; gap: 10px; background: #FAF7F2;">
                    <button type="button" onclick="closeManualAdjustModal()" class="btn-action-sm" style="background:#E2E8F0; color:#334155;">Batal</button>
                    <button type="submit" class="btn-action-primary" id="adjustSubmitBtn">Simpan Penyesuaian</button>
                </div>
            </form>
        </div>
    </div>

    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>

    <script>
        const productsData = <?php echo json_encode($products); ?>;
        const materialsData = <?php echo json_encode($rawMaterials); ?>;

        // Manual Adjustment Modal
        function openManualAdjustModal(moveType) {
            document.getElementById('adjustMoveType').value = moveType;
            if (moveType === 'in') {
                document.getElementById('adjustModalTitle').textContent = 'Catat Barang Masuk (Restock Manual)';
                document.getElementById('adjustSubmitBtn').textContent = '+ Tambahkan ke Stok';
            } else {
                document.getElementById('adjustModalTitle').textContent = 'Catat Barang Rusak / Kadaluarsa (Waste)';
                document.getElementById('adjustSubmitBtn').textContent = '- Kurangkan dari Stok';
            }
            renderAdjustItemsDropdown();
            document.getElementById('manualAdjustModal').classList.add('active');
        }

        function closeManualAdjustModal() {
            document.getElementById('manualAdjustModal').classList.remove('active');
        }

        function handleAdjustModalOverlay(e) {
            if (e.target.id === 'manualAdjustModal') closeManualAdjustModal();
        }

        function renderAdjustItemsDropdown() {
            const type = document.getElementById('adjustItemType').value;
            const select = document.getElementById('adjustItemId');
            select.innerHTML = '<option value="">-- Pilih Barang --</option>';

            if (type === 'product') {
                productsData.forEach(p => {
                    select.innerHTML += `<option value="${p.id}">${p.name} (Stok: ${p.stock} pcs)</option>`;
                });
            } else {
                materialsData.forEach(m => {
                    select.innerHTML += `<option value="${m.id}">${m.name} (Stok: ${m.current_stock} ${m.unit})</option>`;
                });
            }
        }

        // Stock Opname Logic
        function renderOpnameRows() {
            const cat = document.getElementById('opnameCategorySelect').value;
            document.getElementById('opnameTypeInput').value = cat;
            const tbody = document.getElementById('opnameTbody');
            tbody.innerHTML = '';

            const list = (cat === 'product') ? productsData : materialsData;

            list.forEach((item, idx) => {
                const sysStock = (cat === 'product') ? parseFloat(item.stock || 0) : parseFloat(item.current_stock || 0);
                const unit = (cat === 'product') ? 'pcs' : item.unit;

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>
                        <strong style="color:var(--brand-dark);">${item.name}</strong>
                    </td>
                    <td>${unit}</td>
                    <td><span class="sys-stock-val" style="font-weight:700;">${sysStock}</span></td>
                    <td>
                        <input type="number" class="form-input opname-phys-input" data-id="${item.id}" data-name="${item.name}" data-sys="${sysStock}" value="${sysStock}" step="any" min="0" oninput="calculateOpnameDiff(this)" style="padding:6px 10px; font-weight:700;">
                    </td>
                    <td>
                        <span class="badge badge-safe opname-diff-badge">0 (Cocok)</span>
                    </td>
                    <td>
                        <input type="text" class="form-input opname-reason-input" placeholder="Keterangan jika ada selisih" style="padding:6px 10px; font-size:0.85em;">
                    </td>
                `;
                tbody.appendChild(tr);
            });

            updateOpnameDiscrepancySummary();
        }

        function calculateOpnameDiff(input) {
            const row = input.closest('tr');
            const sys = parseFloat(input.getAttribute('data-sys') || 0);
            const phys = parseFloat(input.value || 0);
            const diff = phys - sys;

            const badge = row.querySelector('.opname-diff-badge');
            if (diff === 0) {
                badge.className = 'badge badge-safe opname-diff-badge';
                badge.textContent = '0 (Cocok)';
            } else if (diff < 0) {
                badge.className = 'badge badge-danger opname-diff-badge';
                badge.textContent = `${diff} (Defisit / Kurang)`;
            } else {
                badge.className = 'badge badge-in opname-diff-badge';
                badge.textContent = `+${diff} (Surplus / Lebih)`;
            }

            updateOpnameDiscrepancySummary();
        }

        function updateOpnameDiscrepancySummary() {
            let discCount = 0;
            document.querySelectorAll('.opname-phys-input').forEach(inp => {
                const sys = parseFloat(inp.getAttribute('data-sys') || 0);
                const phys = parseFloat(inp.value || 0);
                if (sys !== phys) discCount++;
            });
            document.getElementById('opnameDiscrepancyCount').textContent = `${discCount} Item Selisih`;
        }

        function submitOpnameForm(e) {
            e.preventDefault();
            const items = [];
            const rows = document.querySelectorAll('#opnameTbody tr');

            rows.forEach(r => {
                const inp = r.querySelector('.opname-phys-input');
                const reasonInp = r.querySelector('.opname-reason-input');

                items.push({
                    item_id: inp.getAttribute('data-id'),
                    name: inp.getAttribute('data-name'),
                    system_stock: parseFloat(inp.getAttribute('data-sys')),
                    physical_stock: parseFloat(inp.value || 0),
                    reason: reasonInp.value.trim() || 'Penyesuaian Opname'
                });
            });

            if (!confirm('Apakah Anda yakin ingin memproses Stock Opname ini?\n\nPerhatian: Stok sistem di database akan disesuaikan dengan stok fisik yang diinputkan.')) {
                return;
            }

            document.getElementById('opnameItemsJson').value = JSON.stringify(items);
            document.getElementById('formStockOpname').submit();
        }

        <?php if ($activeTab === 'opname'): ?>
            window.addEventListener('DOMContentLoaded', () => {
                renderOpnameRows();
            });
        <?php endif; ?>
    </script>
</body>
</html>
