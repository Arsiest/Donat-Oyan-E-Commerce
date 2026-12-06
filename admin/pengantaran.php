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

$message = '';
$messageType = 'success';

// Handle Delivery Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. DISPATCH COURIER (BERANGKATKAN KURIR)
    if ($action === 'dispatch_courier') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $courierName = trim($_POST['courier_name'] ?? '');
        $courierPhone = trim($_POST['courier_phone'] ?? '');
        $trackingNumber = trim($_POST['tracking_number'] ?? '');
        $deliveryNotes = trim($_POST['delivery_notes'] ?? '');

        if ($orderId > 0 && !empty($courierName)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE `orders` 
                    SET `delivery_status` = 'on_the_way',
                        `courier_name` = ?,
                        `courier_phone` = ?,
                        `tracking_number` = ?,
                        `delivery_notes` = ?,
                        `dispatched_at` = NOW(),
                        `status` = 'processing'
                    WHERE `id` = ?
                ");
                $stmt->execute([$courierName, $courierPhone, $trackingNumber, $deliveryNotes, $orderId]);

                logActivity(
                    'DELIVERY_DISPATCH',
                    'Pengantaran',
                    "Kurir '{$courierName}' telah diberangkatkan untuk mengantar Pesanan #ORD-" . sprintf('%03d', $orderId) . " (Resi/No: {$trackingNumber})",
                    'info'
                );

                $message = "Kurir berhasil ditugaskan! Pesanan #ORD-" . sprintf('%03d', $orderId) . " kini dalam status 'Dalam Perjalanan'.";
            } catch (PDOException $e) {
                $message = "Gagal memperbarui status pengantaran: " . $e->getMessage();
                $messageType = 'error';
            }
        }
    }

    // 2. CONFIRM DELIVERY RECEIVED (SELESAIKAN PENGANTARAN)
    elseif ($action === 'confirm_delivered') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $receivedBy = trim($_POST['received_by'] ?? 'Pelanggan Langsung');
        $deliveryNotes = trim($_POST['delivery_notes'] ?? '');

        if ($orderId > 0) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE `orders` 
                    SET `delivery_status` = 'delivered',
                        `received_by` = ?,
                        `delivered_at` = NOW(),
                        `status` = 'delivered',
                        `payment_status` = 'paid'
                    WHERE `id` = ?
                ");
                $stmt->execute([$receivedBy, $orderId]);

                // Integrasi Jurnal Akuntansi Otomatis saat Pengantaran Selesai / Diterima
                require_once __DIR__ . '/../includes/accounting.php';
                ensureSaleJournalRecorded($pdo, $orderId, 'Konfirmasi Pengantaran Admin');

                logActivity(
                    'DELIVERY_CONFIRMED',
                    'Pengantaran',
                    "Pesanan #ORD-" . sprintf('%03d', $orderId) . " telah dikonfirmasi DITERIMA oleh '{$receivedBy}' (Jurnal Penjualan otomatis dibukukan)",
                    'info'
                );

                $message = "Pengantaran untuk Pesanan #ORD-" . sprintf('%03d', $orderId) . " telah diselesaikan! Status menjadi 'Sudah Diterima'.";
            } catch (PDOException $e) {
                $message = "Gagal menyelesaikan pengantaran: " . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

// Filter Status
$statusFilter = trim($_GET['status'] ?? '');
$where = ["(o.shipping_method LIKE '%delivery%' OR o.shipping_address != 'Ambil di Toko' OR o.delivery_status IS NOT NULL)"];
$params = [];

if (!empty($statusFilter)) {
    $where[] = "o.delivery_status = ?";
    $params[] = $statusFilter;
}

$search = trim($_GET['q'] ?? '');
if (!empty($search)) {
    $where[] = "(u.full_name LIKE ? OR o.shipping_address LIKE ? OR o.courier_name LIKE ? OR o.id = ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = (int)$search;
}

$whereSql = implode(" AND ", $where);

// Metrics
$totalDeliveryOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE (o.shipping_method LIKE '%delivery%' OR o.shipping_address != 'Ambil di Toko' OR o.delivery_status IS NOT NULL)")->fetchColumn();
$pendingCourierCount = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE (o.shipping_method LIKE '%delivery%' OR o.shipping_address != 'Ambil di Toko') AND (o.delivery_status = 'pending_courier' OR o.delivery_status IS NULL) AND o.status != 'cancelled'")->fetchColumn();
$onTheWayCount = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE o.delivery_status = 'on_the_way'")->fetchColumn();
$deliveredCount = (int)$pdo->query("SELECT COUNT(*) FROM orders o WHERE o.delivery_status = 'delivered'")->fetchColumn();

// Fetch Deliveries
$sql = "
    SELECT o.*, u.full_name, u.email, u.phone as customer_phone,
           GROUP_CONCAT(CONCAT(p.name, ' (x', oi.quantity, ')') SEPARATOR ', ') as items_summary,
           SUM(oi.quantity) as total_qty
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN products p ON oi.product_id = p.id
    WHERE $whereSql
    GROUP BY o.id
    ORDER BY o.id DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$deliveries = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pengantaran &amp; Kurir - Donat Oyan Admin</title>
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
        .kpi-value { font-size: 1.6em; font-weight: 800; color: var(--brand-dark); line-height: 1.1; }
        .kpi-label { font-size: 0.82em; color: var(--text-muted); font-weight: 600; margin-top: 4px; }

        /* Content Card */
        .content-card { background: var(--card-bg); border-radius: 18px; border: 1px solid var(--border-subtle); box-shadow: 0 4px 20px rgba(59, 30, 22, 0.03); overflow: hidden; margin-bottom: 30px; }
        .card-header-bar { padding: 18px 24px; border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }

        table.doyan-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9em; }
        table.doyan-table th { background: var(--table-header-tint); color: var(--brand-dark); font-weight: 700; padding: 14px 18px; font-size: 0.82em; text-transform: uppercase; border-bottom: 1px solid var(--border-subtle); white-space: nowrap; }
        table.doyan-table td { padding: 16px 18px; border-bottom: 1px solid #F8F4EE; color: var(--text-main); vertical-align: middle; }
        table.doyan-table tr:hover td { background-color: #FDFAF6; }

        /* Badges */
        .badge { display: inline-flex; align-items: center; gap: 5px; padding: 5px 12px; border-radius: 20px; font-size: 0.78em; font-weight: 700; }
        .badge-pending { background: #FEF3C7; color: #D97706; }
        .badge-ontheway { background: #E0F2FE; color: #0284C7; }
        .badge-delivered { background: #DCFCE7; color: #16A34A; }

        .btn-action-primary { background: var(--brand-orange); color: #FFFFFF; border: none; padding: 8px 14px; border-radius: 10px; font-size: 0.84em; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; text-decoration: none; }
        .btn-action-primary:hover { background: var(--brand-orange-hover); }
        .btn-action-success { background: #10B981; color: #FFFFFF; border: none; padding: 8px 14px; border-radius: 10px; font-size: 0.84em; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; }
        .btn-action-success:hover { background: #059669; }

        .alert-banner { padding: 14px 20px; border-radius: 12px; margin-bottom: 22px; font-size: 0.9em; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .alert-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }

        /* Filter Switcher */
        .filter-pills { display: flex; gap: 8px; flex-wrap: wrap; }
        .pill-btn { background: #FAF7F2; border: 1px solid var(--border-subtle); padding: 7px 14px; border-radius: 20px; font-size: 0.85em; font-weight: 600; color: var(--text-muted); text-decoration: none; transition: all 0.2s; }
        .pill-btn.active { background: var(--brand-dark); color: #FFFFFF; border-color: var(--brand-dark); }

        /* Modal Styles */
        .modal-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(35, 24, 21, 0.6); backdrop-filter: blur(4px); display: none; align-items: center; justify-content: center; z-index: 99999; padding: 20px; }
        .modal-overlay.active { display: flex; }
        .modal-box { background: #FFFFFF; width: 100%; max-width: 520px; border-radius: 20px; box-shadow: 0 25px 60px rgba(0,0,0,0.25); overflow: hidden; animation: modalFadeIn 0.25s ease-out; }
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
                <h1 class="page-title">Manajemen Pengantaran &amp; Kurir</h1>
                <p class="page-subtitle">Monitoring status pengiriman kurir, resi, penugasan armada, dan bukti serah terima pesanan.</p>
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
                <div class="kpi-icon-box" style="background: #FEF3C7; color: #D97706;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo $pendingCourierCount; ?> Pesanan</div>
                    <div class="kpi-label">Menunggu Penugasan Kurir</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #E0F2FE; color: #0284C7;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo $onTheWayCount; ?> Kurir</div>
                    <div class="kpi-label">Dalam Perjalanan (In Transit)</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #DCFCE7; color: #16A34A;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo $deliveredCount; ?> Pesanan</div>
                    <div class="kpi-label">Selesai Diterima</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #F3E8FF; color: #7E22CE;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo $totalDeliveryOrders; ?> Pesanan</div>
                    <div class="kpi-label">Total Pesanan Pengantaran</div>
                </div>
            </div>
        </div>

        <!-- Deliveries Table Card -->
        <div class="content-card">
            <div class="card-header-bar">
                <div class="filter-pills">
                    <a href="pengantaran.php" class="pill-btn <?php echo empty($statusFilter) ? 'active' : ''; ?>">Semua Pengantaran</a>
                    <a href="pengantaran.php?status=pending_courier" class="pill-btn <?php echo $statusFilter === 'pending_courier' ? 'active' : ''; ?>">Menunggu Kurir (<?php echo $pendingCourierCount; ?>)</a>
                    <a href="pengantaran.php?status=on_the_way" class="pill-btn <?php echo $statusFilter === 'on_the_way' ? 'active' : ''; ?>">Dalam Perjalanan (<?php echo $onTheWayCount; ?>)</a>
                    <a href="pengantaran.php?status=delivered" class="pill-btn <?php echo $statusFilter === 'delivered' ? 'active' : ''; ?>">Sudah Diterima (<?php echo $deliveredCount; ?>)</a>
                </div>

                <form method="GET" action="" style="display: flex; gap: 8px;">
                    <?php if (!empty($statusFilter)): ?>
                        <input type="hidden" name="status" value="<?php echo htmlspecialchars($statusFilter); ?>">
                    <?php endif; ?>
                    <input type="text" name="q" placeholder="Cari nama, alamat, no order..." value="<?php echo htmlspecialchars($search); ?>" style="padding: 7px 14px; border-radius: 20px; border: 1px solid var(--border-subtle); outline: none; font-size: 0.88em;">
                    <button type="submit" style="background: var(--brand-dark); color: #fff; border: none; padding: 7px 14px; border-radius: 20px; cursor: pointer; font-size: 0.85em;">Cari</button>
                </form>
            </div>

            <div class="table-responsive">
                <table class="doyan-table">
                    <thead>
                        <tr>
                            <th>No. Pesanan</th>
                            <th>Penerima &amp; Alamat</th>
                            <th>Ringkasan Pesanan</th>
                            <th>Status Pengantaran</th>
                            <th>Kurir &amp; Resi</th>
                            <th>Waktu Kirim / Terima</th>
                            <th style="text-align: right;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($deliveries)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 40px; color: var(--text-muted);">
                                    Tidak ada data pesanan pengantaran pada filter ini.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($deliveries as $del): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 800; font-family: 'Consolas', monospace; color: var(--brand-dark); font-size: 1.05em;">
                                            #ORD-<?php echo sprintf('%03d', $del['id']); ?>
                                        </div>
                                        <div style="font-size: 0.78em; color: var(--text-muted);">
                                            <?php echo date('d M Y, H:i', strtotime($del['created_at'])); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="font-weight: 700; color: var(--brand-dark);"><?php echo htmlspecialchars($del['full_name'] ?? 'Pelanggan'); ?></div>
                                        <div style="font-size: 0.82em; color: #475569; margin-top: 2px; display: flex; align-items: center; gap: 4px;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                                            <span><?php echo htmlspecialchars($del['customer_phone'] ?? '-'); ?></span>
                                        </div>
                                        <div style="font-size: 0.8em; color: var(--text-muted); margin-top: 3px; max-width: 250px; line-height: 1.35; display: flex; align-items: flex-start; gap: 4px;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0; margin-top:2px;"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                                            <span><?php echo htmlspecialchars($del['shipping_address'] ?? 'Ambil di Toko'); ?></span>
                                        </div>
                                        <?php if (!empty($del['delivery_notes'])): ?>
                                            <div style="font-size: 0.76em; color: #92400E; background: #FEF3C7; border: 1px solid #FDE68A; padding: 2px 7px; border-radius: 5px; margin-top: 4px; display: inline-block;">
                                                <strong>Catatan Kurir:</strong> <?php echo htmlspecialchars($del['delivery_notes']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="font-size: 0.88em; font-weight: 600; color: var(--brand-dark);">
                                            <?php echo htmlspecialchars($del['items_summary'] ?? 'Donat'); ?>
                                        </div>
                                        <div style="font-size: 0.8em; color: var(--text-muted); margin-top: 3px;">
                                            Total: <strong>Rp <?php echo number_format($del['total_amount'], 0, ',', '.'); ?></strong>
                                        </div>
                                    </td>
                                    <td>
                                        <?php 
                                        $dStatus = $del['delivery_status'] ?? 'pending_courier';
                                        if ($dStatus === 'on_the_way'): ?>
                                            <span class="badge badge-ontheway">DALAM PERJALANAN</span>
                                        <?php elseif ($dStatus === 'delivered'): ?>
                                            <span class="badge badge-delivered">SUDAH DITERIMA</span>
                                        <?php else: ?>
                                            <span class="badge badge-pending">MENUNGGU KURIR</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($del['courier_name'])): ?>
                                            <div style="font-weight: 700; color: var(--brand-dark); font-size: 0.9em; display: flex; align-items: center; gap: 5px;">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#D95328" stroke-width="2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                                                <span><?php echo htmlspecialchars($del['courier_name']); ?></span>
                                            </div>
                                            <?php if (!empty($del['courier_phone'])): ?>
                                                <div style="font-size: 0.78em; color: var(--text-muted);">
                                                    Telp: <?php echo htmlspecialchars($del['courier_phone']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($del['tracking_number'])): ?>
                                                <div style="font-size: 0.78em; font-family:'Consolas', monospace; color: #0284C7; font-weight: 700;">
                                                    Resi: <?php echo htmlspecialchars($del['tracking_number']); ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color: #A0AEC0; font-size: 0.85em;">Belum Ditugaskan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($dStatus === 'delivered'): ?>
                                            <div style="font-size: 0.85em; font-weight: 700; color: #16A34A;">
                                                ✓ Diterima: <?php echo !empty($del['delivered_at']) ? date('d M, H:i', strtotime($del['delivered_at'])) : '-'; ?>
                                            </div>
                                            <div style="font-size: 0.78em; color: var(--text-muted);">
                                                Penerima: <strong><?php echo htmlspecialchars($del['received_by'] ?? 'Pelanggan'); ?></strong>
                                            </div>
                                        <?php elseif ($dStatus === 'on_the_way'): ?>
                                            <div style="font-size: 0.85em; font-weight: 600; color: #0284C7; display: flex; align-items: center; gap: 4px;">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                                <span>Berangkat: <?php echo !empty($del['dispatched_at']) ? date('d M, H:i', strtotime($del['dispatched_at'])) : '-'; ?></span>
                                            </div>
                                        <?php else: ?>
                                            <span style="font-size: 0.82em; color: var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: flex; gap: 6px; justify-content: flex-end;">
                                            <?php if ($dStatus === 'pending_courier' || empty($dStatus)): ?>
                                                <button type="button" class="btn-action-primary" onclick="openDispatchModal(<?php echo htmlspecialchars(json_encode($del), ENT_QUOTES, 'UTF-8'); ?>)">
                                                    Tugaskan Kurir
                                                </button>
                                            <?php elseif ($dStatus === 'on_the_way'): ?>
                                                <button type="button" class="btn-action-success" onclick="openConfirmDeliveredModal(<?php echo htmlspecialchars(json_encode($del), ENT_QUOTES, 'UTF-8'); ?>)">
                                                    Telah Diterima
                                                </button>
                                            <?php else: ?>
                                                <a href="../cetak_struk.php?order_id=<?php echo $del['id']; ?>" target="_blank" class="btn-action-primary" style="background:#475569;">
                                                    Cetak Struk
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Modal 1: Tugaskan & Berangkatkan Kurir -->
    <div class="modal-overlay" id="dispatchModal" onclick="handleModalOverlay(event, 'dispatchModal')">
        <div class="modal-box">
            <div class="modal-header">
                <div>
                    <h3 style="font-size: 1.2em; font-weight: 800; color: var(--brand-dark);" id="dispatchTitle">Tugaskan Kurir Pengantaran</h3>
                    <p style="font-size: 0.82em; color: var(--text-muted);" id="dispatchSubtitle">-</p>
                </div>
                <button type="button" onclick="closeDispatchModal()" style="background: none; border: none; font-size: 1.4em; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="dispatch_courier">
                <input type="hidden" name="order_id" id="dispatchOrderId">

                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Pilih Kurir / Armada Pengantaran *</label>
                        <select name="courier_name" id="dispatchCourierSelect" class="form-select" onchange="handleCourierPreset(this)" required>
                            <option value="">-- Pilih Kurir --</option>
                            <option value="Budi Pratama (Kurir Internal Doyan)" data-phone="0812-3456-7890">Budi Pratama (Kurir Internal Doyan)</option>
                            <option value="Rian Hidayat (Kurir Internal Doyan)" data-phone="0813-8877-6655">Rian Hidayat (Kurir Internal Doyan)</option>
                            <option value="GrabExpress Instant" data-phone="">GrabExpress Instant</option>
                            <option value="GoSend Instant / Sameday" data-phone="">GoSend Instant / Sameday</option>
                            <option value="Lalamove Motor" data-phone="">Lalamove Motor</option>
                            <option value="Kurir Lainnya" data-phone="">Lainnya / Manual</option>
                        </select>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label">No. Telepon / HP Kurir</label>
                            <input type="text" name="courier_phone" id="dispatchCourierPhone" class="form-input" placeholder="0812-xxxx-xxxx">
                        </div>
                        <div class="form-group">
                            <label class="form-label">No. Resi / Kode Tracking</label>
                            <input type="text" name="tracking_number" id="dispatchTrackingNo" class="form-input" placeholder="Contoh: GRAB-88912">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Catatan Pengantaran</label>
                        <textarea name="delivery_notes" class="form-input" rows="2" placeholder="Contoh: Jangan dibanting, simpan di pos satpam jika tidak ada orang"></textarea>
                    </div>
                </div>

                <div style="padding: 16px 24px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: flex-end; gap: 10px; background: #FAF7F2;">
                    <button type="button" onclick="closeDispatchModal()" class="btn-action-primary" style="background:#E2E8F0; color:#334155;">Batal</button>
                    <button type="submit" class="btn-action-primary">Tugaskan &amp; Kirim Sekarang</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Konfirmasi Selesai / Diterima -->
    <div class="modal-overlay" id="confirmDeliveredModal" onclick="handleModalOverlay(event, 'confirmDeliveredModal')">
        <div class="modal-box" style="max-width: 480px;">
            <div class="modal-header">
                <div>
                    <h3 style="font-size: 1.2em; font-weight: 800; color: var(--brand-dark);">Konfirmasi Barang Diterima</h3>
                    <p style="font-size: 0.82em; color: var(--text-muted);" id="deliveredModalSubtitle">-</p>
                </div>
                <button type="button" onclick="closeConfirmDeliveredModal()" style="background: none; border: none; font-size: 1.4em; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="confirm_delivered">
                <input type="hidden" name="order_id" id="deliveredOrderId">

                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Nama Penerima Barang *</label>
                        <input type="text" name="received_by" id="deliveredReceivedBy" class="form-input" required placeholder="Contoh: Pelanggan Sendiri / Satpam Pak Joko">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Catatan Serah Terima</label>
                        <textarea name="delivery_notes" class="form-input" rows="2" placeholder="Contoh: Diterima dalam kondisi baik dan rapi"></textarea>
                    </div>
                </div>

                <div style="padding: 16px 24px; border-top: 1px solid var(--border-subtle); display: flex; justify-content: flex-end; gap: 10px; background: #FAF7F2;">
                    <button type="button" onclick="closeConfirmDeliveredModal()" class="btn-action-primary" style="background:#E2E8F0; color:#334155;">Batal</button>
                    <button type="submit" class="btn-action-success">✓ Selesaikan Pengantaran</button>
                </div>
            </form>
        </div>
    </div>

    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>

    <script>
        function openDispatchModal(del) {
            document.getElementById('dispatchOrderId').value = del.id;
            document.getElementById('dispatchTitle').textContent = `Tugaskan Kurir #ORD-${String(del.id).padStart(3, '0')}`;
            document.getElementById('dispatchSubtitle').textContent = `Penerima: ${del.full_name} | ${del.shipping_address}`;
            document.getElementById('dispatchTrackingNo').value = `DOYAN-${Date.now().toString().slice(-6)}`;
            document.getElementById('dispatchModal').classList.add('active');
        }

        function closeDispatchModal() {
            document.getElementById('dispatchModal').classList.remove('active');
        }

        function handleCourierPreset(select) {
            const opt = select.options[select.selectedIndex];
            const phone = opt.getAttribute('data-phone') || '';
            document.getElementById('dispatchCourierPhone').value = phone;
        }

        function openConfirmDeliveredModal(del) {
            document.getElementById('deliveredOrderId').value = del.id;
            document.getElementById('deliveredModalSubtitle').textContent = `Pesanan #ORD-${String(del.id).padStart(3, '0')} untuk ${del.full_name}`;
            document.getElementById('deliveredReceivedBy').value = del.full_name || 'Pelanggan Langsung';
            document.getElementById('confirmDeliveredModal').classList.add('active');
        }

        function closeConfirmDeliveredModal() {
            document.getElementById('confirmDeliveredModal').classList.remove('active');
        }

        function handleModalOverlay(e, modalId) {
            if (e.target.id === modalId) {
                document.getElementById(modalId).classList.remove('active');
            }
        }
    </script>
</body>
</html>
