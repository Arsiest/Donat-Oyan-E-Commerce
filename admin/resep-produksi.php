<?php
// admin/resep-produksi.php - Modul Resep (Bill of Materials) & Produksi Batch Donat Oyan
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login-admin.php");
    exit;
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/logger.php';
require_once __DIR__ . '/../includes/accounting.php';

$message = '';
$messageType = 'success';
$activeTab = $_GET['tab'] ?? 'resep';

// ==========================================
// HANDLE ACTIONS
// ==========================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. SIMPAN / UPDATE RESEP DONAT (BOM)
    if ($action === 'save_recipe') {
        $productId = (int)($_POST['product_id'] ?? 0);
        $itemsJson = $_POST['recipe_items_json'] ?? '[]';
        $items = json_decode($itemsJson, true);

        if ($productId > 0 && !empty($items) && is_array($items)) {
            try {
                $pdo->beginTransaction();

                // Hapus resep lama produk ini
                $del = $pdo->prepare("DELETE FROM product_recipes WHERE product_id = ?");
                $del->execute([$productId]);

                // Simpan bahan resep baru
                $ins = $pdo->prepare("
                    INSERT INTO product_recipes (product_id, raw_material_id, quantity_required, unit, notes)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $totalCost = 0.00;
                foreach ($items as $it) {
                    $matId = (int)($it['material_id'] ?? 0);
                    $qty = (float)($it['qty'] ?? 0);
                    $unit = trim($it['unit'] ?? 'kg');
                    $notes = trim($it['notes'] ?? '');

                    if ($matId > 0 && $qty > 0) {
                        $ins->execute([$productId, $matId, $qty, $unit, $notes]);

                        // Biaya
                        $costStmt = $pdo->prepare("SELECT cost_per_unit FROM raw_materials WHERE id = ?");
                        $costStmt->execute([$matId]);
                        $c = (float)$costStmt->fetchColumn();
                        $totalCost += ($qty * $c);
                    }
                }

                $prodName = $pdo->query("SELECT name FROM products WHERE id = {$productId}")->fetchColumn() ?: "ID #{$productId}";
                $pdo->commit();

                logActivity('SAVE_RECIPE', 'Resep', "Memperbarui formula resep donat '{$prodName}' (HPP Resep: Rp " . number_format($totalCost, 0, ',', '.') . ")", 'info');
                $message = "Resep formula untuk donat '{$prodName}' berhasil disimpan!";
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "Gagal menyimpan resep: " . $e->getMessage();
                $messageType = 'error';
            }
        } else {
            $message = "Harap pilih produk dan minimal 1 bahan baku untuk formula resep.";
            $messageType = 'error';
        }
    }

    // 2. EKSEKUSI PRODUKSI DONAT (BATCH BAKING)
    elseif ($action === 'run_production') {
        $productId = (int)($_POST['product_id'] ?? 0);
        $targetQty = (int)($_POST['target_qty'] ?? 0);
        $actualQty = (int)($_POST['actual_qty'] ?? $targetQty);
        $wasteQty = max(0, $targetQty - $actualQty);
        $bakerName = trim($_POST['baker_name'] ?? 'Chef Baker Donat Oyan');
        $notes = trim($_POST['notes'] ?? 'Batch produksi harian');

        if ($productId > 0 && $targetQty > 0) {
            try {
                $pdo->beginTransaction();

                // 1. Ambil resep produk
                $rStmt = $pdo->prepare("
                    SELECT r.raw_material_id, r.quantity_required, r.unit, m.name as mat_name, m.current_stock, m.cost_per_unit
                    FROM product_recipes r
                    JOIN raw_materials m ON r.raw_material_id = m.id
                    WHERE r.product_id = ?
                    FOR UPDATE
                ");
                $rStmt->execute([$productId]);
                $recipe = $rStmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($recipe)) {
                    throw new Exception("Produk ini belum memiliki formula resep (BOM). Silakan buat resep terlebih dahulu!");
                }

                // 2. Cek kecukupan stok bahan baku
                $insufficient = [];
                $materialsToDeduct = [];
                $totalBatchCost = 0.00;

                foreach ($recipe as $row) {
                    $neededQty = (float)$row['quantity_required'] * $targetQty;
                    $available = (float)$row['current_stock'];
                    $costPerUnit = (float)$row['cost_per_unit'];
                    $subtotal = $neededQty * $costPerUnit;
                    $totalBatchCost += $subtotal;

                    if ($available < $neededQty) {
                        $insufficient[] = "{$row['mat_name']} (Kurang: " . number_format($neededQty - $available, 2) . " {$row['unit']})";
                    }

                    $materialsToDeduct[] = [
                        'mat_id' => (int)$row['raw_material_id'],
                        'mat_name' => $row['mat_name'],
                        'needed_qty' => $neededQty,
                        'unit' => $row['unit'],
                        'cost_per_unit' => $costPerUnit,
                        'subtotal' => $subtotal,
                        'prev_stock' => $available,
                        'next_stock' => $available - $neededQty
                    ];
                }

                if (!empty($insufficient)) {
                    throw new Exception("Stok bahan baku di gudang tidak mencukupi untuk batch ini:\n- " . implode("\n- ", $insufficient));
                }

                // 3. Generate Batch Number
                $batchNum = 'BATCH-' . date('Ymd') . '-' . sprintf('%03d', (int)$pdo->query("SELECT COUNT(*) FROM production_runs WHERE DATE(created_at) = CURDATE()")->fetchColumn() + 1);
                $costPerUnit = ($actualQty > 0) ? ($totalBatchCost / $actualQty) : 0;

                // 4. Insert production_runs
                $insRun = $pdo->prepare("
                    INSERT INTO production_runs (batch_number, product_id, target_quantity, actual_quantity, waste_quantity, total_cost, cost_per_unit, status, baker_name, notes, produced_at, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'completed', ?, ?, NOW(), ?)
                ");
                $insRun->execute([
                    $batchNum,
                    $productId,
                    $targetQty,
                    $actualQty,
                    $wasteQty,
                    $totalBatchCost,
                    $costPerUnit,
                    $bakerName,
                    $notes,
                    $_SESSION['user_name'] ?? 'Super Admin'
                ]);
                $runId = (int)$pdo->lastInsertId();

                // 5. Potong stok bahan baku & catat mutasi keluar
                $updMat = $pdo->prepare("UPDATE raw_materials SET current_stock = ? WHERE id = ?");
                $insMovMat = $pdo->prepare("
                    INSERT INTO stock_movements (item_type, item_id, item_name, movement_type, quantity, previous_stock, new_stock, reference_no, notes, created_by)
                    VALUES ('raw_material', ?, ?, 'production_raw_deduct', ?, ?, ?, ?, ?, ?)
                ");
                $insRunMat = $pdo->prepare("
                    INSERT INTO production_run_materials (production_run_id, raw_material_id, quantity_used, unit, cost_per_unit, subtotal_cost)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                foreach ($materialsToDeduct as $m) {
                    $updMat->execute([$m['next_stock'], $m['mat_id']]);
                    $insMovMat->execute([
                        $m['mat_id'],
                        $m['mat_name'],
                        -$m['needed_qty'],
                        $m['prev_stock'],
                        $m['next_stock'],
                        $batchNum,
                        "Pemakaian bahan baku untuk batch produksi {$batchNum}",
                        $bakerName
                    ]);
                    $insRunMat->execute([
                        $runId,
                        $m['mat_id'],
                        $m['needed_qty'],
                        $m['unit'],
                        $m['cost_per_unit'],
                        $m['subtotal']
                    ]);
                }

                // 6. Tambah stok produk donat jadi & catat mutasi masuk
                $prodStmt = $pdo->prepare("SELECT name, stock FROM products WHERE id = ? FOR UPDATE");
                $prodStmt->execute([$productId]);
                $prod = $prodStmt->fetch(PDO::FETCH_ASSOC);
                $prevProdStock = (int)($prod['stock'] ?? 0);
                $newProdStock = $prevProdStock + $actualQty;

                $pdo->prepare("UPDATE products SET stock = ? WHERE id = ?")->execute([$newProdStock, $productId]);
                $pdo->prepare("
                    INSERT INTO stock_movements (item_type, item_id, item_name, movement_type, quantity, previous_stock, new_stock, reference_no, notes, created_by)
                    VALUES ('product', ?, ?, 'production_finished_add', ?, ?, ?, ?, ?, ?)
                ")->execute([
                    $productId,
                    $prod['name'],
                    $actualQty,
                    $prevProdStock,
                    $newProdStock,
                    $batchNum,
                    "Hasil batch produksi donat {$batchNum}",
                    $bakerName
                ]);

                // 7. Jurnal Akuntansi: Debit Persediaan Donat Jadi (1130), Kredit Persediaan Bahan Baku (1140)
                postJournalEntry(
                    $pdo,
                    date('Y-m-d'),
                    'production',
                    $runId,
                    $batchNum,
                    "Produksi {$actualQty} Pcs {$prod['name']} ({$batchNum})",
                    [
                        ['code' => '1130', 'debit' => $totalBatchCost, 'credit' => 0, 'memo' => "Penambahan stok donat jadi {$batchNum}"],
                        ['code' => '1140', 'debit' => 0, 'credit' => $totalBatchCost, 'memo' => "Pengurangan bahan baku terpakai {$batchNum}"]
                    ],
                    $bakerName
                );

                $pdo->commit();
                logActivity('RUN_PRODUCTION', 'Produksi', "Menyelesaikan batch #{$batchNum}: +{$actualQty} pcs '{$prod['name']}' (Total Biaya: Rp " . number_format($totalBatchCost, 0, ',', '.') . ")", 'info');
                $message = "Batch produksi {$batchNum} berhasil diselesaikan! Stok donat '{$prod['name']}' bertambah +{$actualQty} pcs dan bahan baku telah dipotong otomatis.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "Gagal memproses batch produksi: " . $e->getMessage();
                $messageType = 'error';
            }
        } else {
            $message = "Harap masukkan target jumlah produksi donat.";
            $messageType = 'error';
        }
    }
}

// ==========================================
// QUERY DATA FOR VIEWS
// ==========================================

// Metric KPI
$totalRecipesCount = (int)$pdo->query("SELECT COUNT(DISTINCT product_id) FROM product_recipes")->fetchColumn();
$totalBatchesThisMonth = (int)$pdo->query("SELECT COUNT(*) FROM production_runs WHERE MONTH(produced_at) = MONTH(CURDATE()) AND YEAR(produced_at) = YEAR(CURDATE())")->fetchColumn();
$totalDonutsProducedThisMonth = (int)$pdo->query("SELECT IFNULL(SUM(actual_quantity), 0) FROM production_runs WHERE MONTH(produced_at) = MONTH(CURDATE()) AND YEAR(produced_at) = YEAR(CURDATE())")->fetchColumn();

// Fetch products with their BOM recipe cost
$productsQuery = $pdo->query("
    SELECT p.id, p.name, p.price, p.stock, p.image_url,
           COUNT(r.id) as ingredients_count,
           IFNULL(SUM(r.quantity_required * m.cost_per_unit), 0) as total_recipe_cost
    FROM products p
    LEFT JOIN product_recipes r ON p.id = r.product_id
    LEFT JOIN raw_materials m ON r.raw_material_id = m.id
    GROUP BY p.id
    ORDER BY p.name ASC
");
$productsList = $productsQuery->fetchAll(PDO::FETCH_ASSOC);

// Fetch all raw materials for modal dropdowns
$rawMaterialsQuery = $pdo->query("SELECT id, code, name, unit, current_stock, cost_per_unit FROM raw_materials ORDER BY name ASC");
$rawMaterialsList = $rawMaterialsQuery->fetchAll(PDO::FETCH_ASSOC);

// Fetch production history
$productionRunsQuery = $pdo->query("
    SELECT pr.*, p.name as product_name
    FROM production_runs pr
    JOIN products p ON pr.product_id = p.id
    ORDER BY pr.produced_at DESC
    LIMIT 50
");
$productionRunsList = $productionRunsQuery->fetchAll(PDO::FETCH_ASSOC);

// Fetch existing recipes details grouped by product_id
$recipesDetailQuery = $pdo->query("
    SELECT r.product_id, r.raw_material_id, r.quantity_required, r.unit, r.notes, m.name as mat_name, m.cost_per_unit
    FROM product_recipes r
    JOIN raw_materials m ON r.raw_material_id = m.id
    ORDER BY r.product_id ASC, m.name ASC
");
$allRecipeRows = $recipesDetailQuery->fetchAll(PDO::FETCH_ASSOC);
$recipeGrouped = [];
foreach ($allRecipeRows as $row) {
    $recipeGrouped[$row['product_id']][] = $row;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resep &amp; Produksi (BOM) - Donat Oyan Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin-sidebar.css?v=2.2">
    <style>
        :root {
            --brand-primary: #3B1E16;
            --brand-primary-hover: #542F24;
            --brand-accent: #FAF7F2;
            --brand-orange: #E69A3B;
            --brand-orange-hover: #D58626;
            --text-dark: #231815;
            --text-muted: #8E7C77;
            --border-subtle: #EFE8E1;
            --bg-card: #FFFFFF;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #FAF7F2;
            color: #4A3E3B;
            margin: 0;
            display: flex;
            min-height: 100vh;
        }

        .main-content {
            flex: 1;
            padding: 30px 40px;
            overflow-y: auto;
            max-width: 1400px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .page-title {
            font-size: 1.65rem;
            font-weight: 800;
            color: #231815;
            margin: 0 0 4px 0;
            letter-spacing: -0.3px;
        }

        .page-subtitle {
            font-size: 0.88rem;
            color: var(--text-muted);
            margin: 0;
        }

        /* Metric Grid */
        .metric-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 28px;
        }

        .metric-card {
            background: #FFFFFF;
            padding: 20px 24px;
            border-radius: 16px;
            border: 1px solid var(--border-subtle);
            box-shadow: 0 4px 15px rgba(109, 33, 79, 0.04);
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .metric-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--brand-accent);
            color: var(--brand-primary);
        }

        .metric-value {
            font-size: 1.6em;
            font-weight: 800;
            color: var(--brand-primary);
            margin-bottom: 2px;
        }

        .metric-label {
            font-size: 0.82em;
            color: var(--text-muted);
            font-weight: 600;
        }

        /* Tabs */
        .tabs-header {
            display: flex;
            gap: 8px;
            border-bottom: 2px solid var(--border-subtle);
            margin-bottom: 24px;
        }

        .tab-btn {
            padding: 12px 20px;
            font-weight: 700;
            font-size: 0.92em;
            color: var(--text-muted);
            border: none;
            background: none;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            margin-bottom: -2px;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .tab-btn.active {
            color: var(--brand-primary);
            border-bottom-color: var(--brand-primary);
        }

        /* Tables & Cards */
        .card {
            background: #FFFFFF;
            border-radius: 16px;
            border: 1px solid var(--border-subtle);
            box-shadow: 0 4px 20px rgba(109, 33, 79, 0.04);
            overflow: hidden;
            margin-bottom: 28px;
        }

        .card-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border-subtle);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-title {
            font-size: 1.15em;
            font-weight: 800;
            color: var(--brand-primary);
            margin: 0;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table.data-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        table.data-table th {
            background: #FAF7F2;
            padding: 14px 20px;
            font-size: 0.8em;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid var(--border-subtle);
        }

        table.data-table td {
            padding: 14px 20px;
            font-size: 0.88em;
            border-bottom: 1px solid #F0EAE3;
            vertical-align: middle;
        }

        table.data-table tr:hover td {
            background: #FDFBF8;
        }

        .btn-action-primary {
            background: var(--brand-primary);
            color: #FFFFFF;
            border: none;
            padding: 10px 18px;
            border-radius: 10px;
            font-size: 0.88em;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-action-primary:hover {
            background: var(--brand-primary-hover);
            transform: translateY(-1px);
        }

        .btn-action-sm {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.8em;
            font-weight: 700;
            border: none;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-edit { background: #FAF0E6; color: #6D214F; }
        .btn-edit:hover { background: #F3E5D8; }
        .btn-bake { background: #FEF3C7; color: #92400E; }
        .btn-bake:hover { background: #FDE68A; }

        .badge-status {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75em;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .badge-safe { background: #DCFCE7; color: #166534; }
        .badge-warning { background: #FEF3C7; color: #92400E; }
        .badge-danger { background: #FEE2E2; color: #991B1B; }

        /* Modal */
        .modal-backdrop {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(42, 27, 24, 0.6);
            backdrop-filter: blur(4px);
            z-index: 1050;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-card {
            background: #FFFFFF;
            border-radius: 20px;
            width: 100%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            position: relative;
        }

        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border-subtle);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-body {
            padding: 24px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-label {
            display: block;
            font-size: 0.82em;
            font-weight: 700;
            margin-bottom: 6px;
            color: var(--text-dark);
        }

        .form-control {
            width: 100%;
            padding: 10px 14px;
            border-radius: 10px;
            border: 1px solid var(--border-subtle);
            font-family: inherit;
            font-size: 0.9em;
            box-sizing: border-box;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--brand-primary);
        }

        .alert-box {
            padding: 12px 18px;
            border-radius: 12px;
            font-size: 0.88em;
            font-weight: 600;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success { background: #DCFCE7; color: #166534; border: 1px solid #BBF7D0; }
        .alert-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FECACA; }
    </style>
</head>
<body>

    <!-- UNIFIED ADMIN SIDEBAR -->
    <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

    <main class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <h1 class="page-title">Resep &amp; Produksi Donat</h1>
                <p class="page-subtitle">Bill of Materials (BOM), kalkulasi HPP resep, dan eksekusi batch produksi otomatis.</p>
            </div>
            <div>
                <button type="button" class="btn-action-primary" onclick="openBakingModal()">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    <span>+ Mulai Batch Produksi</span>
                </button>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert-box <?php echo $messageType === 'error' ? 'alert-error' : 'alert-success'; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                <span><?php echo nl2br(htmlspecialchars($message)); ?></span>
            </div>
        <?php endif; ?>

        <!-- KPI Metrics -->
        <div class="metric-grid">
            <div class="metric-card">
                <div class="metric-icon">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                </div>
                <div>
                    <div class="metric-value"><?php echo $totalRecipesCount; ?> Donat</div>
                    <div class="metric-label">Memiliki Formula Resep (BOM)</div>
                </div>
            </div>
            <div class="metric-card">
                <div class="metric-icon" style="color: var(--brand-orange); background: #FEF3C7;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                </div>
                <div>
                    <div class="metric-value"><?php echo $totalBatchesThisMonth; ?> Batch</div>
                    <div class="metric-label">Produksi Bulan Ini</div>
                </div>
            </div>
            <div class="metric-card">
                <div class="metric-icon" style="color: #16A34A; background: #DCFCE7;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <div>
                    <div class="metric-value"><?php echo number_format($totalDonutsProducedThisMonth, 0, ',', '.'); ?> Pcs</div>
                    <div class="metric-label">Donat Jadi Dihasilkan</div>
                </div>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <div class="tabs-header">
            <a href="?tab=resep" class="tab-btn <?php echo $activeTab === 'resep' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                <span>Daftar Formula Resep (BOM)</span>
            </a>
            <a href="?tab=riwayat" class="tab-btn <?php echo $activeTab === 'riwayat' ? 'active' : ''; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 14 14"></polyline></svg>
                <span>Riwayat Batch Produksi (Log MRP)</span>
            </a>
        </div>

        <?php if ($activeTab === 'resep'): ?>
            <!-- TAB 1: DAFTAR RESEP (BOM) -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Formula Resep Produk Donat Oyan</h3>
                    <span style="font-size: 0.85em; color: var(--text-muted);">HPP otomatis terhitung dari biaya bahan baku saat ini</span>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Produk Donat</th>
                                <th>Harga Jual</th>
                                <th>Stok Jadi</th>
                                <th>Bahan Baku (BOM)</th>
                                <th>Estimasi HPP Resep</th>
                                <th>Margin Keuntungan</th>
                                <th style="text-align: right;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($productsList as $p): 
                                $cost = (float)$p['total_recipe_cost'];
                                $price = (float)$p['price'];
                                $margin = ($price > 0 && $cost > 0) ? round((($price - $cost) / $price) * 100, 1) : 0;
                                $hasRecipe = ((int)$p['ingredients_count'] > 0);
                            ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 700; color: var(--text-dark);"><?php echo htmlspecialchars($p['name']); ?></div>
                                        <div style="font-size: 0.75em; color: var(--text-muted);">SKU: PROD-<?php echo str_pad($p['id'], 3, '0', STR_PAD_LEFT); ?></div>
                                    </td>
                                    <td><strong>Rp <?php echo number_format($price, 0, ',', '.'); ?></strong></td>
                                    <td>
                                        <span class="badge-status <?php echo ($p['stock'] > 15 ? 'badge-safe' : ($p['stock'] > 0 ? 'badge-warning' : 'badge-danger')); ?>">
                                            <?php echo (int)$p['stock']; ?> Pcs
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($hasRecipe): ?>
                                            <span style="font-weight: 600; color: var(--brand-primary);"><?php echo $p['ingredients_count']; ?> Bahan Baku</span>
                                            <div style="font-size: 0.75em; color: var(--text-muted);">
                                                <?php 
                                                    $bMats = array_slice($recipeGrouped[$p['id']] ?? [], 0, 2);
                                                    $bNames = array_map(function($r){ return $r['mat_name']; }, $bMats);
                                                    echo htmlspecialchars(implode(', ', $bNames)) . (count($recipeGrouped[$p['id']] ?? []) > 2 ? '...' : '');
                                                ?>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #991B1B; font-size: 0.8em; font-weight: 600;">Belum ada resep</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($hasRecipe): ?>
                                            <span style="font-weight: 700; color: #166534;">Rp <?php echo number_format($cost, 0, ',', '.'); ?> / pcs</span>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($hasRecipe && $margin > 0): ?>
                                            <span class="badge-status badge-safe">+<?php echo $margin; ?>%</span>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <button type="button" class="btn-action-sm btn-edit" onclick="openRecipeModal(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars(addslashes($p['name'])); ?>', <?php echo $price; ?>)">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                            <span>Kelola Resep</span>
                                        </button>
                                        <?php if ($hasRecipe): ?>
                                            <button type="button" class="btn-action-sm btn-bake" onclick="openBakingModalWithProduct(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars(addslashes($p['name'])); ?>')">
                                                <span>Bake Now</span>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php else: ?>
            <!-- TAB 2: RIWAYAT BATCH PRODUKSI -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Riwayat Batch Produksi (Manufacturing Runs)</h3>
                    <span style="font-size: 0.85em; color: var(--text-muted);">Seluruh batch otomatis memotong stok bahan &amp; menerbitkan Jurnal Umum</span>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>No. Batch</th>
                                <th>Waktu Produksi</th>
                                <th>Produk Donat</th>
                                <th>Hasil (Pcs)</th>
                                <th>Total Biaya HPP</th>
                                <th>HPP / Pcs</th>
                                <th>Baker Bertugas</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($productionRunsList)): ?>
                                <tr>
                                    <td colspan="8" style="text-align:center; padding: 30px; color: var(--text-muted);">Belum ada riwayat batch produksi donat.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($productionRunsList as $run): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($run['batch_number']); ?></strong></td>
                                        <td><?php echo date('d M Y, H:i', strtotime($run['produced_at'])); ?></td>
                                        <td>
                                            <div style="font-weight: 700; color: var(--brand-primary);"><?php echo htmlspecialchars($run['product_name']); ?></div>
                                            <div style="font-size: 0.75em; color: var(--text-muted);"><?php echo htmlspecialchars($run['notes']); ?></div>
                                        </td>
                                        <td>
                                            <span style="font-weight: 700;"><?php echo (int)$run['actual_quantity']; ?> Pcs</span>
                                            <?php if ((int)$run['waste_quantity'] > 0): ?>
                                                <span style="font-size: 0.75em; color: #DC2626;">(<?php echo $run['waste_quantity']; ?> waste)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong>Rp <?php echo number_format($run['total_cost'], 0, ',', '.'); ?></strong></td>
                                        <td><span style="color: #166534; font-weight: 700;">Rp <?php echo number_format($run['cost_per_unit'], 0, ',', '.'); ?></span></td>
                                        <td><?php echo htmlspecialchars($run['baker_name']); ?></td>
                                        <td>
                                            <span class="badge-status badge-safe">Selesai (Posted)</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    </main>

    <!-- ======================================================== -->
    <!-- MODAL 1: KELOLA FORMULA RESEP (BOM)                      -->
    <!-- ======================================================== -->
    <div class="modal-backdrop" id="recipeModal">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h3 style="margin:0; font-size: 1.2em; color: var(--brand-primary);" id="modalRecipeTitle">Formula Resep Donat</h3>
                    <p style="margin: 4px 0 0 0; font-size: 0.8em; color: var(--text-muted);" id="modalRecipeSubtitle">Tentukan takaran bahan baku per 1 pcs donat</p>
                </div>
                <button type="button" onclick="closeRecipeModal()" style="border:none; background:none; font-size: 1.5em; cursor:pointer;">&times;</button>
            </div>
            <form method="POST" id="formRecipe" onsubmit="submitRecipeForm(event)">
                <input type="hidden" name="action" value="save_recipe">
                <input type="hidden" name="product_id" id="formProductId" value="">
                <input type="hidden" name="recipe_items_json" id="recipeItemsJson" value="[]">

                <div class="modal-body">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 12px;">
                        <span style="font-weight: 700; font-size: 0.88em; color: var(--text-dark);">Daftar Komposisi Bahan Baku (per 1 donat)</span>
                        <button type="button" class="btn-action-sm btn-edit" onclick="addRecipeRow()">+ Tambah Bahan</button>
                    </div>

                    <div id="recipeRowsContainer" style="display:flex; flex-direction:column; gap:10px; margin-bottom: 20px;">
                        <!-- Dynamic Rows -->
                    </div>

                    <div style="background: #FAF7F2; padding: 14px 18px; border-radius: 12px; display:flex; justify-content:space-between; align-items:center;">
                        <span style="font-weight: 700; font-size: 0.9em;">Total Estimasi HPP Resep:</span>
                        <span style="font-weight: 800; font-size: 1.1em; color: #166534;" id="totalRecipeCostDisplay">Rp 0 / pcs</span>
                    </div>
                </div>
                <div style="padding: 16px 24px; border-top: 1px solid var(--border-subtle); display:flex; justify-content:flex-end; gap: 10px; background:#FAF7F2;">
                    <button type="button" onclick="closeRecipeModal()" class="btn-action-sm" style="background:#E2E8F0; color:#334155;">Batal</button>
                    <button type="submit" class="btn-action-primary">Simpan Formula Resep</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL 2: MULAI BATCH PRODUKSI (BAKING RUN)               -->
    <!-- ======================================================== -->
    <div class="modal-backdrop" id="bakingModal">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h3 style="margin:0; font-size: 1.2em; color: var(--brand-primary);">Perintah Batch Produksi Donat</h3>
                    <p style="margin: 4px 0 0 0; font-size: 0.8em; color: var(--text-muted);">Sistem otomatis memotong bahan baku &amp; menambah stok donat jadi</p>
                </div>
                <button type="button" onclick="closeBakingModal()" style="border:none; background:none; font-size: 1.5em; cursor:pointer;">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="run_production">

                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Pilih Produk Donat yang Diproduksi *</label>
                        <select name="product_id" id="bakeProductSelect" class="form-control" required onchange="calculateBakingNeeds()">
                            <option value="">-- Pilih Donat --</option>
                            <?php foreach ($productsList as $p): ?>
                                <?php if ((int)$p['ingredients_count'] > 0): ?>
                                    <option value="<?php echo $p['id']; ?>">
                                        <?php echo htmlspecialchars($p['name']); ?> (Resep: Rp <?php echo number_format($p['total_recipe_cost'], 0, ',', '.'); ?>/pcs)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                        <div class="form-group">
                            <label class="form-label">Target Jumlah Produksi (Pcs) *</label>
                            <input type="number" name="target_qty" id="bakeTargetQty" class="form-control" value="12" min="1" required oninput="calculateBakingNeeds()">
                            <div style="display: flex; gap: 6px; margin-top: 6px; flex-wrap: wrap;">
                                <button type="button" class="btn-action-sm" style="padding: 2px 7px; font-size: 0.72em; background: #F1F5F9; color: #475569; border: 1px solid #CBD5E1; cursor: pointer; border-radius: 6px;" onclick="setBakeQty(6)">6 pcs (1/2 Lusin)</button>
                                <button type="button" class="btn-action-sm" style="padding: 2px 7px; font-size: 0.72em; background: #F1F5F9; color: #475569; border: 1px solid #CBD5E1; cursor: pointer; border-radius: 6px;" onclick="setBakeQty(10)">10 pcs (Etalase)</button>
                                <button type="button" class="btn-action-sm" style="padding: 2px 7px; font-size: 0.72em; background: #F1F5F9; color: #475569; border: 1px solid #CBD5E1; cursor: pointer; border-radius: 6px;" onclick="setBakeQty(12)">12 pcs (1 Lusin)</button>
                                <button type="button" class="btn-action-sm" style="padding: 2px 7px; font-size: 0.72em; background: #F1F5F9; color: #475569; border: 1px solid #CBD5E1; cursor: pointer; border-radius: 6px;" onclick="setBakeQty(24)">24 pcs (2 Lusin)</button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nama Baker Bertugas *</label>
                            <input type="text" name="baker_name" class="form-control" value="Owner / Baker Donat Oyan" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Catatan Batch (Opsional)</label>
                        <input type="text" name="notes" class="form-control" placeholder="Contoh: Batch pagi pesanan catering &amp; etalase">
                    </div>

                    <div style="margin-top: 20px;">
                        <span style="font-weight: 700; font-size: 0.88em; display:block; margin-bottom: 8px;">Kebutuhan Bahan Baku &amp; Ketersediaan Gudang:</span>
                        <div id="bakingMaterialsCheck" style="background: #FAF7F2; padding: 14px; border-radius: 12px; font-size: 0.85em;">
                            <span style="color: var(--text-muted);">Silakan pilih produk dan jumlah target untuk mengecek stok bahan.</span>
                        </div>
                    </div>
                </div>
                <div style="padding: 16px 24px; border-top: 1px solid var(--border-subtle); display:flex; justify-content:flex-end; gap: 10px; background:#FAF7F2;">
                    <button type="button" onclick="closeBakingModal()" class="btn-action-sm" style="background:#E2E8F0; color:#334155;">Batal</button>
                    <button type="submit" class="btn-action-primary" id="btnSubmitBake">Jalankan Batch Produksi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Pass Raw Materials & Recipes to JS -->
    <script>
        const rawMaterials = <?php echo json_encode($rawMaterialsList); ?>;
        const recipeGrouped = <?php echo json_encode($recipeGrouped); ?>;

        function openRecipeModal(productId, productName, productPrice) {
            document.getElementById('formProductId').value = productId;
            document.getElementById('modalRecipeTitle').innerText = 'Formula Resep: ' + productName;
            document.getElementById('modalRecipeSubtitle').innerText = 'Harga Jual Etalase: Rp ' + Number(productPrice).toLocaleString('id-ID');
            
            const container = document.getElementById('recipeRowsContainer');
            container.innerHTML = '';

            const currentItems = recipeGrouped[productId] || [];
            if (currentItems.length > 0) {
                currentItems.forEach(item => {
                    addRecipeRow(item.raw_material_id, item.quantity_required, item.unit, item.notes);
                });
            } else {
                addRecipeRow();
            }

            calculateRecipeCost();
            document.getElementById('recipeModal').style.display = 'flex';
        }

        function closeRecipeModal() {
            document.getElementById('recipeModal').style.display = 'none';
        }

        function addRecipeRow(matId = '', qty = '', unit = 'kg', notes = '') {
            const container = document.getElementById('recipeRowsContainer');
            const rowDiv = document.createElement('div');
            rowDiv.className = 'recipe-row';
            rowDiv.style.cssText = 'display: grid; grid-template-columns: 2fr 1fr 1fr 1.5fr auto; gap: 8px; align-items: center;';

            let options = '<option value="">-- Pilih Bahan --</option>';
            rawMaterials.forEach(m => {
                const selected = (m.id == matId) ? 'selected' : '';
                options += `<option value="${m.id}" data-cost="${m.cost_per_unit}" data-unit="${m.unit}" ${selected}>${m.name} (Rp ${Number(m.cost_per_unit).toLocaleString('id-ID')}/${m.unit})</option>`;
            });

            rowDiv.innerHTML = `
                <select class="form-control sel-mat" onchange="onMatSelect(this)" required>${options}</select>
                <input type="number" step="0.001" min="0.001" class="form-control inp-qty" placeholder="Jumlah" value="${qty}" oninput="calculateRecipeCost()" required>
                <input type="text" class="form-control inp-unit" placeholder="Satuan" value="${unit}" readonly>
                <input type="text" class="form-control inp-notes" placeholder="Catatan (opsional)" value="${notes}">
                <button type="button" onclick="this.parentElement.remove(); calculateRecipeCost();" style="border:none; background:#FEE2E2; color:#991B1B; padding:8px 12px; border-radius:8px; cursor:pointer; font-weight:bold;">&times;</button>
            `;

            container.appendChild(rowDiv);
        }

        function onMatSelect(selectElem) {
            const selectedOpt = selectElem.options[selectElem.selectedIndex];
            const unit = selectedOpt.getAttribute('data-unit') || 'kg';
            const row = selectElem.parentElement;
            row.querySelector('.inp-unit').value = unit;
            calculateRecipeCost();
        }

        function calculateRecipeCost() {
            let total = 0;
            const rows = document.querySelectorAll('.recipe-row');
            rows.forEach(r => {
                const sel = r.querySelector('.sel-mat');
                const qty = parseFloat(r.querySelector('.inp-qty').value) || 0;
                if (sel.selectedIndex > 0) {
                    const cost = parseFloat(sel.options[sel.selectedIndex].getAttribute('data-cost')) || 0;
                    total += (qty * cost);
                }
            });
            document.getElementById('totalRecipeCostDisplay').innerText = 'Rp ' + Math.round(total).toLocaleString('id-ID') + ' / pcs';
        }

        function submitRecipeForm(e) {
            const rows = document.querySelectorAll('.recipe-row');
            const items = [];
            rows.forEach(r => {
                const sel = r.querySelector('.sel-mat');
                const qty = parseFloat(r.querySelector('.inp-qty').value) || 0;
                const unit = r.querySelector('.inp-unit').value;
                const notes = r.querySelector('.inp-notes').value;
                if (sel.value && qty > 0) {
                    items.push({
                        material_id: parseInt(sel.value),
                        qty: qty,
                        unit: unit,
                        notes: notes
                    });
                }
            });

            if (items.length === 0) {
                alert('Tambahkan minimal 1 bahan baku ke resep!');
                e.preventDefault();
                return false;
            }

            document.getElementById('recipeItemsJson').value = JSON.stringify(items);
            return true;
        }

        // Baking Modal
        function openBakingModal() {
            document.getElementById('bakingModal').style.display = 'flex';
            calculateBakingNeeds();
        }

        function openBakingModalWithProduct(prodId, prodName) {
            document.getElementById('bakingModal').style.display = 'flex';
            document.getElementById('bakeProductSelect').value = prodId;
            calculateBakingNeeds();
        }

        function closeBakingModal() {
            document.getElementById('bakingModal').style.display = 'none';
        }

        function setBakeQty(qty) {
            const input = document.getElementById('bakeTargetQty');
            if (input) {
                input.value = qty;
                calculateBakingNeeds();
            }
        }

        function calculateBakingNeeds() {
            const prodId = document.getElementById('bakeProductSelect').value;
            const targetQty = parseInt(document.getElementById('bakeTargetQty').value) || 0;
            const container = document.getElementById('bakingMaterialsCheck');
            const btnSubmit = document.getElementById('btnSubmitBake');

            if (!prodId || targetQty <= 0) {
                container.innerHTML = '<span style="color: var(--text-muted);">Pilih produk dan target kuantitas untuk kalkulasi bahan.</span>';
                return;
            }

            const items = recipeGrouped[prodId] || [];
            if (items.length === 0) {
                container.innerHTML = '<span style="color: #991B1B; font-weight:700;">Produk ini belum memiliki resep (BOM)!</span>';
                btnSubmit.disabled = true;
                return;
            }

            let html = '<table style="width:100%; border-collapse:collapse; font-size:0.9em;">';
            html += '<tr style="border-bottom:1px solid #E2E8F0; color:#64748B; font-weight:700;"><td>Bahan</td><td>Dibutuhkan</td><td>Stok Gudang</td><td>Status</td></tr>';

            let allSafe = true;
            let totalCost = 0;

            items.forEach(it => {
                const needed = (parseFloat(it.quantity_required) * targetQty);
                // find in rawMaterials
                const mat = rawMaterials.find(m => m.id == it.raw_material_id);
                const currentStock = mat ? parseFloat(mat.current_stock) : 0;
                const cost = mat ? parseFloat(mat.cost_per_unit) : 0;
                totalCost += (needed * cost);

                const isOk = (currentStock >= needed);
                if (!isOk) allSafe = false;

                html += `<tr style="border-bottom:1px solid #F1F5F9; padding: 6px 0;">
                    <td style="padding:6px 0; font-weight:600;">${it.mat_name}</td>
                    <td>${needed.toFixed(3)} ${it.unit}</td>
                    <td>${currentStock.toFixed(2)} ${it.unit}</td>
                    <td><span class="badge-status ${isOk ? 'badge-safe' : 'badge-danger'}">${isOk ? 'Cukup' : 'Kurang'}</span></td>
                </tr>`;
            });

            html += '</table>';
            html += `<div style="margin-top:10px; font-weight:800; color:#166534; text-align:right;">Estimasi Total Biaya Bahan: Rp ${Math.round(totalCost).toLocaleString('id-ID')} (Rp ${Math.round(totalCost/targetQty).toLocaleString('id-ID')}/pcs)</div>`;

            container.innerHTML = html;
            btnSubmit.disabled = !allSafe;
            if (!allSafe) {
                container.innerHTML += '<div style="margin-top:8px; color:#DC2626; font-weight:700;">⚠️ Stok bahan baku tidak mencukupi untuk batch ini! Kurangi target atau buat PO pengadaan.</div>';
            }
        }
    </script>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>
</body>
</html>
