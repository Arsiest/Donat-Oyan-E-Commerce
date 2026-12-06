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

// Handle AJAX Status Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    header('Content-Type: application/json');
    $order_id = (int)($_POST['order_id'] ?? 0);
    $new_status = trim($_POST['status'] ?? 'pending');
    
    $allowed = ['pending', 'processing', 'delivered', 'cancelled'];
    if ($order_id > 0 && in_array($new_status, $allowed)) {
        try {
            $orderStmt = $pdo->prepare("SELECT id, payment_method, payment_status, shipping_method, midtrans_order_id FROM orders WHERE id = ?");
            $orderStmt->execute([$order_id]);
            $curOrd = $orderStmt->fetch(PDO::FETCH_ASSOC);

            $new_payment_status = $curOrd['payment_status'] ?? 'unpaid';
            if ($new_status === 'delivered') {
                $new_payment_status = 'paid';
            } elseif ($new_status === 'cancelled') {
                if ($curOrd['payment_status'] !== 'paid') {
                    $new_payment_status = 'failed';
                }
            }

            // Rollback stok jika pesanan dibatalkan
            if ($new_status === 'cancelled' && ($curOrd['status'] ?? '') !== 'cancelled') {
                $itemCancelStmt = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
                $itemCancelStmt->execute([$order_id]);
                $cItems = $itemCancelStmt->fetchAll(PDO::FETCH_ASSOC);

                $retStock = $pdo->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
                $getCurStock = $pdo->prepare("SELECT stock, name FROM products WHERE id = ?");
                $insCancelMov = $pdo->prepare("
                    INSERT INTO stock_movements (item_type, item_id, item_name, movement_type, quantity, previous_stock, new_stock, reference_no, notes, created_by)
                    VALUES ('product', ?, ?, 'cancel_return', ?, ?, ?, ?, 'Pengembalian stok pesanan dibatalkan', 'Admin')
                ");

                foreach ($cItems as $ci) {
                    $pId = (int)$ci['product_id'];
                    $qty = (int)$ci['quantity'];
                    $getCurStock->execute([$pId]);
                    $pData = $getCurStock->fetch(PDO::FETCH_ASSOC);
                    $prevStk = (int)($pData['stock'] ?? 0);
                    $nextStk = $prevStk + $qty;

                    $retStock->execute([$qty, $pId]);
                    $insCancelMov->execute([
                        $pId,
                        $pData['name'] ?? 'Donat',
                        $qty,
                        $prevStk,
                        $nextStk,
                        '#ORD-' . $order_id
                    ]);
                }
            }

            if ($new_status === 'delivered' && ($curOrd['shipping_method'] ?? '') === 'delivery') {
                $stmt = $pdo->prepare("UPDATE orders SET status = ?, payment_status = ?, delivery_status = 'delivered', delivered_at = IFNULL(delivered_at, NOW()), received_by = IFNULL(received_by, 'Diterima Pelanggan') WHERE id = ?");
                $stmt->execute([$new_status, $new_payment_status, $order_id]);
            } else {
                $stmt = $pdo->prepare("UPDATE orders SET status = ?, payment_status = ? WHERE id = ?");
                $stmt->execute([$new_status, $new_payment_status, $order_id]);
            }

            // Integrasi Jurnal Akuntansi saat pesanan Selesai / Lunas
            if ($new_status === 'delivered' || $new_payment_status === 'paid') {
                require_once __DIR__ . '/../includes/accounting.php';
                ensureSaleJournalRecorded($pdo, $order_id, 'Admin Complete');
            }

            $ordCode = '#ORD-' . sprintf('%03d', $order_id);
            logActivity('update_order_status', 'orders', "Mengubah status pesanan {$ordCode} menjadi '{$new_status}' (status bayar: {$new_payment_status})", 'info');

            // Hitung ulang summary counter tab
            $countAll = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
            $countProcessing = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending', 'processing')")->fetchColumn();
            $countCompleted = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('delivered', 'completed')")->fetchColumn();
            $countCancelled = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'cancelled'")->fetchColumn();

            echo json_encode([
                'status' => 'success',
                'order_id' => $order_id,
                'new_status' => $new_status,
                'payment_status' => $new_payment_status,
                'counts' => [
                    'all' => $countAll,
                    'processing' => $countProcessing,
                    'completed' => $countCompleted,
                    'cancelled' => $countCancelled
                ],
                'message' => "Status pesanan #ORD-" . sprintf('%03d', $order_id) . " berhasil diubah ke " . strtoupper($new_status)
            ]);
        } catch(PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Data tidak valid']);
    }
    exit;
}

// Fetch All Orders with Customers & Items Summary
$sql = "SELECT o.*, u.full_name, u.email, u.phone,
        COALESCE(SUM(oi.quantity), 1) as total_qty,
        GROUP_CONCAT(CONCAT(p.name, ' (x', oi.quantity, ')') SEPARATOR ', ') as items_summary
        FROM orders o
        LEFT JOIN users u ON o.user_id = u.id
        LEFT JOIN order_items oi ON o.id = oi.order_id
        LEFT JOIN products p ON oi.product_id = p.id
        GROUP BY o.id
        ORDER BY o.id DESC";
$orders = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Count summary for tabs
$countAll = count($orders);
$countProcessing = 0;
$countCompleted = 0;
$countCancelled = 0;

foreach ($orders as $ord) {
    $st = strtolower($ord['status']);
    if ($st === 'pending' || $st === 'processing') {
        $countProcessing++;
    } elseif ($st === 'delivered' || $st === 'completed') {
        $countCompleted++;
    } elseif ($st === 'cancelled') {
        $countCancelled++;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pesanan - Donat Oyan Admin</title>
    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-canvas: #FAF7F2;         /* Warm cream background matching dashboard */
            --card-bg: #FFFFFF;
            --brand-dark: #3B1E16;       /* Deep dark chocolate brown */
            --brand-orange: #D95328;     /* Warm terracotta / orange */
            --brand-orange-hover: #BF441D;
            --text-main: #231815;
            --text-muted: #8E7C77;
            --border-subtle: #F0EAE1;
            --table-header-tint: #F7EFE6; /* Warm tinted header */
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        body {
            background-color: var(--bg-canvas);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
        }

        /* Top Bar Controls */
        .search-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .search-icon {
            position: absolute;
            left: 18px;
            color: #A0AEC0;
            font-size: 14px;
        }

        .search-input {
            width: 100%;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 50px;
            padding: 10px 18px 10px 44px;
            font-size: 0.88em;
            color: #2D3748;
            outline: none;
            transition: all 0.25s ease;
        }

        .search-input:focus {
            background: #FFFFFF;
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 3px rgba(217, 83, 40, 0.15);
        }

        .btn-view-shop {
            background: #FFFFFF;
            border: 1px solid var(--border-subtle);
            color: #554540;
            text-decoration: none;
            font-size: 0.85em;
            font-weight: 600;
            padding: 9px 18px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
            transition: all 0.2s;
            white-space: nowrap;
        }
        .btn-view-shop:hover {
            background: #F8FAFC;
            color: #1A202C;
        }

        /* --- UNIFIED BAKERY SIDEBAR --- */
        .sidebar {
            width: 260px;
            min-width: 260px;
            background-color: #3B1E16;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 100vh;
            padding: 28px 18px 24px 18px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 8px 26px 8px;
            text-decoration: none;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            margin-bottom: 22px;
        }

        .brand-logo-box {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, #5D3528 0%, #452219 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            flex-shrink: 0;
        }

        .brand-text-box {
            display: flex;
            flex-direction: column;
            line-height: 1.15;
        }

        .brand-name {
            font-family: 'Poppins', sans-serif;
            font-size: 1.18em;
            font-weight: 800;
            color: #FFFFFF;
            letter-spacing: -0.3px;
        }

        .brand-tagline {
            font-size: 0.65em;
            font-weight: 700;
            color: #BFA598;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-top: 2px;
        }

        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 16px;
            color: #D7C4BA;
            text-decoration: none;
            font-size: 0.9em;
            font-weight: 600;
            border-radius: 12px;
            transition: all 0.22s ease;
        }

        .sidebar-link:hover {
            background: rgba(255, 255, 255, 0.08);
            color: #FFFFFF;
            transform: translateX(2px);
        }

        .sidebar-link.active-main {
            background-color: #542F24;
            color: #FFFFFF;
            font-weight: 700;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.18);
        }

        .sidebar-footer {
            margin-top: 24px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        
        .promo-card-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #EDE0D0;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .promo-title {
            font-size: 0.82em;
            font-weight: 700;
            color: #3B1E16;
        }

        .promo-desc {
            font-size: 0.72em;
            color: #8C7065;
            font-weight: 500;
        }

        .sidebar-profile-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 14px;
            padding: 10px 12px;
        }

        .profile-avatar-circle {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #734232;
            color: #FFFFFF;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8em;
            font-weight: 800;
            flex-shrink: 0;
        }

        .profile-user-name {
            font-size: 0.82em;
            font-weight: 700;
            color: #FFFFFF;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .profile-user-role {
            font-size: 0.7em;
            color: #BFA598;
        }

        .btn-sidebar-logout {
            color: #BFA598;
            background: transparent;
            border: none;
            padding: 6px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-sidebar-logout:hover {
            color: #FF8A80;
            background: rgba(255, 255, 255, 0.08);
        }

        /* --- MAIN CONTENT CONTAINER --- */
        .main-content {
            flex: 1;
            padding: 30px 40px;
            max-width: 1400px;
            animation: fadeInPage 0.4s ease-out;
        }

        @keyframes fadeInPage {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* MAIN CARD CONTAINER (Order History Card) */
        .order-card-container {
            background: var(--card-bg);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            padding: 32px 36px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.03);
            transition: all 0.3s ease;
        }

        /* Header Row: Title & Top Controls */
        .order-card-header {
            margin-bottom: 25px;
        }

        .order-card-title {
            font-size: 1.45em;
            font-weight: 800;
            color: #1A202C;
            letter-spacing: -0.5px;
        }

        .order-card-subtitle {
            font-size: 0.86em;
            color: var(--text-muted);
            margin-top: 4px;
        }

        /* --- TABS & DATE FILTER ROW (EXACT REFERENCE IMAGE) --- */
        .filter-header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 26px;
            border-bottom: 1px solid #EDF2F7;
            padding-bottom: 16px;
        }

        /* Interactive Status Tabs (Top Left) */
        .status-tabs-wrapper {
            display: flex;
            gap: 28px;
            position: relative;
        }

        .tab-btn {
            background: transparent;
            border: none;
            font-size: 0.92em;
            font-weight: 600;
            color: #718096;
            cursor: pointer;
            padding: 8px 4px 14px;
            position: relative;
            transition: color 0.25s ease;
            font-family: inherit;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .tab-btn:hover {
            color: #1A202C;
        }

        .tab-btn.active {
            color: #1A202C;
            font-weight: 800;
        }

        /* Animated Sliding Orange Indicator */
        .tab-indicator {
            position: absolute;
            bottom: -1px;
            height: 3px;
            background: var(--brand-orange);
            border-radius: 3px 3px 0 0;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .tab-badge-pill {
            font-size: 0.75em;
            padding: 2px 7px;
            border-radius: 50px;
            background: #EDF2F7;
            color: #4A5568;
            font-weight: 700;
        }
        .tab-btn.active .tab-badge-pill {
            background: #FFF5F2;
            color: var(--brand-orange);
        }

        /* Date Range Filter (Top Right) */
        .date-range-filter {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .date-pill-input {
            display: flex;
            align-items: center;
            gap: 8px;
            background: #FFFFFF;
            border: 1px solid #CBD5E0;
            border-radius: 50px;
            padding: 7px 16px;
            font-size: 0.85em;
            color: #2D3748;
            font-weight: 600;
            box-shadow: 0 2px 5px rgba(0,0,0,0.02);
            transition: border-color 0.2s;
        }
        .date-pill-input:focus-within {
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 3px rgba(242, 92, 34, 0.12);
        }

        .date-pill-input input[type="date"] {
            border: none;
            outline: none;
            font-family: inherit;
            font-size: 0.95em;
            color: #2D3748;
            background: transparent;
            cursor: pointer;
        }

        .date-separator {
            font-size: 0.85em;
            font-weight: 600;
            color: #718096;
        }

        .btn-reset-filter {
            background: #F1F4F8;
            color: #4A5568;
            border: none;
            padding: 7px 14px;
            border-radius: 50px;
            font-size: 0.8em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-reset-filter:hover {
            background: #E2E8F0;
            color: #1A202C;
        }

        .btn-sync-midtrans {
            background: var(--brand-orange);
            color: #FFFFFF;
            border: none;
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 0.8em;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.25s ease;
            box-shadow: 0 2px 8px rgba(242, 92, 34, 0.25);
            white-space: nowrap;
        }
        .btn-sync-midtrans:hover {
            background: var(--brand-orange-hover);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(242, 92, 34, 0.35);
        }
        .btn-sync-midtrans:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }
        .sync-icon.spinning {
            display: inline-block;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Outline Print Button */
        .btn-print-report {
            background: #FFFFFF;
            color: #1E293B;
            border: 1.5px solid #CBD5E1;
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 0.8em;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.04);
            white-space: nowrap;
            text-decoration: none;
            font-family: inherit;
        }
        .btn-print-report:hover {
            background: #F8FAFC;
            border-color: #94A3B8;
            color: #0F172A;
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(0, 0, 0, 0.08);
        }

        .payment-badge {
            font-size: 0.73em;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
            letter-spacing: 0.2px;
        }
        .payment-paid {
            background: #E6F4EA;
            color: #137333;
            border: 1px solid #CEEAD6;
        }
        .payment-unpaid {
            background: #FEF7E0;
            color: #B06000;
            border: 1px solid #FEEFC3;
        }
        .payment-failed {
            background: #FCE8E6;
            color: #C5221F;
            border: 1px solid #FAD2CF;
        }

        /* --- SORTABLE DATA TABLE --- */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        .order-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88em;
        }

        /* Soft Tinted Header Row matching Reference Image */
        .order-table th {
            background: var(--table-header-tint);
            color: #4A5568;
            font-weight: 700;
            padding: 16px 20px;
            text-align: left;
            border: none;
            user-select: none;
            cursor: pointer;
            transition: background 0.2s;
            white-space: nowrap;
        }
        .order-table th:first-child { border-radius: 12px 0 0 12px; }
        .order-table th:last-child { border-radius: 0 12px 12px 0; }

        .order-table th:hover {
            background: #E2EBF4;
        }

        .sort-icon {
            font-size: 11px;
            color: #A0AEC0;
            margin-left: 5px;
        }

        .order-table td {
            padding: 18px 20px;
            border-bottom: 1px solid #F1F5F9;
            color: #2D3748;
            vertical-align: middle;
            transition: background 0.15s;
        }

        .order-row {
            transition: opacity 0.25s ease, transform 0.25s ease;
        }
        .order-row:hover td {
            background: #FAFCFE;
        }

        .order-id-badge {
            font-weight: 700;
            color: #1A202C;
            letter-spacing: 0.5px;
        }

        .customer-title {
            font-weight: 700;
            color: #1A202C;
            font-size: 0.95em;
        }

        .items-detail-text {
            font-size: 0.8em;
            color: #718096;
            margin-top: 3px;
            line-height: 1.4;
            max-width: 380px;
        }

        .total-price-text {
            font-weight: 800;
            color: #1A202C;
            font-size: 1.05em;
        }

        .qty-badge {
            font-weight: 600;
            color: #4A5568;
        }

        /* Color-Coded Status Badges */
        .status-badge {
            font-size: 0.82em;
            font-weight: 700;
            padding: 5px 14px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-transform: capitalize;
        }

        .status-delivered {
            background: #DEF7EC;
            color: #03543F;
        }
        .status-processing {
            background: #FEF3C7;
            color: #92400E;
        }
        .status-cancelled {
            background: #FDE8E8;
            color: #9B1C1C;
        }

        /* Inline Status Selector Dropdown */
        .inline-status-select {
            padding: 6px 10px;
            border-radius: 8px;
            border: 1px solid #CBD5E0;
            font-size: 0.82em;
            font-weight: 600;
            font-family: inherit;
            background: #FFFFFF;
            cursor: pointer;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .inline-status-select:focus {
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 2px rgba(242, 92, 34, 0.15);
        }

        /* --- CIRCULAR PAGINATION (BOTTOM CENTER) --- */
        .pagination-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 35px;
            padding-top: 20px;
            border-top: 1px solid #EDF2F7;
        }

        .page-arrow, .page-circle {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85em;
            font-weight: 700;
            text-decoration: none;
            color: #4A5568;
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .page-circle:hover, .page-arrow:hover {
            background: #F8FAFC;
            border-color: #CBD5E0;
            color: #1A202C;
        }

        /* Active circular page */
        .page-circle.active {
            background: var(--brand-dark);
            color: #FFFFFF;
            border-color: var(--brand-dark);
            box-shadow: 0 4px 10px rgba(59, 20, 16, 0.25);
        }

        .page-ellipsis {
            color: #A0AEC0;
            font-weight: bold;
            padding: 0 4px;
        }

        /* Toast notification */
        .toast-msg {
            position: fixed;
            bottom: 30px;
            right: 35px;
            background: #1A202C;
            color: #FFFFFF;
            padding: 14px 22px;
            border-radius: 12px;
            font-size: 0.9em;
            font-weight: 600;
            display: none;
            align-items: center;
            gap: 10px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            z-index: 999;
            animation: slideUp 0.3s ease;
        }
        @keyframes slideUp {
            from { transform: translateY(20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
    </style>
    <!-- Immediate sidebar state check to prevent layout flash -->
    <script>
        (function() {
            try {
                if (localStorage.getItem('donat_sidebar_collapsed') === 'true' && window.innerWidth > 768) {
                    document.documentElement.classList.add('sidebar-preload-collapsed');
                }
            } catch(e) {}
        })();
    </script>
    <link rel="stylesheet" href="../assets/css/admin-sidebar.css?v=2.2">
</head>
<body>


        
        <!-- LEFT SIDEBAR -->
            <!-- UNIFIED FULL-HEIGHT BAKERY SIDEBAR -->
        <!-- ========================================================================= -->
    <!-- 1. LEFT SIDEBAR: DARK CHOCOLATE BROWN (GEMINI AI COLLAPSIBLE)             -->
    <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

        <!-- MAIN CONTENT -->
        <main class="main-content">
            
                    <!-- TOP PAGE BAR -->
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; gap:20px; flex-wrap:wrap;">
            <div>
                <h1 style="font-family:'Poppins',sans-serif; font-size:1.6em; font-weight:800; color:#231815;">Manajemen &amp; Riwayat Pesanan</h1>
                <p style="font-size:0.88em; color:#8E7C77; margin-top:3px;">Pantau dan kelola seluruh transaksi pesanan donat secara langsung dari database e-commerce.</p>
            </div>
            <div style="display:flex; align-items:center; gap:14px;">
                <div class="search-wrapper" style="min-width:300px;">
                    <span class="search-icon"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg></span>
                    <input type="text" id="live-search-input" class="search-input" placeholder="Cari ID pesanan, pelanggan, menu..." oninput="handleSearch(this.value)">
                </div>
                <button type="button" class="btn-new-order" onclick="openManualOrderModal()" style="border: none; cursor: pointer; font-family: inherit; font-size: 0.85em; padding: 9px 18px; border-radius: 50px; background: #3B1E16; color: white; display: inline-flex; align-items: center; gap: 8px; font-weight: 700; box-shadow: 0 4px 12px rgba(59, 30, 22, 0.25);">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    <span>+ Pesanan Baru</span>
                </button>
            </div>
        </div>

        <div class="order-card-container">
                
                <!-- Card Header -->
                <div class="order-card-header">
                    <h1 class="order-card-title">Manajemen &amp; Riwayat Pesanan</h1>
                    <p class="order-card-subtitle">Pantau dan kelola seluruh transaksi pesanan donat secara langsung dari database e-commerce.</p>
                </div>

                <!-- Tabs & Date Range Filter Bar (Exact Match with Reference Image) -->
                <div class="filter-header-bar">
                    
                    <!-- Interactive Status Tabs (Top Left) -->
                    <div class="status-tabs-wrapper" id="status-tabs">
                        <button type="button" class="tab-btn active" data-status="all" onclick="filterByTab(this, 'all')">
                            Semua Pesanan <span class="tab-badge-pill"><?php echo $countAll; ?></span>
                        </button>
                        <button type="button" class="tab-btn" data-status="processing" onclick="filterByTab(this, 'processing')">
                            Diproses <span class="tab-badge-pill"><?php echo $countProcessing; ?></span>
                        </button>
                        <button type="button" class="tab-btn" data-status="delivered" onclick="filterByTab(this, 'delivered')">
                            Selesai <span class="tab-badge-pill"><?php echo $countCompleted; ?></span>
                        </button>
                        <button type="button" class="tab-btn" data-status="cancelled" onclick="filterByTab(this, 'cancelled')">
                            Dibatalkan <span class="tab-badge-pill"><?php echo $countCancelled; ?></span>
                        </button>

                        <!-- Animated Sliding Orange Bottom Border -->
                        <div class="tab-indicator" id="tab-indicator"></div>
                    </div>

                    <!-- Date Range Filter (Top Right) -->
                    <div class="date-range-filter">
                        <div class="date-pill-input">
                            <span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg></span>
                            <input type="date" id="start-date" onchange="filterByDateRange()">
                        </div>

                        <span class="date-separator">Sampai</span>

                        <div class="date-pill-input">
                            <span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg></span>
                            <input type="date" id="end-date" onchange="filterByDateRange()">
                        </div>

                        <button type="button" class="btn-reset-filter" onclick="resetDateFilter()">Atur Ulang</button>

                        <!-- SINKRONKAN MIDTRANS BUTTON -->
                        <button type="button" class="btn-sync-midtrans" id="btn-sync-midtrans" onclick="manualSyncMidtrans()" title="Sinkronkan status transaksi Midtrans Sandbox secara langsung">
                            <span id="sync-icon" class="sync-icon"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 4v6h-6"></path><path d="M1 20v-6h6"></path><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg></span> Sinkronkan Midtrans
                        </button>

                        <!-- CETAK LAPORAN BUTTON -->
                        <button type="button" class="btn-print-report" onclick="openPrintReport()" title="Cetak Laporan Penjualan (A4 PDF)">
                            <span><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg></span> Cetak Laporan
                        </button>
                    </div>

                </div>

                <!-- Sortable Data Table -->
                <div class="table-responsive">
                    <table class="order-table" id="orders-table">
                        <thead>
                            <tr>
                                <th onclick="sortTable(0)">No. <span class="sort-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 15l5 5 5-5M7 9l5-5 5 5"/></svg></span></th>
                                <th onclick="sortTable(1)">ID Pesanan <span class="sort-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 15l5 5 5-5M7 9l5-5 5 5"/></svg></span></th>
                                <th onclick="sortTable(2)">Pelanggan &amp; Varian Donat <span class="sort-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 15l5 5 5-5M7 9l5-5 5 5"/></svg></span></th>
                                <th onclick="sortTable(3)">Total Transaksi <span class="sort-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 15l5 5 5-5M7 9l5-5 5 5"/></svg></span></th>
                                <th onclick="sortTable(4)">Jumlah (Qty) <span class="sort-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 15l5 5 5-5M7 9l5-5 5 5"/></svg></span></th>
                                <th onclick="sortTable(5)">Status Pesanan <span class="sort-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 15l5 5 5-5M7 9l5-5 5 5"/></svg></span></th>
                                <th style="cursor: default;">Ubah Status</th>
                            </tr>
                        </thead>
                        <tbody id="orders-tbody">
                            <?php if (empty($orders)): ?>
                                <tr id="no-data-row">
                                    <td colspan="7" style="text-align: center; padding: 50px; color: #718096;">
                                        Belum ada transaksi pesanan yang masuk ke database.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php 
                                    $blnIndo = ['Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr', 'May' => 'Mei', 'Jun' => 'Jun', 'Jul' => 'Jul', 'Aug' => 'Agu', 'Sep' => 'Sep', 'Oct' => 'Okt', 'Nov' => 'Nov', 'Dec' => 'Des'];
                                    foreach ($orders as $index => $ord): 
                                        $s = strtolower($ord['status']);
                                        $badgeClass = 'status-processing';
                                        $statusLabel = 'Diproses';

                                        if ($s === 'delivered') {
                                            $badgeClass = 'status-delivered';
                                            $statusLabel = 'Selesai';
                                        } elseif ($s === 'cancelled') {
                                            $badgeClass = 'status-cancelled';
                                            $statusLabel = 'Dibatalkan';
                                        } elseif ($s === 'pending') {
                                            $badgeClass = 'status-processing';
                                            $statusLabel = 'Menunggu';
                                        }
                                        
                                        $orderDate = date('Y-m-d', strtotime($ord['created_at']));
                                        $mEn = date('M', strtotime($ord['created_at']));
                                        $mId = $blnIndo[$mEn] ?? $mEn;
                                        $formattedDate = date('d ', strtotime($ord['created_at'])) . $mId . date(' Y, H:i', strtotime($ord['created_at']));
                                        $payStatus = strtolower($ord['payment_status'] ?? 'unpaid');
                                ?>
                                    <tr class="order-row" 
                                        data-id="<?php echo $ord['id']; ?>"
                                        data-status="<?php echo $s; ?>"
                                        data-date="<?php echo $orderDate; ?>"
                                        data-customer="<?php echo strtolower(htmlspecialchars($ord['full_name'])); ?>"
                                        data-items="<?php echo strtolower(htmlspecialchars($ord['items_summary'] ?? '')); ?>"
                                        data-total="<?php echo (float)$ord['total_amount']; ?>"
                                        data-qty="<?php echo (int)$ord['total_qty']; ?>">
                                        
                                        <!-- S No -->
                                        <td style="font-weight: 600; color: #718096;"><?php echo ($index + 1); ?></td>

                                        <!-- Order ID -->
                                        <td>
                                            <span class="order-id-badge">#ORD-<?php echo sprintf('%03d', $ord['id']); ?></span>
                                            <div style="font-size: 0.76em; color: #A0AEC0; margin-top: 2px;">
                                                <?php echo $formattedDate; ?>
                                            </div>
                                            <?php if (!empty($ord['midtrans_order_id'])): ?>
                                                <div style="font-size: 0.7em; color: #718096; margin-top: 2px;">
                                                    <span style="color: #A0AEC0;">Midtrans:</span> <?php echo htmlspecialchars($ord['midtrans_order_id']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Pelanggan & Item Donat -->
                                        <td>
                                            <div class="customer-title"><?php echo htmlspecialchars($ord['full_name']); ?></div>
                                            <div class="items-detail-text">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: -2px; margin-right: 4px;"><circle cx="12" cy="12" r="9"></circle><circle cx="12" cy="12" r="3"></circle></svg><?php echo htmlspecialchars($ord['items_summary'] ?? 'Menu Donat Oyan'); ?>
                                            </div>
                                            <div style="font-size: 0.75em; color: #A0AEC0; margin-top: 2px;">
                                                <?php 
                                                    $shipText = ($ord['shipping_method'] === 'delivery') ? 'Kirim ke Alamat' : (($ord['shipping_method'] === 'pickup') ? 'Ambil di Toko' : $ord['shipping_method']);
                                                ?>
                                                Metode: <?php echo strtoupper(htmlspecialchars($ord['payment_method'])); ?> (<?php echo htmlspecialchars($shipText); ?>)
                                                <?php if (($ord['shipping_method'] ?? '') === 'delivery'): ?>
                                                    &bull; <a href="pengantaran.php?q=<?php echo urlencode($ord['midtrans_order_id'] ?? ('#ORD-' . sprintf('%03d', $ord['id']))); ?>" style="color: #6D214F; font-weight: 600; text-decoration: none;" title="Kelola pengantaran kurir">Kurir &rarr;</a>
                                                <?php endif; ?>
                                                <?php if (!empty($ord['delivery_notes'])): ?>
                                                    <div style="font-size: 0.95em; color: #92400E; background: #FEF3C7; border: 1px solid #FDE68A; padding: 2px 7px; border-radius: 5px; margin-top: 4px; display: inline-block;">
                                                        <strong>Catatan Kurir:</strong> <?php echo htmlspecialchars($ord['delivery_notes']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <!-- Total Transaksi -->
                                        <td>
                                            <span class="total-price-text">Rp <?php echo number_format($ord['total_amount'], 0, ',', '.'); ?></span>
                                        </td>

                                        <!-- Quantity -->
                                        <td>
                                            <span class="qty-badge"><?php echo (int)$ord['total_qty']; ?> Pcs</span>
                                        </td>

                                        <!-- Status Badge -->
                                        <td>
                                            <div style="display: flex; flex-direction: column; gap: 5px; align-items: flex-start;">
                                                <span class="status-badge <?php echo $badgeClass; ?>" id="badge-<?php echo $ord['id']; ?>">
                                                    <?php echo $statusLabel; ?>
                                                </span>
                                                <span class="payment-badge <?php echo ($payStatus === 'paid' ? 'payment-paid' : ($payStatus === 'failed' ? 'payment-failed' : 'payment-unpaid')); ?>" id="pay-badge-<?php echo $ord['id']; ?>">
                                                    <?php 
                                                        if ($payStatus === 'paid') echo '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="20 6 9 17 4 12"></polyline></svg>Lunas';
                                                        elseif ($payStatus === 'failed') echo '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>Gagal / Batal';
                                                        else echo '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>Menunggu Pembayaran';
                                                    ?>
                                                </span>
                                            </div>
                                        </td>

                                        <!-- Inline Status Update Selector -->
                                        <td>
                                            <select class="inline-status-select" id="select-status-<?php echo $ord['id']; ?>" onchange="updateOrderStatus(<?php echo $ord['id']; ?>, this.value)">
                                                <option value="pending" <?php echo ($s === 'pending') ? 'selected' : ''; ?>>Menunggu</option>
                                                <option value="processing" <?php echo ($s === 'processing') ? 'selected' : ''; ?>>Diproses</option>
                                                <option value="delivered" <?php echo ($s === 'delivered') ? 'selected' : ''; ?>>Selesai</option>
                                                <option value="cancelled" <?php echo ($s === 'cancelled') ? 'selected' : ''; ?>>Dibatalkan</option>
                                            </select>
                                        </td>

                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Circular Pagination (Bottom Center matching Reference Image) -->
                <div class="pagination-container">
                    <button type="button" class="page-arrow" onclick="changePage(-1)" title="Sebelumnya">&lsaquo;</button>
                    <button type="button" class="page-circle active">1</button>
                    <button type="button" class="page-circle">2</button>
                    <button type="button" class="page-circle">3</button>
                    <button type="button" class="page-circle">4</button>
                    <span class="page-ellipsis">...</span>
                    <button type="button" class="page-circle">12</button>
                    <button type="button" class="page-arrow" onclick="changePage(1)" title="Berikutnya">&rsaquo;</button>
                </div>

            </div>

        </main>

    <!-- Toast Notification Popup -->
    <div class="toast-msg" id="toast-msg">
        <span style="color: #10B981;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="20 6 9 17 4 12"></polyline></svg></span>
        <span id="toast-text">Pembaruan berhasil!</span>
    </div>

    <!-- JavaScript Client-Side Filtering, Animations & AJAX Status Sync -->
    <script>
        // Set initial sliding indicator position
        window.addEventListener('DOMContentLoaded', () => {
            const activeTab = document.querySelector('.tab-btn.active');
            if (activeTab) {
                updateTabIndicator(activeTab);
            }
        });

        function updateTabIndicator(tabElement) {
            const indicator = document.getElementById('tab-indicator');
            indicator.style.left = tabElement.offsetLeft + 'px';
            indicator.style.width = tabElement.offsetWidth + 'px';
        }

        let currentFilterStatus = 'all';
        let currentSearchQuery = '';
        let currentStartDate = '';
        let currentEndDate = '';

        // 1. FILTER BY STATUS TAB
        function filterByTab(btn, status) {
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            updateTabIndicator(btn);
            currentFilterStatus = status;
            applyAllFilters();
        }

        // 2. FILTER BY DATE RANGE
        function filterByDateRange() {
            currentStartDate = document.getElementById('start-date').value;
            currentEndDate = document.getElementById('end-date').value;
            applyAllFilters();
        }

        function resetDateFilter() {
            document.getElementById('start-date').value = '';
            document.getElementById('end-date').value = '';
            currentStartDate = '';
            currentEndDate = '';
            applyAllFilters();
        }

        // 3. SEARCH FILTER
        function handleSearch(query) {
            currentSearchQuery = query.toLowerCase().trim();
            applyAllFilters();
        }

        // Combined Filter Engine with Fade Motion
        function applyAllFilters() {
            const rows = document.querySelectorAll('.order-row');
            let visibleCount = 0;

            rows.forEach(row => {
                const rowStatus = row.getAttribute('data-status');
                const rowDate = row.getAttribute('data-date');
                const rowCustomer = row.getAttribute('data-customer');
                const rowItems = row.getAttribute('data-items');
                const rowId = row.getAttribute('data-id');

                let matchStatus = false;
                if (currentFilterStatus === 'all') {
                    matchStatus = true;
                } else if (currentFilterStatus === 'processing') {
                    matchStatus = (rowStatus === 'pending' || rowStatus === 'processing');
                } else if (currentFilterStatus === 'delivered') {
                    matchStatus = (rowStatus === 'delivered');
                } else if (currentFilterStatus === 'cancelled') {
                    matchStatus = (rowStatus === 'cancelled');
                }

                let matchDate = true;
                if (currentStartDate && rowDate < currentStartDate) matchDate = false;
                if (currentEndDate && rowDate > currentEndDate) matchDate = false;

                let matchSearch = true;
                if (currentSearchQuery) {
                    const searchPool = (rowCustomer + ' ' + rowItems + ' ' + rowId).toLowerCase();
                    matchSearch = searchPool.includes(currentSearchQuery);
                }

                if (matchStatus && matchDate && matchSearch) {
                    row.style.display = '';
                    row.style.opacity = '1';
                    row.style.transform = 'translateY(0)';
                    visibleCount++;
                } else {
                    row.style.opacity = '0';
                    row.style.transform = 'translateY(6px)';
                    row.style.display = 'none';
                }
            });
        }

        // 4. DISPLAY UPDATE HELPERS
        function updateRowStatusDisplay(orderId, newStatus, paymentStatus) {
            const badge = document.getElementById('badge-' + orderId);
            const payBadge = document.getElementById('pay-badge-' + orderId);
            const selectElem = document.getElementById('select-status-' + orderId);
            const row = document.querySelector(`.order-row[data-id="${orderId}"]`);
            
            if (row) {
                row.setAttribute('data-status', newStatus);
            }

            if (selectElem && selectElem.value !== newStatus) {
                selectElem.value = newStatus;
            }

            if (badge) {
                badge.className = 'status-badge';
                if (newStatus === 'delivered') {
                    badge.classList.add('status-delivered');
                    badge.textContent = 'Selesai';
                } else if (newStatus === 'cancelled') {
                    badge.classList.add('status-cancelled');
                    badge.textContent = 'Dibatalkan';
                } else if (newStatus === 'processing') {
                    badge.classList.add('status-processing');
                    badge.textContent = 'Diproses';
                } else {
                    badge.classList.add('status-processing');
                    badge.textContent = 'Menunggu';
                }
            }

            if (payBadge && paymentStatus) {
                payBadge.className = 'payment-badge';
                if (paymentStatus === 'paid') {
                    payBadge.classList.add('payment-paid');
                    payBadge.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="20 6 9 17 4 12"></polyline></svg>Lunas';
                } else if (paymentStatus === 'failed') {
                    payBadge.classList.add('payment-failed');
                    payBadge.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>Gagal / Batal';
                } else {
                    payBadge.classList.add('payment-unpaid');
                    payBadge.innerHTML = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>Menunggu Pembayaran';
                }
            }
        }

        function updateTabCounters(counts) {
            if (!counts) return;
            const tabAll = document.querySelector('.tab-btn[data-status="all"] .tab-badge-pill');
            const tabProcessing = document.querySelector('.tab-btn[data-status="processing"] .tab-badge-pill');
            const tabDelivered = document.querySelector('.tab-btn[data-status="delivered"] .tab-badge-pill');
            const tabCancelled = document.querySelector('.tab-btn[data-status="cancelled"] .tab-badge-pill');

            if (tabAll && counts.all !== undefined) tabAll.textContent = counts.all;
            if (tabProcessing && counts.processing !== undefined) tabProcessing.textContent = counts.processing;
            if (tabDelivered && counts.completed !== undefined) tabDelivered.textContent = counts.completed;
            if (tabCancelled && counts.cancelled !== undefined) tabCancelled.textContent = counts.cancelled;

            applyAllFilters();
        }

        // 5. REAL-TIME AJAX ORDER STATUS UPDATE (MANUAL DROPDOWN)
        function updateOrderStatus(orderId, newStatus) {
            const formData = new FormData();
            formData.append('action', 'update_status');
            formData.append('order_id', orderId);
            formData.append('status', newStatus);

            fetch('kelola-pesanan.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    updateRowStatusDisplay(orderId, newStatus, data.payment_status);
                    if (data.counts) {
                        updateTabCounters(data.counts);
                    }
                    showToast(data.message);
                } else {
                    showToast('Gagal: ' + data.message);
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Gagal menghubungi server.');
            });
        }

        // 6. MIDTRANS REAL-TIME SYNC & AUTO-POLLING ENGINE
        let isSyncing = false;
        function pollMidtransStatus(isManual = false) {
            if (isSyncing) return;
            isSyncing = true;

            const btnSync = document.getElementById('btn-sync-midtrans');
            const iconSync = document.getElementById('sync-icon');

            if (isManual && btnSync && iconSync) {
                btnSync.disabled = true;
                iconSync.classList.add('spinning');
            }

            fetch('sync_midtrans.php')
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    if (data.updated_orders && data.updated_orders.length > 0) {
                        data.updated_orders.forEach(ord => {
                            updateRowStatusDisplay(ord.id, ord.status, ord.payment_status);
                            showToast(`Pesanan ${ord.order_id_formatted} telah dibayar dan status otomatis berubah ke Diproses!`);
                        });
                    } else if (isManual) {
                        showToast('Semua status transaksi Midtrans sudah tersinkronisasi.');
                    }

                    if (data.counts) {
                        updateTabCounters(data.counts);
                    }
                }
            })
            .catch(err => {
                if (isManual) {
                    console.error(err);
                    showToast('Gagal menghubungi server sinkronisasi Midtrans.');
                }
            })
            .finally(() => {
                isSyncing = false;
                if (isManual && btnSync && iconSync) {
                    btnSync.disabled = false;
                    iconSync.classList.remove('spinning');
                }
            });
        }

        function manualSyncMidtrans() {
            pollMidtransStatus(true);
        }

        // Auto polling every 5 seconds for seamless real-time localhost updates
        setInterval(() => {
            pollMidtransStatus(false);
        }, 5000);

        function showToast(message) {
            const toast = document.getElementById('toast-msg');
            const toastText = document.getElementById('toast-text');
            toastText.textContent = message;
            toast.style.display = 'flex';
            setTimeout(() => {
                toast.style.display = 'none';
            }, 3000);
        }

        // 5. SORT TABLE LOGIC
        let sortAsc = true;
        function sortTable(colIndex) {
            const tbody = document.getElementById('orders-tbody');
            const rows = Array.from(tbody.querySelectorAll('.order-row'));
            
            rows.sort((a, b) => {
                let valA, valB;
                if (colIndex === 0) {
                    valA = parseInt(a.cells[0].innerText) || 0;
                    valB = parseInt(b.cells[0].innerText) || 0;
                } else if (colIndex === 1) {
                    valA = parseInt(a.getAttribute('data-id')) || 0;
                    valB = parseInt(b.getAttribute('data-id')) || 0;
                } else if (colIndex === 3) {
                    valA = parseFloat(a.getAttribute('data-total')) || 0;
                    valB = parseFloat(b.getAttribute('data-total')) || 0;
                } else if (colIndex === 4) {
                    valA = parseInt(a.getAttribute('data-qty')) || 0;
                    valB = parseInt(b.getAttribute('data-qty')) || 0;
                } else {
                    valA = a.cells[colIndex].innerText.toLowerCase();
                    valB = b.cells[colIndex].innerText.toLowerCase();
                }

                if (valA < valB) return sortAsc ? -1 : 1;
                if (valA > valB) return sortAsc ? 1 : -1;
                return 0;
            });

            sortAsc = !sortAsc;
            rows.forEach(r => tbody.appendChild(r));
        }

        function changePage(direction) {
            showToast('Halaman ' + (direction > 0 ? 'berikutnya' : 'sebelumnya'));
        }

        // 6. OPEN PRINT REPORT WITH ACTIVE FILTERS
        function openPrintReport() {
            const startDate = document.getElementById('start-date').value;
            const endDate = document.getElementById('end-date').value;
            const activeTab = document.querySelector('.tab-btn.active');
            const status = activeTab ? activeTab.getAttribute('data-status') : 'all';

            let url = 'cetak-laporan.php?status=' + encodeURIComponent(status);
            if (startDate) url += '&start_date=' + encodeURIComponent(startDate);
            if (endDate) url += '&end_date=' + encodeURIComponent(endDate);

            window.open(url, '_blank');
        }
    </script>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>

    <!-- Modal Popup Input Pesanan Manual Super Admin -->
    <?php require_once __DIR__ . '/modal-pesanan-baru.php'; ?>
</body>
</html>
