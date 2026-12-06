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

// Helper image resolver
if (!function_exists('getAdminProductImg')) {
    function getAdminProductImg($url) {
        if (empty($url)) {
            return 'https://images.unsplash.com/photo-1551024601-bec78aea704b?q=80&w=300&auto=format&fit=crop';
        }
        if (preg_match('#^(https?://|data:)#i', $url)) return $url;
        if (strpos($url, '../') === 0 || strpos($url, '/') === 0) return $url;
        return '../' . ltrim($url, '/');
    }
}

// Filter dates
$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');

$whereClauses = [];
$params = [];

if (!empty($startDate)) {
    $whereClauses[] = "DATE(o.created_at) >= :start_date";
    $params[':start_date'] = $startDate;
}
if (!empty($endDate)) {
    $whereClauses[] = "DATE(o.created_at) <= :end_date";
    $params[':end_date'] = $endDate;
}

$whereSQL = !empty($whereClauses) ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

// 1. Financial Metrics
$stmt = $pdo->prepare("SELECT 
    COALESCE(SUM(CASE WHEN o.status != 'cancelled' THEN o.total_amount ELSE 0 END), 0) as total_revenue,
    COUNT(*) as total_orders,
    SUM(CASE WHEN o.status IN ('delivered', 'processing') THEN 1 ELSE 0 END) as successful_orders,
    SUM(CASE WHEN o.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders,
    COALESCE(AVG(CASE WHEN o.status != 'cancelled' THEN o.total_amount ELSE NULL END), 0) as avg_order_value
    FROM orders o {$whereSQL}");
$stmt->execute($params);
$metrics = $stmt->fetch(PDO::FETCH_ASSOC);

$totalRevenue = (float)$metrics['total_revenue'];
$totalOrders = (int)$metrics['total_orders'];
$successfulOrders = (int)$metrics['successful_orders'];
$cancelledOrders = (int)$metrics['cancelled_orders'];
$avgOrderValue = (float)$metrics['avg_order_value'];

// Total quantity items sold (hanya pesanan valid / bukan dibatalkan)
$qtyWhere = $whereClauses;
$qtyWhere[] = "o.status != 'cancelled'";
$qtyWhereSQL = 'WHERE ' . implode(' AND ', $qtyWhere);
$qtyStmt = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity), 0) 
    FROM order_items oi 
    JOIN orders o ON oi.order_id = o.id 
    {$qtyWhereSQL}");
$qtyStmt->execute($params);
$totalItemsSold = (int)$qtyStmt->fetchColumn();

// 2. Monthly Sales Trend (Real Data - Tanpa Pesanan Dibatalkan)
$months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$monthNamesId = ['Jan' => 'Jan', 'Feb' => 'Feb', 'Mar' => 'Mar', 'Apr' => 'Apr', 'May' => 'Mei', 'Jun' => 'Jun', 'Jul' => 'Jul', 'Aug' => 'Agu', 'Sep' => 'Sep', 'Oct' => 'Okt', 'Nov' => 'Nov', 'Dec' => 'Des'];
$monthlySales = array_fill_keys($months, 0.0);

$mStmt = $pdo->query("SELECT DATE_FORMAT(created_at, '%b') as m_name, SUM(total_amount) as total FROM orders WHERE status != 'cancelled' GROUP BY m_name");
while ($row = $mStmt->fetch(PDO::FETCH_ASSOC)) {
    if (isset($monthlySales[$row['m_name']])) {
        $monthlySales[$row['m_name']] = (float)$row['total'];
    }
}
$maxSales = max(array_values($monthlySales));
if ($maxSales <= 0) $maxSales = 1;

// 3. Payment Method Distribution (Hanya Pesanan Berhasil / Non-Cancelled)
$payWhere = $whereClauses;
$payWhere[] = "o.status != 'cancelled'";
$payWhereSQL = 'WHERE ' . implode(' AND ', $payWhere);
$payStmt = $pdo->prepare("SELECT o.payment_method, COUNT(*) as p_count, SUM(o.total_amount) as p_total FROM orders o {$payWhereSQL} GROUP BY o.payment_method");
$payStmt->execute($params);
$paymentStats = $payStmt->fetchAll(PDO::FETCH_ASSOC);

// 4. Best Selling Products Ranking
$topProdStmt = $pdo->query("
    SELECT p.id, p.name, p.image_url, c.name as category_name, p.price,
           COALESCE(SUM(oi.quantity), 0) as total_sold,
           COALESCE(SUM(oi.quantity * oi.price_at_purchase), 0) as total_revenue
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN order_items oi ON p.id = oi.product_id
    LEFT JOIN orders o ON oi.order_id = o.id AND o.status != 'cancelled'
    GROUP BY p.id
    ORDER BY total_sold DESC, total_revenue DESC
    LIMIT 6
");
$topProducts = $topProdStmt->fetchAll(PDO::FETCH_ASSOC);

// 5. Recent Transaction Journal for this report
$reportOrdersStmt = $pdo->prepare("
    SELECT o.*, u.full_name, u.email,
           COALESCE(SUM(oi.quantity), 1) as total_qty,
           GROUP_CONCAT(CONCAT(p.name, ' (x', oi.quantity, ')') SEPARATOR ', ') as items_summary
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN products p ON oi.product_id = p.id
    {$whereSQL}
    GROUP BY o.id
    ORDER BY o.created_at DESC
    LIMIT 15
");
$reportOrdersStmt->execute($params);
$reportOrders = $reportOrdersStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Penjualan &amp; Finansial - Donat Oyan Admin</title>
    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-canvas: #FAF7F2;
            --card-bg: #FFFFFF;
            --brand-dark: #3B1410;
            --brand-orange: #F25C22;
            --brand-orange-hover: #D94812;
            --text-main: #1A202C;
            --text-muted: #718096;
            --border-subtle: #E2E8F0;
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

        .main-content {
            flex: 1;
            padding: 35px 40px;
            max-width: 1350px;
        }

        .page-header-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 16px;
        }
        .page-title { font-size: 1.65em; font-weight: 800; color: #1A202C; letter-spacing: -0.5px; }
        .page-subtitle { font-size: 0.9em; color: var(--text-muted); margin-top: 4px; }

        /* Filter & Action Toolbar */
        .toolbar-card {
            background: var(--card-bg);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            padding: 16px 24px;
            margin-bottom: 26px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
        }

        .filter-date-form {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .date-input {
            padding: 8px 14px;
            border: 1px solid #CBD5E0;
            border-radius: 8px;
            font-size: 0.88em;
            font-family: inherit;
            color: #2D3748;
            outline: none;
        }
        .date-input:focus { border-color: var(--brand-orange); }

        .btn-filter-apply {
            background: var(--brand-dark);
            color: #FFFFFF;
            border: none;
            padding: 9px 18px;
            border-radius: 8px;
            font-size: 0.85em;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-filter-apply:hover { background: #1A202C; }

        .btn-filter-reset {
            background: #F1F5F9;
            color: #475569;
            border: 1px solid #CBD5E1;
            padding: 9px 14px;
            border-radius: 8px;
            font-size: 0.85em;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-filter-reset:hover { background: #E2E8F0; color: #0F172A; }

        .export-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-export-print {
            background: #FFFFFF;
            color: #1E293B;
            border: 1.5px solid #CBD5E1;
            padding: 8px 18px;
            border-radius: 8px;
            font-size: 0.85em;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }
        .btn-export-print:hover { background: #F8FAFC; border-color: #94A3B8; }

        .btn-export-csv {
            background: #0284C7;
            color: #FFFFFF;
            border: none;
            padding: 9px 18px;
            border-radius: 8px;
            font-size: 0.85em;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }
        .btn-export-csv:hover { background: #0369A1; }

        /* 4 KPI CARDS */
        .kpi-grid-4 {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 26px;
        }

        .kpi-card {
            background: var(--card-bg);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: 22px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.02);
            transition: transform 0.2s;
        }
        .kpi-card:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(0,0,0,0.05); }

        .kpi-title { font-size: 0.82em; font-weight: 600; color: var(--text-muted); text-transform: uppercase; margin-bottom: 6px; }
        .kpi-val { font-size: 1.6em; font-weight: 800; color: #1A202C; }
        .kpi-sub { font-size: 0.78em; color: #10B981; font-weight: 600; margin-top: 4px; }

        /* CHARTS SECTION */
        .charts-row {
            display: grid;
            grid-template-columns: 1.65fr 1fr;
            gap: 22px;
            margin-bottom: 26px;
        }

        .chart-box {
            background: var(--card-bg);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: 24px 28px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
        }
        .chart-box-title { font-size: 1.1em; font-weight: 800; color: #1A202C; margin-bottom: 18px; }

        .bar-chart-container {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            height: 190px;
            padding: 20px 10px 0;
            border-bottom: 1px solid #EDF2F7;
            position: relative;
        }
        .chart-grid-line { position: absolute; left: 0; right: 0; height: 1px; background: #F1F5F9; z-index: 1; }
        .bar-group { display: flex; flex-direction: column; align-items: center; gap: 10px; z-index: 2; }
        .bar {
            width: 18px;
            border-radius: 6px 6px 0 0;
            background: linear-gradient(180deg, #F25C22 0%, #FB923C 100%);
            transition: all 0.3s;
        }
        .month-label { font-size: 0.76em; font-weight: 600; color: #718096; }

        /* TOP PRODUCTS TABLE */
        .table-card {
            background: var(--card-bg);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            padding: 24px 28px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            margin-bottom: 26px;
        }

        .custom-table { width: 100%; border-collapse: collapse; font-size: 0.88em; }
        .custom-table th {
            text-align: left;
            padding: 12px 16px;
            color: #718096;
            font-weight: 700;
            background: #F8FAFC;
            border-bottom: 1px solid #EDF2F7;
        }
        .custom-table td { padding: 14px 16px; border-bottom: 1px solid #F1F5F9; color: #2D3748; vertical-align: middle; }
        .custom-table tr:hover td { background: #FAFCFE; }

        .rank-badge {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #EFF6FF;
            color: #2563EB;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 0.85em;
        }
        .rank-badge.top-1 { background: #FEF3C7; color: #B45309; }
        .rank-badge.top-2 { background: #F1F5F9; color: #475569; }
        .rank-badge.top-3 { background: #FFEDD5; color: #C2410C; }

        .product-thumb { width: 44px; height: 44px; border-radius: 10px; object-fit: cover; border: 1px solid #E2E8F0; }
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
                <h1 style="font-family:'Poppins',sans-serif; font-size:1.6em; font-weight:800; color:#231815;">Laporan Penjualan &amp; Finansial</h1>
                <p style="font-size:0.88em; color:#8E7C77; margin-top:3px;">Analisis performa pendapatan riil, rekapitulasi transaksi harian/bulanan, dan ranking produk terfavorit.</p>
            </div>
        </div>

            <!-- FILTER & EXPORT TOOLBAR -->
            <div class="toolbar-card">
                <form method="GET" action="laporan.php" class="filter-date-form">
                    <span style="font-weight: 700; font-size: 0.85em; color: #475569;">Periode:</span>
                    <input type="date" name="start_date" value="<?php echo htmlspecialchars($startDate); ?>" class="date-input" title="Tanggal Mulai">
                    <span style="font-size: 0.85em; color: #718096;">sampai</span>
                    <input type="date" name="end_date" value="<?php echo htmlspecialchars($endDate); ?>" class="date-input" title="Tanggal Akhir">
                    <button type="submit" class="btn-filter-apply">Terapkan</button>
                    <?php if(!empty($startDate) || !empty($endDate)): ?>
                        <a href="laporan.php" class="btn-filter-reset">Atur Ulang</a>
                    <?php endif; ?>
                </form>

                <div class="export-actions">
                    <a href="cetak-laporan.php?start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>" target="_blank" class="btn-export-print" title="Buka format cetak resmi A4 PDF">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg> Cetak PDF
                    </a>
                    <button type="button" class="btn-export-csv" onclick="exportReportCSV()" title="Unduh data dalam format Excel CSV">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:4px;"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg> Unduh CSV
                    </button>
                </div>
            </div>

            <!-- 4 FINANCIAL KPI CARDS -->
            <div class="kpi-grid-4">
                <div class="kpi-card">
                    <div class="kpi-title">Total Omzet Penjualan</div>
                    <div class="kpi-val" style="color: var(--brand-orange);">Rp <?php echo number_format($totalRevenue, 0, ',', '.'); ?></div>
                    <div class="kpi-sub"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg> 100% Data Riil</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-title">Transaksi Sukses</div>
                    <div class="kpi-val"><?php echo $successfulOrders; ?> <span style="font-size: 0.6em; color: #718096;">/ <?php echo $totalOrders; ?></span></div>
                    <div class="kpi-sub"><?php echo $totalOrders > 0 ? round(($successfulOrders / $totalOrders) * 100) : 0; ?>% Rasio Berhasil</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-title">Rata-rata Nilai Pesanan (AOV)</div>
                    <div class="kpi-val">Rp <?php echo number_format($avgOrderValue, 0, ',', '.'); ?></div>
                    <div class="kpi-sub" style="color: #6366F1;">Nilai Keranjang Konsumen</div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-title">Total Donat &amp; Minuman Terjual</div>
                    <div class="kpi-val"><?php echo $totalItemsSold; ?> <span style="font-size: 0.6em; color: #718096;">Pcs</span></div>
                    <div class="kpi-sub" style="color: #F59E0B;">Volume Produk Keluar</div>
                </div>
            </div>

            <!-- CHARTS ROW -->
            <div class="charts-row">
                <!-- Bar Chart: Monthly Revenue -->
                <div class="chart-box">
                    <h3 class="chart-box-title">Tren Omzet Bulanan (Tahun 2026)</h3>
                    <div class="bar-chart-container">
                        <div class="chart-grid-line" style="bottom: 45px;"></div>
                        <div class="chart-grid-line" style="bottom: 90px;"></div>
                        <div class="chart-grid-line" style="bottom: 135px;"></div>

                        <?php foreach($months as $m): ?>
                            <?php 
                                $sVal = $monthlySales[$m] ?? 0;
                                $displayM = $monthNamesId[$m] ?? $m;
                                $bH = $sVal > 0 ? max(15, round(($sVal / $maxSales) * 135)) : 5;
                            ?>
                            <div class="bar-group" title="<?php echo $displayM; ?>: Rp <?php echo number_format($sVal, 0, ',', '.'); ?>">
                                <div class="bar" style="height: <?php echo $bH; ?>px;"></div>
                                <span class="month-label"><?php echo $displayM; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Payment Methods Distribution -->
                <div class="chart-box">
                    <h3 class="chart-box-title">Metode Pembayaran Pilihan</h3>
                    <div style="display: flex; flex-direction: column; gap: 14px; margin-top: 15px;">
                        <?php if(empty($paymentStats)): ?>
                            <div style="color: var(--text-muted); text-align: center; padding: 30px;">Belum ada data pembayaran.</div>
                        <?php else: ?>
                            <?php foreach($paymentStats as $pStat): ?>
                                <?php 
                                    $pct = $totalOrders > 0 ? round(($pStat['p_count'] / $totalOrders) * 100) : 0;
                                ?>
                                <div>
                                    <div style="display: flex; justify-content: space-between; font-size: 0.86em; font-weight: 700; margin-bottom: 4px;">
                                        <span style="text-transform: uppercase;"><?php echo htmlspecialchars($pStat['payment_method']); ?></span>
                                        <span><?php echo $pStat['p_count']; ?> Pesanan (<?php echo $pct; ?>%)</span>
                                    </div>
                                    <div style="height: 8px; background: #EDF2F7; border-radius: 50px; overflow: hidden;">
                                        <div style="height: 100%; width: <?php echo $pct; ?>%; background: var(--brand-orange); border-radius: 50px;"></div>
                                    </div>
                                    <div style="font-size: 0.78em; color: var(--text-muted); margin-top: 2px;">
                                        Total: Rp <?php echo number_format($pStat['p_total'], 0, ',', '.'); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- TOP SELLING PRODUCTS TABLE -->
            <div class="table-card">
                <h3 class="chart-box-title" style="margin-bottom: 16px;">Ranking Produk Donat &amp; Minuman Terlaris</h3>
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th style="width: 50px;">Rank</th>
                            <th style="width: 60px;">Foto</th>
                            <th>Nama Produk</th>
                            <th>Kategori</th>
                            <th>Harga Satuan</th>
                            <th>Jumlah Terjual</th>
                            <th>Total Pendapatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($topProducts)): ?>
                            <tr><td colspan="7" style="text-align: center; color: var(--text-muted); padding: 30px;">Belum ada penjualan produk.</td></tr>
                        <?php else: ?>
                            <?php foreach($topProducts as $idx => $prod): ?>
                                <?php 
                                    $rankClass = 'top-' . ($idx + 1);
                                ?>
                                <tr>
                                    <td><div class="rank-badge <?php echo $rankClass; ?>"><?php echo ($idx + 1); ?></div></td>
                                    <td><img src="<?php echo htmlspecialchars(getAdminProductImg($prod['image_url'])); ?>" class="product-thumb" alt="Donut"></td>
                                    <td><strong><?php echo htmlspecialchars($prod['name']); ?></strong></td>
                                    <td><span style="background: #EFF6FF; color: #2563EB; padding: 3px 10px; border-radius: 50px; font-size: 0.8em; font-weight: 700;"><?php echo htmlspecialchars($prod['category_name'] ?? 'Donat'); ?></span></td>
                                    <td>Rp <?php echo number_format($prod['price'], 0, ',', '.'); ?></td>
                                    <td><strong><?php echo (int)$prod['total_sold']; ?> Pcs</strong></td>
                                    <td style="font-weight: 800; color: #1A202C;">Rp <?php echo number_format($prod['total_revenue'], 0, ',', '.'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- JOURNAL OF RECENT TRANSACTIONS -->
            <div class="table-card">
                <h3 class="chart-box-title" style="margin-bottom: 16px;">Jurnal Transaksi Penjualan Terakhir</h3>
                <table class="custom-table" id="transaction-table">
                    <thead>
                        <tr>
                            <th>ID Pesanan</th>
                            <th>Pelanggan</th>
                            <th>Waktu &amp; Tanggal</th>
                            <th>Menu Item</th>
                            <th>Metode</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($reportOrders)): ?>
                            <tr><td colspan="7" style="text-align: center; color: var(--text-muted); padding: 30px;">Belum ada transaksi di periode ini.</td></tr>
                        <?php else: ?>
                            <?php foreach($reportOrders as $ord): ?>
                                <tr>
                                    <td><strong>#ORD-<?php echo sprintf('%03d', $ord['id']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($ord['full_name']); ?></td>
                                    <td><?php echo date('d M Y, H:i', strtotime($ord['created_at'])); ?></td>
                                    <td style="font-size: 0.82em; color: #475569; max-width: 250px;"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align: -2px; margin-right: 4px;"><circle cx="12" cy="12" r="9"></circle><circle cx="12" cy="12" r="3"></circle></svg> <?php echo htmlspecialchars($ord['items_summary'] ?? 'Menu Donat'); ?></td>
                                    <td style="text-transform: uppercase; font-weight: 600; font-size: 0.8em;"><?php echo htmlspecialchars($ord['payment_method']); ?></td>
                                    <td style="font-weight: 800; color: #1A202C;">Rp <?php echo number_format($ord['total_amount'], 0, ',', '.'); ?></td>
                                    <td>
                                        <?php 
                                            $st = strtolower($ord['status']);
                                            $lbl = 'Menunggu';
                                            $col = '#D97706';
                                            if ($st === 'delivered' || $st === 'completed') { $lbl = 'Selesai'; $col = '#059669'; }
                                            elseif ($st === 'processing') { $lbl = 'Diproses'; $col = '#D97706'; }
                                            elseif ($st === 'cancelled') { $lbl = 'Batal'; $col = '#DC2626'; }
                                        ?>
                                        <span style="color: <?php echo $col; ?>; font-weight: 700;"><?php echo $lbl; ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </main>
    </div>

    <script>
        function exportReportCSV() {
            const table = document.getElementById('transaction-table');
            const rows = table.querySelectorAll('tr');
            const csv = [];
            
            rows.forEach(row => {
                const cols = row.querySelectorAll('th, td');
                const rowData = [];
                cols.forEach(col => {
                    rowData.push('"' + col.innerText.replace(/"/g, '""').trim() + '"');
                });
                csv.push(rowData.join(','));
            });

            const csvString = '\uFEFF' + csv.join('\n');
            const blob = new Blob([csvString], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `laporan_penjualan_donat_oyan_${new Date().toISOString().slice(0, 10)}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }
    </script>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>
</body>
</html>
