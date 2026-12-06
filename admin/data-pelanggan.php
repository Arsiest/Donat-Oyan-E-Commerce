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

// --- AJAX ENDPOINTS ---
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'];

    // 1. Fetch Detailed Order History for a Customer (for Popup Modal)
    if ($action === 'get_customer_orders') {
        $customer_id = (int)($_POST['customer_id'] ?? 0);
        if ($customer_id > 0) {
            try {
                // Get customer info
                $custStmt = $pdo->prepare("SELECT id, full_name, email, phone, address, created_at FROM users WHERE id = ?");
                $custStmt->execute([$customer_id]);
                $customer = $custStmt->fetch(PDO::FETCH_ASSOC);

                if (!$customer) {
                    echo json_encode(['status' => 'error', 'message' => 'Pelanggan tidak ditemukan']);
                    exit;
                }

                // Get all orders from this customer
                $orderStmt = $pdo->prepare("
                    SELECT o.id, o.total_amount, o.shipping_address, o.shipping_method, o.payment_method, 
                           o.status, o.payment_status, o.midtrans_order_id, o.created_at,
                           COALESCE(SUM(oi.quantity), 1) as total_qty,
                           GROUP_CONCAT(CONCAT(p.name, ' (x', oi.quantity, ')') SEPARATOR ', ') as items_summary
                    FROM orders o
                    LEFT JOIN order_items oi ON o.id = oi.order_id
                    LEFT JOIN products p ON oi.product_id = p.id
                    WHERE o.user_id = ?
                    GROUP BY o.id
                    ORDER BY o.id DESC
                ");
                $orderStmt->execute([$customer_id]);
                $orders = $orderStmt->fetchAll(PDO::FETCH_ASSOC);

                // Summary calculations
                $totalSpent = 0;
                $totalOrders = count($orders);
                foreach ($orders as $ord) {
                    $totalSpent += (float)$ord['total_amount'];
                }

                echo json_encode([
                    'status' => 'success',
                    'customer' => $customer,
                    'total_orders' => $totalOrders,
                    'total_spent' => $totalSpent,
                    'orders' => $orders
                ]);
            } catch (PDOException $e) {
                echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'ID Pelanggan tidak valid']);
        }
        exit;
    }

    // 2. Add New Customer (Create)
    if ($action === 'add_customer') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $password = trim($_POST['password'] ?? '');

        if ($fullName === '' || $email === '') {
            echo json_encode(['status' => 'error', 'message' => 'Nama lengkap dan email wajib diisi!']);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Format email tidak valid!']);
            exit;
        }

        try {
            // Check email uniqueness
            $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $checkStmt->execute([$email]);
            if ($checkStmt->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'Email sudah terdaftar di sistem!']);
                exit;
            }

            if ($password === '') {
                $password = 'password123';
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $insStmt = $pdo->prepare("INSERT INTO users (full_name, email, password, phone, address, role, created_at) VALUES (?, ?, ?, ?, ?, 'customer', NOW())");
            $insStmt->execute([$fullName, $email, $hash, $phone, $address]);
            $newId = (int)$pdo->lastInsertId();

            echo json_encode([
                'status' => 'success',
                'message' => 'Pelanggan baru berhasil ditambahkan.',
                'customer_id' => $newId
            ]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // 3. Update Customer Profile (Update)
    if ($action === 'update_customer') {
        $customerId = (int)($_POST['customer_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $password = trim($_POST['password'] ?? '');

        if ($customerId <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ID Pelanggan tidak valid!']);
            exit;
        }

        if ($fullName === '' || $email === '') {
            echo json_encode(['status' => 'error', 'message' => 'Nama lengkap dan email wajib diisi!']);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Format email tidak valid!']);
            exit;
        }

        try {
            // Verify customer exists and has customer role
            $checkUser = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer'");
            $checkUser->execute([$customerId]);
            if (!$checkUser->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'Pelanggan tidak ditemukan atau tidak dapat diubah!']);
                exit;
            }

            // Check email uniqueness among other users
            $checkEmail = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $checkEmail->execute([$email, $customerId]);
            if ($checkEmail->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'Email sudah digunakan oleh akun lain!']);
                exit;
            }

            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $updStmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, password = ? WHERE id = ? AND role = 'customer'");
                $updStmt->execute([$fullName, $email, $phone, $address, $hash, $customerId]);
            } else {
                $updStmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, address = ? WHERE id = ? AND role = 'customer'");
                $updStmt->execute([$fullName, $email, $phone, $address, $customerId]);
            }

            // Initials
            $nameParts = explode(' ', trim($fullName));
            $initials = count($nameParts) >= 2 ? strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1)) : strtoupper(substr($fullName, 0, 2));

            echo json_encode([
                'status' => 'success',
                'message' => 'Data profil pelanggan berhasil diperbarui.',
                'customer' => [
                    'id' => $customerId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'phone' => $phone,
                    'address' => $address,
                    'initials' => $initials
                ]
            ]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // 4. Delete Customer (Delete)
    if ($action === 'delete_customer') {
        $customer_id = (int)($_POST['customer_id'] ?? 0);
        if ($customer_id > 0) {
            try {
                $delStmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'customer'");
                $delStmt->execute([$customer_id]);
                if ($delStmt->rowCount() > 0) {
                    echo json_encode(['status' => 'success', 'message' => 'Data pelanggan dan riwayatnya berhasil dihapus.']);
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Data pelanggan tidak ditemukan atau berstatus Admin.']);
                }
            } catch (PDOException $e) {
                echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'ID Pelanggan tidak valid!']);
        }
        exit;
    }
}

// --- FETCH ALL CUSTOMERS WITH AGGREGATED METRICS ---
$sql = "
    SELECT 
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.address,
        u.created_at,
        COUNT(DISTINCT o.id) as total_orders,
        COALESCE(SUM(o.total_amount), 0) as total_spent,
        MAX(o.created_at) as last_order_date,
        (
            SELECT p.name 
            FROM order_items oi 
            JOIN orders ord ON oi.order_id = ord.id 
            JOIN products p ON oi.product_id = p.id 
            WHERE ord.user_id = u.id 
            GROUP BY oi.product_id 
            ORDER BY SUM(oi.quantity) DESC, ord.created_at DESC 
            LIMIT 1
        ) as favorite_donut,
        (
            SELECT ord.shipping_method 
            FROM orders ord 
            WHERE ord.user_id = u.id 
            ORDER BY ord.created_at DESC 
            LIMIT 1
        ) as preferred_shipping,
        (
            SELECT ord.payment_method 
            FROM orders ord 
            WHERE ord.user_id = u.id 
            ORDER BY ord.created_at DESC 
            LIMIT 1
        ) as preferred_payment
    FROM users u
    LEFT JOIN orders o ON u.id = o.user_id
    WHERE u.role = 'customer'
    GROUP BY u.id
    ORDER BY u.id ASC
";
$customers = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Calculate Segment Counts for Tabs
$countAll = count($customers);
$countActive = 0;   // pernah order (1 atau 2 order)
$countVip = 0;      // order > 2 kali (Repeat Buyers)
$countNew = 0;      // 0 order

foreach ($customers as &$c) {
    $ordersCount = (int)$c['total_orders'];
    if ($ordersCount > 2) {
        $c['segment'] = 'vip';
        $c['segment_label'] = 'Pelanggan VIP';
        $c['badge_class'] = 'badge-vip';
        $countVip++;
        $countActive++; // VIP is also active
    } elseif ($ordersCount >= 1) {
        $c['segment'] = 'active';
        $c['segment_label'] = 'Aktif Belanja';
        $c['badge_class'] = 'badge-active';
        $countActive++;
    } else {
        $c['segment'] = 'new';
        $c['segment_label'] = 'Baru Terdaftar';
        $c['badge_class'] = 'badge-new';
        $countNew++;
    }

    // Avatar initials
    $nameParts = explode(' ', trim($c['full_name']));
    $initials = '';
    if (count($nameParts) >= 2) {
        $initials = strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1));
    } else {
        $initials = strtoupper(substr($c['full_name'], 0, 2));
    }
    $c['initials'] = $initials;
}
unset($c);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Pelanggan - Donat Oyan Admin</title>
    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-canvas: #FAF7F2;
            --card-bg: #FFFFFF;
            --brand-dark: #3B1410;       /* Deep dark brown for active main menu */
            --brand-orange: #F25C22;     /* Warm vibrant orange for accents */
            --brand-orange-hover: #D94812;
            --text-main: #1A202C;
            --text-muted: #718096;
            --border-subtle: #E2E8F0;
            --table-header-tint: #EBF3FA;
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

        /* --- MAIN CONTENT CONTAINER --- */
        .dashboard-layout {
            display: flex;
            flex: 1;
        }

        /* --- LEFT SIDEBAR --- */
        .sidebar {
            width: 260px;
            background: #3B1E16;
            min-height: 100vh;
            padding: 26px 16px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            position: relative;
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
            transition: all 0.2s ease;
        }

        .sidebar-link:hover {
            background: rgba(255, 255, 255, 0.08);
            color: #FFFFFF;
        }

        /* Active Sidebar Item: Warm Lighter Brown Pill */
        .sidebar-link.active-main {
            background: #542F24;
            color: #FFFFFF;
            font-weight: 700;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.18);
        }

        .sidebar-link-inner {
            display: flex;
            align-items: center;
            gap: 14px;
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

        /* MAIN CARD CONTAINER (Dakota Card Style) */
        .card-container {
            background: var(--card-bg);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            padding: 32px 36px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.03);
            transition: all 0.3s ease;
        }

        /* Header Row: Title & Subtitle */
        .card-header {
            margin-bottom: 25px;
        }

        .card-title {
            font-size: 1.45em;
            font-weight: 800;
            color: #1A202C;
            letter-spacing: -0.5px;
        }

        .card-subtitle {
            font-size: 0.86em;
            color: var(--text-muted);
            margin-top: 4px;
        }

        /* --- ROW 1: SEGMENT TABS & SHOWING COUNTER (DAKOTA STYLE) --- */
        .segment-tabs-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 22px;
            border-bottom: 1px solid #EDF2F7;
            padding-bottom: 14px;
        }

        .segment-tabs-wrapper {
            display: flex;
            gap: 26px;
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
            color: var(--text-main);
        }

        .tab-btn.active {
            color: var(--text-main);
            font-weight: 700;
        }

        .tab-badge-pill {
            background: #F1F4F8;
            color: #4A5568;
            font-size: 0.76em;
            padding: 2px 8px;
            border-radius: 50px;
            font-weight: 700;
            transition: all 0.25s;
        }

        .tab-btn.active .tab-badge-pill {
            background: rgba(242, 92, 34, 0.12);
            color: var(--brand-orange);
        }

        /* Animated Sliding Orange Indicator */
        .tab-indicator {
            position: absolute;
            bottom: 0;
            height: 3px;
            background: var(--brand-orange);
            border-radius: 3px 3px 0 0;
            transition: left 0.3s cubic-bezier(0.4, 0, 0.2, 1), width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .showing-counter-text {
            font-size: 0.82em;
            color: #718096;
            font-weight: 500;
        }

        .showing-counter-text strong {
            color: #1A202C;
            font-weight: 700;
        }

        /* --- ROW 2: ACTION TOOLBAR (DAKOTA STYLE) --- */
        .action-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 24px;
        }

        .search-box-dakota {
            position: relative;
            flex: 1;
            max-width: 460px;
            display: flex;
            align-items: center;
        }

        .search-box-dakota .search-icon-inside {
            position: absolute;
            left: 16px;
            color: #A0AEC0;
            font-size: 15px;
        }

        .search-box-dakota input {
            width: 100%;
            background: #F8FAFC;
            border: 1.5px solid #E2E8F0;
            border-radius: 12px;
            padding: 11px 42px 11px 44px;
            font-size: 0.88em;
            color: #1A202C;
            outline: none;
            transition: all 0.25s ease;
            font-family: inherit;
        }

        .search-box-dakota input:focus {
            background: #FFFFFF;
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 3px rgba(242, 92, 34, 0.15);
        }

        .btn-clear-search {
            position: absolute;
            right: 14px;
            background: #E2E8F0;
            color: #718096;
            border: none;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-clear-search:hover {
            background: #CBD5E0;
            color: #1A202C;
        }

        .toolbar-actions-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        /* View Switcher Toggle (List / Grid) */
        .view-switcher-group {
            display: flex;
            background: #F1F4F8;
            padding: 4px;
            border-radius: 10px;
            gap: 4px;
        }

        .btn-view-toggle {
            background: transparent;
            border: none;
            padding: 7px 12px;
            border-radius: 8px;
            cursor: pointer;
            color: #718096;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .btn-view-toggle:hover {
            color: #1A202C;
        }

        .btn-view-toggle.active {
            background: #FFFFFF;
            color: var(--brand-orange);
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
        }

        /* Filter Button & Floating Dropdown */
        .filter-dropdown-wrapper {
            position: relative;
        }

        .btn-filter-trigger {
            background: #FFFFFF;
            border: 1.5px solid #E2E8F0;
            color: #4A5568;
            padding: 9px 18px;
            border-radius: 10px;
            font-size: 0.85em;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s ease;
            font-family: inherit;
        }

        .btn-filter-trigger:hover, .btn-filter-trigger.active {
            background: #F8FAFC;
            border-color: #CBD5E0;
            color: #1A202C;
        }

        .floating-dropdown-menu {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: 250px;
            background: #FFFFFF;
            border: 1px solid var(--border-subtle);
            border-radius: 14px;
            box-shadow: 0 12px 32px rgba(0,0,0,0.1);
            padding: 16px;
            z-index: 100;
            display: none;
            animation: fadeInDropdown 0.2s ease-out;
        }

        @keyframes fadeInDropdown {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .dropdown-section-title {
            font-size: 0.72em;
            text-transform: uppercase;
            font-weight: 800;
            color: #A0AEC0;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }

        .dropdown-select-item {
            width: 100%;
            padding: 8px 10px;
            border: 1px solid #E2E8F0;
            border-radius: 8px;
            font-size: 0.82em;
            color: #2D3748;
            font-family: inherit;
            margin-bottom: 12px;
            outline: none;
            background: #FAFCFE;
        }

        .dropdown-select-item:focus {
            border-color: var(--brand-orange);
        }

        .dropdown-actions-row {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 6px;
        }

        .btn-apply-filter {
            background: var(--brand-orange);
            color: #FFFFFF;
            border: none;
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 0.78em;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-apply-filter:hover { background: var(--brand-orange-hover); }

        .btn-reset-dropdown {
            background: #F1F4F8;
            color: #4A5568;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.78em;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-reset-dropdown:hover { background: #E2E8F0; }

        /* Export Button */
        .btn-export {
            background: #FFFFFF;
            border: 1.5px solid #E2E8F0;
            color: #4A5568;
            padding: 9px 18px;
            border-radius: 10px;
            font-size: 0.85em;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s ease;
            font-family: inherit;
        }
        .btn-export:hover {
            background: #F8FAFC;
            border-color: var(--brand-orange);
            color: var(--brand-orange);
            box-shadow: 0 2px 8px rgba(242, 92, 34, 0.15);
        }

        /* --- TABLE VIEW: DAKOTA FLOATING ELEVATED ROW HOVER EFFECT --- */
        .table-responsive {
            width: 100%;
            overflow-x: auto;
            padding: 6px 0 16px 0;
        }

        .customer-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0 10px; /* Space between rows for floating card effect */
            font-size: 0.88em;
        }

        .customer-table th {
            background: transparent;
            color: #718096;
            font-weight: 700;
            font-size: 0.75em;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 10px 20px;
            text-align: left;
            border: none;
            user-select: none;
            white-space: nowrap;
        }

        /* The Signature Floating Elevated Row (Dakota Style) */
        .customer-row {
            background: #FFFFFF;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            cursor: pointer;
        }

        .customer-row td {
            padding: 18px 20px;
            border-top: 1px solid #F1F5F9;
            border-bottom: 1px solid #F1F5F9;
            vertical-align: middle;
            color: #2D3748;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .customer-row td:first-child {
            border-left: 1px solid #F1F5F9;
            border-top-left-radius: 14px;
            border-bottom-left-radius: 14px;
        }

        .customer-row td:last-child {
            border-right: 1px solid #F1F5F9;
            border-top-right-radius: 14px;
            border-bottom-right-radius: 14px;
        }

        /* On Hover or Focus: Row scales and floats above the table with lush shadow */
        .customer-row:hover, .customer-row.elevated-active {
            transform: translateY(-3px) scale(1.012);
            background: #FFFFFF !important;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08), 0 4px 12px rgba(0, 0, 0, 0.03);
            z-index: 10;
        }

        .customer-row:hover td, .customer-row.elevated-active td {
            border-color: #E2E8F0;
            background: #FFFFFF;
        }

        .cust-id-badge {
            font-weight: 700;
            color: #1A202C;
            letter-spacing: 0.5px;
        }

        /* Avatar Pill Component */
        .customer-avatar-box {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .avatar-circle {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: linear-gradient(135deg, #FFEDD5 0%, #FED7AA 100%);
            color: #C2410C;
            font-weight: 800;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 6px rgba(242, 92, 34, 0.15);
            flex-shrink: 0;
        }

        .cust-name {
            font-weight: 700;
            color: #1A202C;
            font-size: 0.95em;
        }

        .cust-email {
            font-size: 0.8em;
            color: #718096;
            margin-top: 2px;
        }

        .contact-country-phone {
            font-weight: 600;
            color: #2D3748;
            font-size: 0.86em;
        }

        .contact-address-detail {
            font-size: 0.8em;
            color: #718096;
            margin-top: 3px;
            max-width: 240px;
            line-height: 1.35;
        }

        .order-fav-donut {
            font-weight: 700;
            color: #1A202C;
            font-size: 0.88em;
        }

        .order-spent-summary {
            font-size: 0.78em;
            color: #718096;
            margin-top: 3px;
        }

        .date-joined-text {
            font-weight: 600;
            color: #2D3748;
            font-size: 0.86em;
        }

        .date-last-order {
            font-size: 0.78em;
            color: #A0AEC0;
            margin-top: 3px;
        }

        /* Status Pill Badges */
        .status-pill {
            font-size: 0.78em;
            font-weight: 700;
            padding: 5px 14px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
        }

        .badge-vip {
            background: #EBF5FF;
            color: #1E40AF;
            border: 1px solid #DBEAFE;
        }

        .badge-active {
            background: #DEF7EC;
            color: #03543F;
            border: 1px solid #BCF0DA;
        }

        .badge-new {
            background: #FEF3C7;
            color: #92400E;
            border: 1px solid #FDE68A;
        }

        .btn-view-detail {
            background: #F1F4F8;
            color: #4A5568;
            border: none;
            padding: 7px 14px;
            border-radius: 8px;
            font-size: 0.8em;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            font-family: inherit;
        }
        .btn-view-detail:hover {
            background: var(--brand-orange);
            color: #FFFFFF;
            box-shadow: 0 3px 10px rgba(242, 92, 34, 0.25);
        }

        /* DYNAMIC SEARCH HIGHLIGHT TAG */
        .highlight-orange {
            background: rgba(242, 92, 34, 0.18);
            color: #F25C22;
            font-weight: 700;
            border-radius: 4px;
            padding: 1px 4px;
        }

        /* --- GRID / CARD VIEW (DAKOTA GRID STYLE) --- */
        .grid-view-container {
            display: none;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
            margin-top: 10px;
        }

        .customer-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            padding: 22px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }

        .customer-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 36px rgba(0,0,0,0.08);
            border-color: #CBD5E0;
        }

        .card-top-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 16px;
        }

        .card-profile-section {
            display: flex;
            gap: 14px;
            align-items: center;
        }

        .card-stats-box {
            background: #F8FAFC;
            border-radius: 12px;
            padding: 14px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin: 16px 0;
        }

        .card-stat-label {
            font-size: 0.72em;
            color: #718096;
            font-weight: 600;
            text-transform: uppercase;
        }

        .card-stat-val {
            font-size: 0.95em;
            font-weight: 800;
            color: #1A202C;
            margin-top: 2px;
        }

        /* --- MODAL POPUP: DETAIL RIWAYAT PELANGGAN --- */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.55);
            backdrop-filter: blur(4px);
            z-index: 999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            animation: fadeInModal 0.25s ease-out;
        }

        @keyframes fadeInModal {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-card {
            background: #FFFFFF;
            border-radius: 20px;
            max-width: 820px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.2);
            position: relative;
            padding: 32px 36px;
            animation: slideUpModal 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes slideUpModal {
            from { transform: translateY(20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .modal-close-btn {
            position: absolute;
            top: 24px;
            right: 28px;
            background: #F1F4F8;
            border: none;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            color: #718096;
            cursor: pointer;
            transition: all 0.2s;
        }
        .modal-close-btn:hover {
            background: #E2E8F0;
            color: #1A202C;
        }

        .modal-profile-header {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 24px;
            padding-bottom: 20px;
            border-bottom: 1px solid #EDF2F7;
        }

        .modal-avatar {
            width: 64px;
            height: 64px;
            border-radius: 50%;
            background: linear-gradient(135deg, #FFEDD5 0%, #FED7AA 100%);
            color: #C2410C;
            font-weight: 800;
            font-size: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 14px rgba(242, 92, 34, 0.2);
        }

        .modal-kpi-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 28px;
        }

        .modal-kpi-card {
            background: #F8FAFC;
            border-radius: 12px;
            padding: 16px;
            border: 1px solid #EDF2F7;
        }

        .modal-order-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84em;
        }

        .modal-order-table th {
            background: #F1F5F9;
            padding: 12px 14px;
            color: #4A5568;
            text-align: left;
            font-weight: 700;
        }

        .modal-order-table td {
            padding: 14px;
            border-bottom: 1px solid #F1F5F9;
            vertical-align: middle;
        }

        /* Toast notification */
        .toast-msg {
            position: fixed;
            bottom: 30px;
            right: 35px;
            background: #1A202C;
            color: #FFFFFF;
            padding: 12px 24px;
            border-radius: 50px;
            font-size: 0.88em;
            font-weight: 600;
            display: none;
            align-items: center;
            gap: 10px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
            z-index: 1000;
            animation: fadeInPage 0.25s ease-out;
        }

        /* Add Customer Button in Toolbar */
        .btn-add-customer {
            background: var(--brand-orange);
            color: #FFFFFF;
            border: none;
            padding: 9px 18px;
            border-radius: 10px;
            font-size: 0.85em;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            transition: all 0.2s ease;
            box-shadow: 0 4px 14px rgba(242, 92, 34, 0.28);
            font-family: inherit;
        }
        .btn-add-customer:hover {
            background: var(--brand-orange-hover);
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(242, 92, 34, 0.38);
        }

        /* Modal Profile Header Actions */
        .modal-header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-left: auto;
        }

        .btn-modal-action {
            padding: 7px 14px;
            border-radius: 8px;
            font-size: 0.82em;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease;
            font-family: inherit;
        }

        .btn-modal-edit {
            background: #FFF7ED;
            color: var(--brand-orange);
            border: 1.5px solid #FFEDD5;
        }
        .btn-modal-edit:hover, .btn-modal-edit.active {
            background: var(--brand-orange);
            color: #FFFFFF;
            border-color: var(--brand-orange);
        }

        .btn-modal-delete {
            background: #FEF2F2;
            color: #DC2626;
            border: 1.5px solid #FEE2E2;
        }
        .btn-modal-delete:hover {
            background: #DC2626;
            color: #FFFFFF;
            border-color: #DC2626;
        }

        /* Modal Forms & Inputs */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .form-group label {
            font-size: 0.82em;
            font-weight: 700;
            color: #4A5568;
        }
        .modal-form-input {
            width: 100%;
            padding: 10px 14px;
            background: #F8FAFC;
            border: 1.5px solid #E2E8F0;
            border-radius: 10px;
            font-size: 0.88em;
            color: #1A202C;
            font-family: inherit;
            outline: none;
            transition: all 0.2s ease;
            box-sizing: border-box;
        }
        .modal-form-input:focus {
            background: #FFFFFF;
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 3px rgba(242, 92, 34, 0.15);
        }
        .btn-save-modal {
            background: var(--brand-orange);
            color: #FFFFFF;
            border: none;
            padding: 10px 22px;
            border-radius: 10px;
            font-size: 0.88em;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            font-family: inherit;
        }
        .btn-save-modal:hover {
            background: var(--brand-orange-hover);
        }
        .btn-cancel-modal {
            background: #F1F5F9;
            color: #475569;
            border: none;
            padding: 10px 18px;
            border-radius: 10px;
            font-size: 0.88em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            font-family: inherit;
        }
        .btn-cancel-modal:hover {
            background: #E2E8F0;
            color: #1E293B;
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

    

    
        
            <!-- UNIFIED FULL-HEIGHT BAKERY SIDEBAR -->
        <!-- ========================================================================= -->
    <!-- 1. LEFT SIDEBAR: DARK CHOCOLATE BROWN (GEMINI AI COLLAPSIBLE)             -->
    <!-- ========================================================================= -->
        <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

        <!-- MAIN CONTENT -->
        <main class="main-content">
            
                    <!-- TOP PAGE BAR -->
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; gap:20px; flex-wrap:wrap;">
            <div>
                <h1 style="font-family:'Poppins',sans-serif; font-size:1.6em; font-weight:800; color:#231815;">Manajemen &amp; Direktori Pelanggan</h1>
                <p style="font-size:0.88em; color:#8E7C77; margin-top:3px;">Kelola dan pantau seluruh direktori pelanggan donat, riwayat belanja, dan loyalitas secara real-time.</p>
            </div>
        </div>

        <div class="card-container">
                
                <!-- Card Header -->
                <div class="card-header">
                    <h1 class="card-title">Manajemen &amp; Direktori Data Pelanggan</h1>
                    <p class="card-subtitle">Kelola dan pantau seluruh direktori pelanggan donat, riwayat belanja, dan preferensi pesanan secara real-time.</p>
                </div>

                <!-- BARIS PERTAMA: TAB SEGMEN PELANGGAN (KIRI) & INFO JUMLAH DATA (KANAN) -->
                <div class="segment-tabs-row">
                    <div class="segment-tabs-wrapper" id="segment-tabs">
                        <button type="button" class="tab-btn active" data-segment="all" onclick="filterBySegment(this, 'all')">
                            Semua Pelanggan <span class="tab-badge-pill" id="badge-count-all"><?php echo $countAll; ?></span>
                        </button>
                        <button type="button" class="tab-btn" data-segment="active" onclick="filterBySegment(this, 'active')">
                            Pelanggan Aktif <span class="tab-badge-pill" id="badge-count-active"><?php echo $countActive; ?></span>
                        </button>
                        <button type="button" class="tab-btn" data-segment="vip" onclick="filterBySegment(this, 'vip')">
                            Pelanggan Setia / VIP <span class="tab-badge-pill" id="badge-count-vip"><?php echo $countVip; ?></span>
                        </button>
                        <button type="button" class="tab-btn" data-segment="new" onclick="filterBySegment(this, 'new')">
                            Baru Terdaftar <span class="tab-badge-pill" id="badge-count-new"><?php echo $countNew; ?></span>
                        </button>

                        <!-- Animated Sliding Orange Bottom Border -->
                        <div class="tab-indicator" id="tab-indicator"></div>
                    </div>

                    <div class="showing-counter-text">
                        Menampilkan <strong id="showing-range">1 - <?php echo $countAll; ?></strong> dari <strong id="showing-total"><?php echo $countAll; ?></strong> pelanggan
                    </div>
                </div>

                <!-- BARIS KEDUA: ACTION BAR (SEARCH DENGAN HIGHLIGHT, VIEW TOGGLE, FILTER & EXPORT) -->
                <div class="action-toolbar">
                    <!-- Live Search Input (Kiri) -->
                    <div class="search-box-dakota">
                        <span class="search-icon-inside"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg></span>
                        <input type="text" id="dakota-search" placeholder="Cari nama, kota (mis: Jakarta), email, no hp..." oninput="handleSearch(this.value)">
                        <button type="button" id="clear-search-btn" class="btn-clear-search" onclick="clearSearch()" title="Hapus pencarian"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
                    </div>

                    <!-- Actions (Kanan): View Switcher, Filter Dropdown, Export -->
                    <div class="toolbar-actions-right">
                        
                        <!-- View Switcher Toggle -->
                        <div class="view-switcher-group">
                            <button type="button" class="btn-view-toggle active" id="btn-view-table" onclick="setViewMode('table')" title="Tampilan Tabel (List)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg></button>
                            <button type="button" class="btn-view-toggle" id="btn-view-grid" onclick="setViewMode('grid')" title="Tampilan Kartu (Grid)"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg></button>
                        </div>

                        <!-- Filter Button with Floating Dropdown -->
                        <div class="filter-dropdown-wrapper">
                            <button type="button" class="btn-filter-trigger" id="btn-filter-trigger" onclick="toggleFilterDropdown()">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px; margin-right:3px;"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon></svg> Filter <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align:-1px; margin-left:2px;"><polyline points="6 9 12 15 18 9"></polyline></svg>
                            </button>

                            <div class="floating-dropdown-menu" id="floating-dropdown">
                                <div class="dropdown-section-title">Tipe Pengiriman</div>
                                <select class="dropdown-select-item" id="filter-shipping">
                                    <option value="all">Semua Tipe</option>
                                    <option value="delivery">Kirim ke Alamat</option>
                                    <option value="pickup">Ambil di Toko</option>
                                </select>

                                <div class="dropdown-section-title">Metode Pembayaran</div>
                                <select class="dropdown-select-item" id="filter-payment">
                                    <option value="all">Semua Metode</option>
                                    <option value="cash">Tunai (Cash)</option>
                                    <option value="non-cash">Non-Tunai (QRIS / VA / Midtrans)</option>
                                </select>

                                <div class="dropdown-section-title">Urutkan Data</div>
                                <select class="dropdown-select-item" id="filter-sorting">
                                    <option value="default">Bawaan (ID Pelanggan)</option>
                                    <option value="highest-spent">Total Belanja Tertinggi</option>
                                    <option value="most-orders">Pesanan Terbanyak</option>
                                    <option value="newest-join">Terbaru Bergabung</option>
                                </select>

                                <div class="dropdown-actions-row">
                                    <button type="button" class="btn-reset-dropdown" onclick="resetDropdownFilters()">Atur Ulang</button>
                                    <button type="button" class="btn-apply-filter" onclick="applyDropdownFilters()">Terapkan</button>
                                </div>
                            </div>
                        </div>

                        <!-- Export Button -->
                        <button type="button" class="btn-export" onclick="exportCustomersCSV()" title="Download CSV/Excel data pelanggan">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:4px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg> Ekspor Data
                        </button>

                        <!-- Add Customer Button -->
                        <button type="button" class="btn-add-customer" onclick="openAddCustomerModal()" title="Daftarkan pelanggan baru">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align:-2px; margin-right:4px;"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg> Tambah Pelanggan
                        </button>

                    </div>
                </div>

                <!-- VIEW 1: DATA TABLE DENGAN FLOATING ROW HOVER (DAKOTA STYLE) -->
                <div class="table-responsive" id="table-view-container">
                    <table class="customer-table" id="customer-table">
                        <thead>
                            <tr>
                                <th>ID PELANGGAN</th>
                                <th>PELANGGAN</th>
                                <th>ALAMAT &amp; KONTAK</th>
                                <th>FAVORIT &amp; TOTAL BELANJA</th>
                                <th>BERGABUNG / PESANAN TERAKHIR</th>
                                <th>STATUS SEGMEN</th>
                                <th style="text-align: right;">AKSI</th>
                            </tr>
                        </thead>
                        <tbody id="customer-tbody">
                            <?php if (empty($customers)): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 50px; color: #718096;">
                                        Belum ada data pelanggan yang terdaftar.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($customers as $c): ?>
                                    <?php 
                                        $joinDate = date('d/m/Y', strtotime($c['created_at']));
                                        $lastDate = !empty($c['last_order_date']) ? date('d/m/Y', strtotime($c['last_order_date'])) : '-';
                                        $favDonut = $c['favorite_donut'] ?? 'Belum ada pesanan';
                                        $phone = $c['phone'] ?? '-';
                                        $address = $c['address'] ?? 'Alamat belum diatur';
                                    ?>
                                    <tr class="customer-row" 
                                        data-id="<?php echo $c['id']; ?>"
                                        data-segment="<?php echo $c['segment']; ?>"
                                        data-name="<?php echo strtolower(htmlspecialchars($c['full_name'])); ?>"
                                        data-email="<?php echo strtolower(htmlspecialchars($c['email'])); ?>"
                                        data-address="<?php echo strtolower(htmlspecialchars($address)); ?>"
                                        data-phone="<?php echo strtolower(htmlspecialchars($phone)); ?>"
                                        data-spent="<?php echo (float)$c['total_spent']; ?>"
                                        data-orders="<?php echo (int)$c['total_orders']; ?>"
                                        data-shipping="<?php echo strtolower($c['preferred_shipping'] ?? 'none'); ?>"
                                        data-payment="<?php echo strtolower($c['preferred_payment'] ?? 'none'); ?>"
                                        onclick="showCustomerDetail(<?php echo $c['id']; ?>)">
                                        
                                        <!-- Customer ID -->
                                        <td>
                                            <span class="cust-id-badge">#CUST-<?php echo sprintf('%03d', $c['id']); ?></span>
                                        </td>

                                        <!-- Customer (Avatar + Name + Email) -->
                                        <td>
                                            <div class="customer-avatar-box">
                                                <div class="avatar-circle">
                                                    <?php echo $c['initials']; ?>
                                                </div>
                                                <div>
                                                    <div class="cust-name cell-searchable"><?php echo htmlspecialchars($c['full_name']); ?></div>
                                                    <div class="cust-email cell-searchable"><?php echo htmlspecialchars($c['email']); ?></div>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- Address & Phone -->
                                        <td>
                                            <div class="contact-country-phone cell-searchable">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:3px;"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg> <?php echo htmlspecialchars($phone); ?>
                                            </div>
                                            <div class="contact-address-detail cell-searchable">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:3px;"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg> <?php echo htmlspecialchars($address); ?>
                                            </div>
                                        </td>

                                        <!-- Favorite Donut & Total Spent -->
                                        <td>
                                            <div class="order-fav-donut cell-searchable">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: -2px; margin-right: 4px;"><circle cx="12" cy="12" r="9"></circle><circle cx="12" cy="12" r="3"></circle></svg> <?php echo htmlspecialchars($favDonut); ?>
                                            </div>
                                            <div class="order-spent-summary">
                                                <strong><?php echo (int)$c['total_orders']; ?> Pesanan</strong> &bull; Total Rp <?php echo number_format($c['total_spent'], 0, ',', '.'); ?>
                                            </div>
                                        </td>

                                        <!-- Join / Last Date -->
                                        <td>
                                            <div class="date-joined-text"><?php echo $joinDate; ?></div>
                                            <div class="date-last-order">Terakhir: <?php echo $lastDate; ?></div>
                                        </td>

                                        <!-- Status Badge -->
                                        <td>
                                            <span class="status-pill <?php echo $c['badge_class']; ?>">
                                                <?php echo $c['segment_label']; ?>
                                            </span>
                                        </td>

                                        <!-- Action Buttons -->
                                        <td style="text-align: right;" onclick="event.stopPropagation();">
                                            <button type="button" class="btn-view-detail" onclick="showCustomerDetail(<?php echo $c['id']; ?>)">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px; margin-right:3px;"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg> Detail
                                            </button>
                                        </td>

                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- VIEW 2: GRID / CARD VIEW (DAKOTA STYLE) -->
                <div class="grid-view-container" id="grid-view-container">
                    <?php foreach ($customers as $c): ?>
                        <?php 
                            $joinDate = date('d/m/Y', strtotime($c['created_at']));
                            $favDonut = $c['favorite_donut'] ?? 'Belum ada pesanan';
                            $phone = $c['phone'] ?? '-';
                            $address = $c['address'] ?? 'Alamat belum diatur';
                        ?>
                        <div class="customer-card grid-card-item"
                             data-id="<?php echo $c['id']; ?>"
                             data-segment="<?php echo $c['segment']; ?>"
                             data-name="<?php echo strtolower(htmlspecialchars($c['full_name'])); ?>"
                             data-email="<?php echo strtolower(htmlspecialchars($c['email'])); ?>"
                             data-address="<?php echo strtolower(htmlspecialchars($address)); ?>"
                             data-phone="<?php echo strtolower(htmlspecialchars($phone)); ?>"
                             data-spent="<?php echo (float)$c['total_spent']; ?>"
                             data-orders="<?php echo (int)$c['total_orders']; ?>"
                             data-shipping="<?php echo strtolower($c['preferred_shipping'] ?? 'none'); ?>"
                             data-payment="<?php echo strtolower($c['preferred_payment'] ?? 'none'); ?>">
                            
                            <div>
                                <div class="card-top-row">
                                    <span class="cust-id-badge" style="font-size: 0.82em; color: #718096;">#CUST-<?php echo sprintf('%03d', $c['id']); ?></span>
                                    <span class="status-pill <?php echo $c['badge_class']; ?>"><?php echo $c['segment_label']; ?></span>
                                </div>

                                <div class="card-profile-section">
                                    <div class="avatar-circle" style="width: 48px; height: 48px; font-size: 16px;">
                                        <?php echo $c['initials']; ?>
                                    </div>
                                    <div>
                                        <div class="cust-name card-searchable" style="font-size: 1.05em;"><?php echo htmlspecialchars($c['full_name']); ?></div>
                                        <div class="cust-email card-searchable"><?php echo htmlspecialchars($c['email']); ?></div>
                                    </div>
                                </div>

                                <div class="card-stats-box">
                                    <div>
                                        <div class="card-stat-label">Total Pesanan</div>
                                        <div class="card-stat-val"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:3px;"><line x1="16.5" y1="9.4" x2="7.5" y2="4.21"></line><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg> <?php echo (int)$c['total_orders']; ?> Pesanan</div>
                                    </div>
                                    <div>
                                        <div class="card-stat-label">Total Belanja</div>
                                        <div class="card-stat-val" style="color: var(--brand-orange);"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:3px;"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg> Rp <?php echo number_format($c['total_spent'], 0, ',', '.'); ?></div>
                                    </div>
                                </div>

                                <div style="font-size: 0.8em; color: #718096; line-height: 1.5; margin-bottom: 15px;">
                                    <div><strong>Alamat:</strong> <span class="card-searchable"><?php echo htmlspecialchars($address); ?></span></div>
                                    <div style="margin-top: 3px;"><strong>No. Telepon:</strong> <span class="card-searchable"><?php echo htmlspecialchars($phone); ?></span></div>
                                    <div style="margin-top: 3px;"><strong>Favorit:</strong> <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: -2px; margin-right: 4px;"><circle cx="12" cy="12" r="9"></circle><circle cx="12" cy="12" r="3"></circle></svg> <span class="card-searchable"><?php echo htmlspecialchars($favDonut); ?></span></div>
                                </div>
                            </div>

                            <button type="button" class="btn-view-detail" style="width: 100%; text-align: center; padding: 10px;" onclick="showCustomerDetail(<?php echo $c['id']; ?>)">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px; margin-right:3px;"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg> Lihat Riwayat Lengkap
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>

            </div>

        </main>

    <!-- MODAL DETAIL RIWAYAT & EDIT PELANGGAN (READ, UPDATE, DELETE) -->
    <div class="modal-overlay" id="customer-modal" onclick="closeModalOnOverlay(event)">
        <div class="modal-card" id="modal-card">
            <button type="button" class="modal-close-btn" onclick="closeModal()" title="Tutup"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
            
            <div id="modal-loading" style="text-align: center; padding: 60px 20px;">
                <div style="animation: spin 1s linear infinite; display: inline-block;"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M23 4v6h-6"></path><path d="M1 20v-6h6"></path><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg></div>
                <div style="margin-top: 15px; color: #718096; font-weight: 600;">Memuat riwayat transaksi...</div>
            </div>

            <div id="modal-content-body" style="display: none;">
                <!-- Modal Profile Header -->
                <div class="modal-profile-header">
                    <div class="modal-avatar" id="modal-avatar-initials">AR</div>
                    <div style="flex: 1; min-width: 200px;">
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <h2 style="font-size: 1.35em; font-weight: 800; color: #1A202C;" id="modal-cust-name">-</h2>
                            <span class="status-pill" id="modal-cust-segment">-</span>
                        </div>
                        <div style="color: #718096; font-size: 0.85em; margin-top: 3px;" id="modal-cust-email">-</div>
                        <div style="color: #4A5568; font-size: 0.82em; margin-top: 4px;" id="modal-cust-address">-</div>
                    </div>

                    <!-- Action Buttons: Edit Data & Hapus Pelanggan (CRUD) -->
                    <div class="modal-header-actions">
                        <button type="button" class="btn-modal-action btn-modal-edit" id="btn-toggle-edit" onclick="toggleEditCustomerMode()">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px; margin-right:3px;"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg> Ubah Profil
                        </button>
                        <button type="button" class="btn-modal-action btn-modal-delete" onclick="confirmDeleteCurrentCustomer()">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px; margin-right:3px;"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg> Hapus
                        </button>
                    </div>
                </div>

                <!-- VIEW MODE: KPI & RIWAYAT PESANAN -->
                <div id="modal-view-mode">
                    <!-- KPI Metric Grid -->
                    <div class="modal-kpi-grid">
                        <div class="modal-kpi-card">
                            <div style="font-size: 0.75em; color: #718096; font-weight: 600; text-transform: uppercase;">Total Transaksi</div>
                            <div style="font-size: 1.4em; font-weight: 800; color: #1A202C; margin-top: 4px;" id="modal-kpi-orders">0 Pesanan</div>
                        </div>
                        <div class="modal-kpi-card">
                            <div style="font-size: 0.75em; color: #718096; font-weight: 600; text-transform: uppercase;">Total Akumulasi Belanja</div>
                            <div style="font-size: 1.4em; font-weight: 800; color: var(--brand-orange); margin-top: 4px;" id="modal-kpi-spent">Rp 0</div>
                        </div>
                        <div class="modal-kpi-card">
                            <div style="font-size: 0.75em; color: #718096; font-weight: 600; text-transform: uppercase;">Bergabung Sejak</div>
                            <div style="font-size: 1.1em; font-weight: 700; color: #2D3748; margin-top: 8px;" id="modal-kpi-join">-</div>
                        </div>
                    </div>

                    <!-- Orders History Table -->
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                        <h3 style="font-size: 1.1em; font-weight: 700; color: #1A202C;">Riwayat Pesanan Lengkap</h3>
                        <span style="font-size: 0.82em; color: #718096;">Harga dalam format Rupiah (Rp)</span>
                    </div>
                    <div style="max-height: 280px; overflow-y: auto; border: 1px solid #EDF2F7; border-radius: 12px;">
                        <table class="modal-order-table">
                            <thead>
                                <tr>
                                    <th>ID PESANAN</th>
                                    <th>TANGGAL</th>
                                    <th>MENU DONAT</th>
                                    <th>METODE PEMBAYARAN</th>
                                    <th>STATUS PESANAN</th>
                                    <th>TOTAL</th>
                                </tr>
                            </thead>
                            <tbody id="modal-orders-tbody">
                                <!-- Populated via AJAX -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- EDIT MODE: FORM EDIT DATA PELANGGAN -->
                <div id="modal-edit-mode" style="display: none; animation: fadeInPage 0.25s ease-out;">
                    <div style="margin-bottom: 20px; padding-bottom: 14px; border-bottom: 1px solid #EDF2F7;">
                        <h3 style="font-size: 1.15em; font-weight: 800; color: #1A202C;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px; margin-right:3px;"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg> Ubah Data Pelanggan</h3>
                        <p style="font-size: 0.84em; color: #718096; margin-top: 2px;">Perbarui data identitas, kontak, alamat, atau atur kata sandi baru untuk pelanggan ini.</p>
                    </div>

                    <form id="edit-customer-form" onsubmit="submitEditCustomer(event)">
                        <input type="hidden" id="edit-cust-id" value="">
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nama Lengkap <span style="color: #E53E3E;">*</span></label>
                                <input type="text" id="edit-cust-name" required class="modal-form-input" placeholder="Nama lengkap pelanggan">
                            </div>
                            <div class="form-group">
                                <label>Alamat Email <span style="color: #E53E3E;">*</span></label>
                                <input type="email" id="edit-cust-email" required class="modal-form-input" placeholder="email@domain.com">
                            </div>
                            <div class="form-group">
                                <label>Nomor Telepon / WhatsApp</label>
                                <input type="text" id="edit-cust-phone" class="modal-form-input" placeholder="08xxxxxxxxxx">
                            </div>
                            <div class="form-group">
                                <label>Kata Sandi Baru <span style="font-size: 0.78em; color: #718096; font-weight: normal;">(Kosongkan jika tidak diubah)</span></label>
                                <input type="password" id="edit-cust-password" class="modal-form-input" placeholder="Kosongkan jika tidak ingin mengubah kata sandi">
                            </div>
                            <div class="form-group" style="grid-column: span 2;">
                                <label>Alamat Lengkap</label>
                                <textarea id="edit-cust-address" rows="3" class="modal-form-input" placeholder="Alamat pengiriman / domisili pelanggan..."></textarea>
                            </div>
                        </div>

                        <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                            <button type="button" class="btn-cancel-modal" onclick="cancelEditMode()">Batal</button>
                            <button type="submit" class="btn-save-modal" id="btn-save-edit-cust"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:4px;"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg> Simpan Perubahan</button>
                        </div>
                    </form>
                </div>

            </div>
        </div>
    </div>

    <!-- MODAL TAMBAH DATA PELANGGAN BARU (CREATE) -->
    <div class="modal-overlay" id="add-customer-modal" onclick="closeAddModalOnOverlay(event)">
        <div class="modal-card" style="max-width: 620px;">
            <button type="button" class="modal-close-btn" onclick="closeAddCustomerModal()" title="Tutup"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
            <div style="margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #EDF2F7;">
                <h2 style="font-size: 1.35em; font-weight: 800; color: #1A202C; display: flex; align-items: center; gap: 10px;">
                    <span><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:4px;"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg></span> Tambah Data Pelanggan Baru
                </h2>
                <p style="color: #718096; font-size: 0.86em; margin-top: 4px;">Daftarkan akun pelanggan baru ke sistem direktori Donat Oyan.</p>
            </div>

            <form id="add-customer-form" onsubmit="submitAddCustomer(event)">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nama Lengkap <span style="color: #E53E3E;">*</span></label>
                        <input type="text" id="add-cust-name" required class="modal-form-input" placeholder="cth: Budi Santoso">
                    </div>
                    <div class="form-group">
                        <label>Alamat Email <span style="color: #E53E3E;">*</span></label>
                        <input type="email" id="add-cust-email" required class="modal-form-input" placeholder="budi@example.com">
                    </div>
                    <div class="form-group">
                        <label>Nomor Telepon / WhatsApp</label>
                        <input type="text" id="add-cust-phone" class="modal-form-input" placeholder="081234567890">
                    </div>
                    <div class="form-group">
                        <label>Kata Sandi Akun <span style="color: #E53E3E;">*</span></label>
                        <input type="password" id="add-cust-password" required value="password123" class="modal-form-input" placeholder="Minimal 6 karakter">
                    </div>
                    <div class="form-group" style="grid-column: span 2;">
                        <label>Alamat Lengkap</label>
                        <textarea id="add-cust-address" rows="3" class="modal-form-input" placeholder="Jalan, Nomor rumah, RT/RW, Kota..."></textarea>
                    </div>
                </div>

                <div style="display:flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                    <button type="button" class="btn-cancel-modal" onclick="closeAddCustomerModal()">Batal</button>
                    <button type="submit" class="btn-save-modal" id="btn-submit-add-cust">+ Simpan Pelanggan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Toast Notification Popup -->
    <div class="toast-msg" id="toast-msg">
        <span style="color: #10B981;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="20 6 9 17 4 12"></polyline></svg></span>
        <span id="toast-text">Pemberitahuan berhasil!</span>
    </div>

    <!-- JAVASCRIPT: FILTERING, DYNAMIC TEXT-HIGHLIGHTING, VIEW SWITCHING, CSV EXPORT & MODAL -->
    <script>
        // Store original text cache for clean text restoration
        const textCache = new Map();

        document.addEventListener('DOMContentLoaded', () => {
            // Cache all searchable text nodes on page load
            document.querySelectorAll('.cell-searchable, .card-searchable').forEach((elem, index) => {
                elem.setAttribute('data-cache-id', index);
                textCache.set(index, elem.innerText);
            });

            // Set initial sliding tab indicator
            const activeTab = document.querySelector('.tab-btn.active');
            if (activeTab) {
                updateTabIndicator(activeTab);
            }
        });

        function updateTabIndicator(tabElement) {
            const indicator = document.getElementById('tab-indicator');
            if (indicator && tabElement) {
                indicator.style.left = tabElement.offsetLeft + 'px';
                indicator.style.width = tabElement.offsetWidth + 'px';
            }
        }

        let currentSegment = 'all';
        let currentSearchQuery = '';
        let currentShippingFilter = 'all';
        let currentPaymentFilter = 'all';
        let currentSorting = 'default';

        // 1. SEGMENT TAB FILTER
        function filterBySegment(btn, segment) {
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            updateTabIndicator(btn);
            currentSegment = segment;
            applyAllFilters();
        }

        // 2. LIVE SEARCH & DYNAMIC TEXT HIGHLIGHTING (DAKOTA FEATURE)
        function handleSearch(query) {
            currentSearchQuery = query.trim();
            const clearBtn = document.getElementById('clear-search-btn');
            if (clearBtn) {
                clearBtn.style.display = currentSearchQuery.length > 0 ? 'flex' : 'none';
            }
            applyAllFilters();
            highlightMatchingText(currentSearchQuery);
        }

        function clearSearch() {
            const searchInput = document.getElementById('dakota-search');
            if (searchInput) searchInput.value = '';
            handleSearch('');
        }

        function syncGlobalSearch(query) {
            const searchInput = document.getElementById('dakota-search');
            if (searchInput) {
                searchInput.value = query;
                handleSearch(query);
            }
        }

        // Regex-based text highlighting with bold warm orange style
        function highlightMatchingText(keyword) {
            const elements = document.querySelectorAll('.cell-searchable, .card-searchable');
            
            elements.forEach(elem => {
                const cacheId = parseInt(elem.getAttribute('data-cache-id'));
                const originalText = textCache.get(cacheId) || elem.innerText;

                if (!keyword) {
                    elem.innerHTML = escapeHtml(originalText);
                    return;
                }

                const escapedKeyword = keyword.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                const regex = new RegExp(`(${escapedKeyword})`, 'gi');

                if (regex.test(originalText)) {
                    elem.innerHTML = escapeHtml(originalText).replace(regex, '<mark class="highlight-orange">$1</mark>');
                } else {
                    elem.innerHTML = escapeHtml(originalText);
                }
            });
        }

        function escapeHtml(str) {
            return str
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        // 3. VIEW TOGGLE (LIST / GRID)
        function setViewMode(mode) {
            const btnTable = document.getElementById('btn-view-table');
            const btnGrid = document.getElementById('btn-view-grid');
            const tableContainer = document.getElementById('table-view-container');
            const gridContainer = document.getElementById('grid-view-container');

            if (mode === 'grid') {
                btnGrid.classList.add('active');
                btnTable.classList.remove('active');
                tableContainer.style.display = 'none';
                gridContainer.style.display = 'grid';
            } else {
                btnTable.classList.add('active');
                btnGrid.classList.remove('active');
                tableContainer.style.display = 'block';
                gridContainer.style.display = 'none';
            }
        }

        // 4. FLOATING FILTER DROPDOWN
        function toggleFilterDropdown() {
            const menu = document.getElementById('floating-dropdown');
            const btn = document.getElementById('btn-filter-trigger');
            if (menu.style.display === 'block') {
                menu.style.display = 'none';
                btn.classList.remove('active');
            } else {
                menu.style.display = 'block';
                btn.classList.add('active');
            }
        }

        // Close dropdown when clicked outside
        document.addEventListener('click', (e) => {
            const dropdown = document.getElementById('floating-dropdown');
            const trigger = document.getElementById('btn-filter-trigger');
            if (dropdown && trigger && !dropdown.contains(e.target) && !trigger.contains(e.target)) {
                dropdown.style.display = 'none';
                trigger.classList.remove('active');
            }
        });

        function applyDropdownFilters() {
            currentShippingFilter = document.getElementById('filter-shipping').value;
            currentPaymentFilter = document.getElementById('filter-payment').value;
            currentSorting = document.getElementById('filter-sorting').value;
            
            toggleFilterDropdown();
            applyAllFilters();
            showToast('Filter diterapkan.');
        }

        function resetDropdownFilters() {
            document.getElementById('filter-shipping').value = 'all';
            document.getElementById('filter-payment').value = 'all';
            document.getElementById('filter-sorting').value = 'default';
            currentShippingFilter = 'all';
            currentPaymentFilter = 'all';
            currentSorting = 'default';

            toggleFilterDropdown();
            applyAllFilters();
            showToast('Filter dikembalikan ke default.');
        }

        // 5. COMBINED FILTER & SORTING ENGINE
        function applyAllFilters() {
            const rows = Array.from(document.querySelectorAll('.customer-row'));
            const cards = Array.from(document.querySelectorAll('.grid-card-item'));

            let visibleCount = 0;
            const searchLower = currentSearchQuery.toLowerCase();

            function checkMatch(elem) {
                const seg = elem.getAttribute('data-segment');
                const name = elem.getAttribute('data-name') || '';
                const email = elem.getAttribute('data-email') || '';
                const address = elem.getAttribute('data-address') || '';
                const phone = elem.getAttribute('data-phone') || '';
                const shipping = elem.getAttribute('data-shipping') || '';
                const payment = elem.getAttribute('data-payment') || '';

                // Segment Check
                let matchSegment = false;
                if (currentSegment === 'all') matchSegment = true;
                else if (currentSegment === 'active') matchSegment = (seg === 'active' || seg === 'vip');
                else if (currentSegment === 'vip') matchSegment = (seg === 'vip');
                else if (currentSegment === 'new') matchSegment = (seg === 'new');

                // Search Check
                let matchSearch = true;
                if (searchLower) {
                    const pool = `${name} ${email} ${address} ${phone}`.toLowerCase();
                    matchSearch = pool.includes(searchLower);
                }

                // Shipping Filter Check
                let matchShipping = true;
                if (currentShippingFilter !== 'all') {
                    matchShipping = (shipping === currentShippingFilter);
                }

                // Payment Filter Check
                let matchPayment = true;
                if (currentPaymentFilter === 'cash') {
                    matchPayment = (payment === 'cash');
                } else if (currentPaymentFilter === 'non-cash') {
                    matchPayment = (payment !== 'cash' && payment !== 'none');
                }

                return matchSegment && matchSearch && matchShipping && matchPayment;
            }

            // Filter Table Rows
            rows.forEach(row => {
                if (checkMatch(row)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            // Filter Grid Cards
            cards.forEach(card => {
                if (checkMatch(card)) {
                    card.style.display = 'flex';
                } else {
                    card.style.display = 'none';
                }
            });

            // Apply Sorting if selected
            if (currentSorting !== 'default') {
                const tbody = document.getElementById('customer-tbody');
                const gridContainer = document.getElementById('grid-view-container');

                function sortFunction(a, b) {
                    if (currentSorting === 'highest-spent') {
                        return parseFloat(b.getAttribute('data-spent')) - parseFloat(a.getAttribute('data-spent'));
                    } else if (currentSorting === 'most-orders') {
                        return parseInt(b.getAttribute('data-orders')) - parseInt(a.getAttribute('data-orders'));
                    } else if (currentSorting === 'newest-join') {
                        return parseInt(b.getAttribute('data-id')) - parseInt(a.getAttribute('data-id'));
                    }
                    return 0;
                }

                rows.sort(sortFunction).forEach(r => tbody.appendChild(r));
                cards.sort(sortFunction).forEach(c => gridContainer.appendChild(c));
            }

            // Update Counter
            const showingRange = document.getElementById('showing-range');
            const totalCustomers = <?php echo $countAll; ?>;
            if (showingRange) {
                showingRange.innerText = visibleCount > 0 ? `1 - ${visibleCount}` : '0';
            }
        }

        // 6. CSV EXPORT ENGINE
        function exportCustomersCSV() {
            const rows = document.querySelectorAll('.customer-row');
            const csvRows = [];

            // CSV Header (Format Rupiah)
            csvRows.push(['ID Pelanggan', 'Nama Lengkap', 'Email', 'No Telepon', 'Alamat', 'Total Pesanan', 'Total Belanja (Rp)', 'Status'].join(','));

            rows.forEach(row => {
                if (row.style.display !== 'none') {
                    const id = row.querySelector('.cust-id-badge').innerText;
                    const name = `"${row.querySelector('.cust-name').innerText.replace(/"/g, '""')}"`;
                    const email = `"${row.querySelector('.cust-email').innerText.replace(/"/g, '""')}"`;
                    const phone = `"${row.querySelector('.contact-country-phone').innerText.trim().replace(/"/g, '""')}"`;
                    const address = `"${row.querySelector('.contact-address-detail').innerText.trim().replace(/"/g, '""')}"`;
                    const orders = row.getAttribute('data-orders');
                    const spent = row.getAttribute('data-spent');
                    const status = `"${row.querySelector('.status-pill').innerText.trim()}"`;

                    csvRows.push([id, name, email, phone, address, orders, spent, status].join(','));
                }
            });

            const csvString = '\uFEFF' + csvRows.join('\n'); // Add UTF-8 BOM for Excel
            const blob = new Blob([csvString], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `data_pelanggan_donat_oyan_${new Date().toISOString().slice(0, 10)}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);

            showToast('Data pelanggan berhasil diunduh (CSV).');
        }

        // Global State for Active Customer
        let currentCustomerData = null;

        // 7. CUSTOMER ORDER HISTORY DETAIL MODAL (READ)
        function showCustomerDetail(customerId) {
            const modal = document.getElementById('customer-modal');
            const loading = document.getElementById('modal-loading');
            const content = document.getElementById('modal-content-body');

            // Reset modal mode to view mode
            cancelEditMode();

            modal.style.display = 'flex';
            loading.style.display = 'block';
            content.style.display = 'none';

            const formData = new FormData();
            formData.append('action', 'get_customer_orders');
            formData.append('customer_id', customerId);

            fetch('data-pelanggan.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    const c = data.customer;
                    currentCustomerData = c;
                    currentCustomerData.total_orders = data.total_orders;
                    currentCustomerData.total_spent = data.total_spent;

                    document.getElementById('modal-cust-name').innerText = c.full_name;
                    document.getElementById('modal-cust-email').innerText = c.email + ' • ' + (c.phone || '-');
                    document.getElementById('modal-cust-address').innerText = (c.address || 'Alamat belum diatur');
                    
                    // Populate Edit Form
                    document.getElementById('edit-cust-id').value = c.id;
                    document.getElementById('edit-cust-name').value = c.full_name;
                    document.getElementById('edit-cust-email').value = c.email;
                    document.getElementById('edit-cust-phone').value = c.phone || '';
                    document.getElementById('edit-cust-address').value = c.address || '';
                    document.getElementById('edit-cust-password').value = '';

                    // Initials
                    const parts = c.full_name.trim().split(' ');
                    const inits = parts.length >= 2 ? (parts[0][0] + parts[1][0]).toUpperCase() : c.full_name.substring(0, 2).toUpperCase();
                    document.getElementById('modal-avatar-initials').innerText = inits;

                    // Badge
                    const badgeElem = document.getElementById('modal-cust-segment');
                    if (data.total_orders > 2) {
                        badgeElem.className = 'status-pill badge-vip';
                        badgeElem.innerText = 'Pelanggan VIP';
                    } else if (data.total_orders >= 1) {
                        badgeElem.className = 'status-pill badge-active';
                        badgeElem.innerText = 'Aktif Belanja';
                    } else {
                        badgeElem.className = 'status-pill badge-new';
                        badgeElem.innerText = 'Baru Terdaftar';
                    }

                    // KPIs in Rupiah
                    document.getElementById('modal-kpi-orders').innerText = `${data.total_orders} Pesanan`;
                    document.getElementById('modal-kpi-spent').innerText = 'Rp ' + Number(data.total_spent).toLocaleString('id-ID');
                    document.getElementById('modal-kpi-join').innerText = new Date(c.created_at).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });

                    // Orders Table in Rupiah
                    const tbody = document.getElementById('modal-orders-tbody');
                    tbody.innerHTML = '';

                    if (!data.orders || data.orders.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding:30px; color:#718096;">Belum pernah melakukan pemesanan.</td></tr>';
                    } else {
                        data.orders.forEach(ord => {
                            const tr = document.createElement('tr');
                            const orderDate = new Date(ord.created_at).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
                            
                            let statusBadge = '<span style="background:#FEF3C7; color:#92400E; padding:3px 8px; border-radius:4px; font-weight:700;">Diproses</span>';
                            if (ord.status === 'delivered') {
                                statusBadge = '<span style="background:#DEF7EC; color:#03543F; padding:3px 8px; border-radius:4px; font-weight:700;">Selesai</span>';
                            } else if (ord.status === 'cancelled') {
                                statusBadge = '<span style="background:#FDE8E8; color:#9B1C1C; padding:3px 8px; border-radius:4px; font-weight:700;">Batal</span>';
                            }

                            tr.innerHTML = `
                                <td style="font-weight:700;">#ORD-${String(ord.id).padStart(3, '0')}</td>
                                <td>${orderDate}</td>
                                <td><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: -2px; margin-right: 4px;"><circle cx="12" cy="12" r="9"></circle><circle cx="12" cy="12" r="3"></circle></svg> ${ord.items_summary || 'Menu Donat'}</td>
                                <td><span style="text-transform:uppercase; font-size:0.85em; font-weight:600; color:#4A5568;">${ord.payment_method} (${ord.shipping_method})</span></td>
                                <td>${statusBadge}</td>
                                <td style="font-weight:800; color:#1A202C;">Rp ${Number(ord.total_amount).toLocaleString('id-ID')}</td>
                            `;
                            tbody.appendChild(tr);
                        });
                    }

                    loading.style.display = 'none';
                    content.style.display = 'block';
                } else {
                    showToast('Gagal memuat detail pelanggan: ' + data.message, 'error');
                    closeModal();
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Terjadi gangguan jaringan saat memuat data.', 'error');
                closeModal();
            });
        }

        // 8. TOGGLE & CANCEL EDIT MODE IN DETAIL MODAL (UPDATE)
        function toggleEditCustomerMode() {
            const editMode = document.getElementById('modal-edit-mode');
            const viewMode = document.getElementById('modal-view-mode');
            const btn = document.getElementById('btn-toggle-edit');

            if (editMode.style.display === 'none') {
                editMode.style.display = 'block';
                viewMode.style.display = 'none';
                btn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg> Riwayat Pesanan';
                btn.classList.add('active');
            } else {
                cancelEditMode();
            }
        }

        function cancelEditMode() {
            const editMode = document.getElementById('modal-edit-mode');
            const viewMode = document.getElementById('modal-view-mode');
            const btn = document.getElementById('btn-toggle-edit');

            if (editMode) editMode.style.display = 'none';
            if (viewMode) viewMode.style.display = 'block';
            if (btn) {
                btn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px; margin-right:3px;"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg> Ubah Profil';
                btn.classList.remove('active');
            }
        }

        // 9. SUBMIT UPDATE CUSTOMER (UPDATE)
        function submitEditCustomer(e) {
            e.preventDefault();
            const customerId = document.getElementById('edit-cust-id').value;
            const fullName = document.getElementById('edit-cust-name').value.trim();
            const email = document.getElementById('edit-cust-email').value.trim();
            const phone = document.getElementById('edit-cust-phone').value.trim();
            const address = document.getElementById('edit-cust-address').value.trim();
            const password = document.getElementById('edit-cust-password').value.trim();
            const saveBtn = document.getElementById('btn-save-edit-cust');

            saveBtn.disabled = true;
            saveBtn.innerText = 'Menyimpan...';

            const formData = new FormData();
            formData.append('action', 'update_customer');
            formData.append('customer_id', customerId);
            formData.append('full_name', fullName);
            formData.append('email', email);
            formData.append('phone', phone);
            formData.append('address', address);
            if (password !== '') {
                formData.append('password', password);
            }

            fetch('data-pelanggan.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                saveBtn.disabled = false;
                saveBtn.innerText = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:4px;"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg> Simpan Perubahan';

                if (data.status === 'success') {
                    const cust = data.customer;
                    // Update state
                    if (currentCustomerData) {
                        currentCustomerData.full_name = cust.full_name;
                        currentCustomerData.email = cust.email;
                        currentCustomerData.phone = cust.phone;
                        currentCustomerData.address = cust.address;
                    }

                    // Update detail modal headers
                    document.getElementById('modal-cust-name').innerText = cust.full_name;
                    document.getElementById('modal-cust-email').innerText = cust.email + ' • ' + (cust.phone || '-');
                    document.getElementById('modal-cust-address').innerText = (cust.address || 'Alamat belum diatur');
                    document.getElementById('modal-avatar-initials').innerText = cust.initials;

                    // Update corresponding table row
                    const row = document.querySelector(`.customer-row[data-id="${customerId}"]`);
                    if (row) {
                        row.setAttribute('data-name', cust.full_name.toLowerCase());
                        row.setAttribute('data-email', cust.email.toLowerCase());
                        row.setAttribute('data-phone', (cust.phone || '-').toLowerCase());
                        row.setAttribute('data-address', (cust.address || 'alamat belum diatur').toLowerCase());

                        const nameCell = row.querySelector('.cust-name');
                        if (nameCell) nameCell.innerText = cust.full_name;

                        const emailCell = row.querySelector('.cust-email');
                        if (emailCell) emailCell.innerText = cust.email;

                        const phoneCell = row.querySelector('.contact-country-phone');
                        if (phoneCell) phoneCell.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:3px;"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg> ' + (cust.phone || '-');

                        const addrCell = row.querySelector('.contact-address-detail');
                        if (addrCell) addrCell.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:3px;"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg> ' + (cust.address || 'Alamat belum diatur');

                        const avatarElem = row.querySelector('.avatar-circle');
                        if (avatarElem) avatarElem.innerText = cust.initials;
                    }

                    // Update corresponding grid card
                    const card = document.querySelector(`.customer-card[data-id="${customerId}"]`);
                    if (card) {
                        card.setAttribute('data-name', cust.full_name.toLowerCase());
                        card.setAttribute('data-email', cust.email.toLowerCase());
                        card.setAttribute('data-phone', (cust.phone || '-').toLowerCase());
                        card.setAttribute('data-address', (cust.address || 'alamat belum diatur').toLowerCase());

                        const cardName = card.querySelector('.cust-name');
                        if (cardName) cardName.innerText = cust.full_name;

                        const cardEmail = card.querySelector('.cust-email');
                        if (cardEmail) cardEmail.innerText = cust.email;

                        const avatarElem = card.querySelector('.avatar-circle');
                        if (avatarElem) avatarElem.innerText = cust.initials;
                    }

                    cancelEditMode();
                    showToast('Data pelanggan berhasil diperbarui!', 'success');
                } else {
                    showToast('Gagal memperbarui data: ' + data.message, 'error');
                }
            })
            .catch(err => {
                console.error(err);
                saveBtn.disabled = false;
                saveBtn.innerText = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:4px;"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg> Simpan Perubahan';
                showToast('Terjadi gangguan jaringan saat menyimpan perubahan.', 'error');
            });
        }

        // 10. DELETE CUSTOMER FROM DETAIL MODAL (DELETE)
        function confirmDeleteCurrentCustomer() {
            if (!currentCustomerData) return;
            const customerId = currentCustomerData.id;
            const customerName = currentCustomerData.full_name;

            if (!confirm(`Apakah Anda yakin ingin menghapus pelanggan "${customerName}"?\n\nPerhatian: Akun ini beserta seluruh riwayat transaksinya akan dihapus secara permanen dari database.`)) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'delete_customer');
            formData.append('customer_id', customerId);

            fetch('data-pelanggan.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    closeModal();
                    
                    // Remove elements from DOM
                    const row = document.querySelector(`.customer-row[data-id="${customerId}"]`);
                    if (row) row.remove();

                    const card = document.querySelector(`.customer-card[data-id="${customerId}"]`);
                    if (card) card.remove();

                    showToast('Data pelanggan berhasil dihapus.', 'success');
                    
                    // Refresh segment counters & showing range
                    setTimeout(() => {
                        window.location.reload();
                    }, 500);
                } else {
                    showToast('Gagal menghapus pelanggan: ' + data.message, 'error');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Terjadi gangguan jaringan saat menghapus data.', 'error');
            });
        }

        // 11. ADD CUSTOMER MODAL HANDLERS (CREATE)
        function openAddCustomerModal() {
            const modal = document.getElementById('add-customer-modal');
            if (modal) {
                document.getElementById('add-customer-form').reset();
                document.getElementById('add-cust-password').value = 'password123';
                modal.style.display = 'flex';
            }
        }

        function closeAddCustomerModal() {
            const modal = document.getElementById('add-customer-modal');
            if (modal) modal.style.display = 'none';
        }

        function closeAddModalOnOverlay(e) {
            if (e.target.id === 'add-customer-modal') {
                closeAddCustomerModal();
            }
        }

        function submitAddCustomer(e) {
            e.preventDefault();
            const fullName = document.getElementById('add-cust-name').value.trim();
            const email = document.getElementById('add-cust-email').value.trim();
            const phone = document.getElementById('add-cust-phone').value.trim();
            const password = document.getElementById('add-cust-password').value.trim();
            const address = document.getElementById('add-cust-address').value.trim();
            const submitBtn = document.getElementById('btn-submit-add-cust');

            submitBtn.disabled = true;
            submitBtn.innerText = 'Menyimpan...';

            const formData = new FormData();
            formData.append('action', 'add_customer');
            formData.append('full_name', fullName);
            formData.append('email', email);
            formData.append('phone', phone);
            formData.append('password', password);
            formData.append('address', address);

            fetch('data-pelanggan.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                submitBtn.disabled = false;
                submitBtn.innerText = '+ Simpan Pelanggan';

                if (data.status === 'success') {
                    closeAddCustomerModal();
                    showToast('Pelanggan baru berhasil ditambahkan! Memperbarui data...');
                    setTimeout(() => {
                        window.location.reload();
                    }, 600);
                } else {
                    showToast('Gagal menambahkan pelanggan: ' + data.message, 'error');
                }
            })
            .catch(err => {
                console.error(err);
                submitBtn.disabled = false;
                submitBtn.innerText = '+ Simpan Pelanggan';
                showToast('Terjadi gangguan jaringan saat menyimpan pelanggan baru.', 'error');
            });
        }

        function closeModal() {
            document.getElementById('customer-modal').style.display = 'none';
            cancelEditMode();
        }

        function closeModalOnOverlay(e) {
            if (e.target.id === 'customer-modal') {
                closeModal();
            }
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeModal();
                closeAddCustomerModal();
            }
        });

        function showToast(message, type = 'info') {
            const toast = document.getElementById('toast-msg');
            const toastText = document.getElementById('toast-text');
            if (!toast || !toastText) return;
            toastText.textContent = message;
            if (type === 'error') {
                toast.style.background = '#DC2626';
            } else if (type === 'success') {
                toast.style.background = '#16A34A';
            } else {
                toast.style.background = '#1A202C';
            }
            toast.style.display = 'flex';
            clearTimeout(window._doyanToastTimer);
            window._doyanToastTimer = setTimeout(() => {
                toast.style.display = 'none';
            }, 3500);
        }

        // Auto-open modal if redirected with ?open=add or ?action=tambah
        window.addEventListener('DOMContentLoaded', () => {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('open') === 'add' || urlParams.get('action') === 'tambah') {
                setTimeout(openAddCustomerModal, 200);
            }
        });
    </script>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>
</body>
</html>
