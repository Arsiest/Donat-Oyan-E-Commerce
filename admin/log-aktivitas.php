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

// Log access to this audit page
logActivity('VIEW_AUDIT_LOGS', 'Keamanan', 'Membuka halaman log aktivitas & audit trail keamanan', 'info');

// Handle Export CSV
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=donat_oyan_activity_logs_' . date('Ymd_His') . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Waktu', 'User ID', 'Nama Pengguna', 'Role', 'Aksi', 'Modul', 'Severity', 'IP Address', 'User Agent', 'Detail']);
    
    $exportStmt = $pdo->query("SELECT * FROM activity_logs ORDER BY id DESC LIMIT 5000");
    while ($row = $exportStmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            $row['id'],
            $row['created_at'],
            $row['user_id'],
            $row['user_name'],
            $row['role'],
            $row['action'],
            $row['module'],
            $row['severity'],
            $row['ip_address'],
            $row['user_agent'],
            $row['details']
        ]);
    }
    fclose($output);
    exit;
}

// Fetch Filters
$filterModule = trim($_GET['module'] ?? '');
$filterSeverity = trim($_GET['severity'] ?? '');
$filterDate = trim($_GET['date_range'] ?? 'all');
$search = trim($_GET['q'] ?? '');

$where = ["1=1"];
$params = [];

if (!empty($filterModule)) {
    $where[] = "module = ?";
    $params[] = $filterModule;
}
if (!empty($filterSeverity)) {
    $where[] = "severity = ?";
    $params[] = $filterSeverity;
}
if ($filterDate === 'today') {
    $where[] = "DATE(created_at) = CURDATE()";
} elseif ($filterDate === '7days') {
    $where[] = "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
} elseif ($filterDate === '30days') {
    $where[] = "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
}
if (!empty($search)) {
    $where[] = "(user_name LIKE ? OR action LIKE ? OR details LIKE ? OR ip_address LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereClause = implode(" AND ", $where);

// Metrics
$totalLogs = (int)$pdo->query("SELECT COUNT(*) FROM activity_logs")->fetchColumn();
$todayLogs = (int)$pdo->query("SELECT COUNT(*) FROM activity_logs WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$warningLogs = (int)$pdo->query("SELECT COUNT(*) FROM activity_logs WHERE severity = 'warning'")->fetchColumn();
$dangerLogs = (int)$pdo->query("SELECT COUNT(*) FROM activity_logs WHERE severity = 'danger'")->fetchColumn();

// Fetch Logs (Pagination limit 50)
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs WHERE $whereClause");
$countStmt->execute($params);
$filteredCount = (int)$countStmt->fetchColumn();
$totalPages = ceil($filteredCount / $perPage);

$querySql = "SELECT * FROM activity_logs WHERE $whereClause ORDER BY id DESC LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($querySql);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Distinct Modules for Filter Dropdown
$modulesList = $pdo->query("SELECT DISTINCT module FROM activity_logs ORDER BY module ASC")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Aktivitas & Audit Trail - Donat Oyan Admin</title>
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

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        body {
            background-color: var(--bg-canvas);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
        }

        .main-content {
            flex: 1;
            padding: 30px 40px;
            overflow-y: auto;
            min-height: 100vh;
        }

        /* Top Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }
        .page-title {
            font-size: 1.7em;
            font-weight: 800;
            color: var(--brand-dark);
            letter-spacing: -0.5px;
        }
        .page-subtitle {
            font-size: 0.9em;
            color: var(--text-muted);
            margin-top: 4px;
        }

        /* Metric KPI Cards */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 18px;
            margin-bottom: 28px;
        }
        .kpi-card {
            background: var(--card-bg);
            border-radius: 18px;
            padding: 20px 22px;
            border: 1px solid var(--border-subtle);
            box-shadow: 0 4px 20px rgba(59, 30, 22, 0.03);
            display: flex;
            align-items: center;
            gap: 16px;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .kpi-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(59, 30, 22, 0.08);
        }
        .kpi-icon-box {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .kpi-value {
            font-size: 1.6em;
            font-weight: 800;
            color: var(--brand-dark);
            line-height: 1.1;
        }
        .kpi-label {
            font-size: 0.82em;
            color: var(--text-muted);
            font-weight: 600;
            margin-top: 4px;
        }

        /* Filter Toolbar */
        .filter-card {
            background: var(--card-bg);
            border-radius: 18px;
            padding: 18px 24px;
            border: 1px solid var(--border-subtle);
            box-shadow: 0 4px 20px rgba(59, 30, 22, 0.03);
            margin-bottom: 24px;
        }
        .filter-form {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }
        .filter-select, .filter-input {
            background: #FAF7F2;
            border: 1px solid var(--border-subtle);
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 0.88em;
            color: var(--text-main);
            outline: none;
            transition: border-color 0.2s;
        }
        .filter-select:focus, .filter-input:focus {
            border-color: var(--brand-orange);
            background: #FFFFFF;
        }
        .search-box-grow {
            flex: 1;
            min-width: 220px;
        }
        .btn-filter {
            background: var(--brand-dark);
            color: #FFFFFF;
            border: none;
            padding: 10px 18px;
            border-radius: 10px;
            font-size: 0.88em;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s;
        }
        .btn-filter:hover {
            background: #542F24;
        }
        .btn-export {
            background: #10B981;
            color: #FFFFFF;
            border: none;
            padding: 10px 18px;
            border-radius: 10px;
            font-size: 0.88em;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s;
        }
        .btn-export:hover {
            background: #059669;
        }

        /* Table Card */
        .table-card {
            background: var(--card-bg);
            border-radius: 18px;
            border: 1px solid var(--border-subtle);
            box-shadow: 0 4px 20px rgba(59, 30, 22, 0.03);
            overflow: hidden;
        }
        .table-responsive {
            overflow-x: auto;
        }
        table.doyan-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 0.9em;
        }
        table.doyan-table th {
            background: var(--table-header-tint);
            color: var(--brand-dark);
            font-weight: 700;
            padding: 14px 18px;
            font-size: 0.82em;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid var(--border-subtle);
            white-space: nowrap;
        }
        table.doyan-table td {
            padding: 14px 18px;
            border-bottom: 1px solid #F8F4EE;
            color: var(--text-main);
            vertical-align: middle;
        }
        table.doyan-table tr:hover td {
            background-color: #FDFAF6;
        }

        /* Badges */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.78em;
            font-weight: 700;
            letter-spacing: 0.2px;
        }
        .badge-info {
            background: #E0F2FE;
            color: #0284C7;
        }
        .badge-warning {
            background: #FEF3C7;
            color: #D97706;
        }
        .badge-danger {
            background: #FEE2E2;
            color: #DC2626;
        }
        .badge-module {
            background: #F3E8FF;
            color: #7E22CE;
        }
        .badge-role {
            background: #F1F5F9;
            color: #475569;
            font-size: 0.72em;
            padding: 2px 7px;
            border-radius: 6px;
        }

        .btn-view-detail {
            background: transparent;
            border: 1px solid var(--border-subtle);
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.82em;
            color: var(--brand-dark);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-view-detail:hover {
            background: var(--brand-dark);
            color: #FFFFFF;
            border-color: var(--brand-dark);
        }

        /* Modal Detail */
        .modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(35, 24, 21, 0.6);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 99999;
            padding: 20px;
        }
        .modal-overlay.active {
            display: flex;
        }
        .modal-box {
            background: #FFFFFF;
            width: 100%;
            max-width: 600px;
            border-radius: 20px;
            box-shadow: 0 25px 60px rgba(0,0,0,0.25);
            overflow: hidden;
            animation: modalFadeIn 0.25s ease-out;
        }
        @keyframes modalFadeIn {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border-subtle);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #FAF7F2;
        }
        .modal-body {
            padding: 24px;
            max-height: 70vh;
            overflow-y: auto;
        }
        .detail-row {
            margin-bottom: 14px;
        }
        .detail-label {
            font-size: 0.78em;
            text-transform: uppercase;
            font-weight: 700;
            color: var(--text-muted);
            margin-bottom: 4px;
        }
        .detail-value {
            font-size: 0.92em;
            color: var(--text-main);
            background: #FAF7F2;
            padding: 10px 14px;
            border-radius: 8px;
            word-break: break-all;
            white-space: pre-wrap;
            font-family: 'Consolas', monospace;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 18px 24px;
            border-top: 1px solid var(--border-subtle);
            font-size: 0.88em;
            color: var(--text-muted);
        }
        .pagination-links {
            display: flex;
            gap: 6px;
        }
        .page-link {
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid var(--border-subtle);
            color: var(--text-main);
            text-decoration: none;
            font-weight: 600;
        }
        .page-link.active {
            background: var(--brand-dark);
            color: #FFFFFF;
            border-color: var(--brand-dark);
        }
    </style>
</head>
<body>

    <!-- UNIFIED SIDEBAR -->
        <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">
        <!-- Top Header -->
        <div class="page-header">
            <div>
                <h1 class="page-title">Keamanan &amp; Audit Trail</h1>
                <p class="page-subtitle">Pelacakan riwayat aktivitas sistem, autentikasi pengguna, transaksi, dan perubahan inventaris.</p>
            </div>
            <div style="display: flex; gap: 10px;">
                <a href="?action=export_csv" class="btn-export">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Ekspor CSV</span>
                </a>
            </div>
        </div>

        <!-- KPI Summary Cards -->
        <div class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #E0F2FE; color: #0284C7;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo number_format($totalLogs); ?></div>
                    <div class="kpi-label">Total Log Tersimpan</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #DCFCE7; color: #16A34A;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo number_format($todayLogs); ?></div>
                    <div class="kpi-label">Aktivitas Hari Ini</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #FEF3C7; color: #D97706;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo number_format($warningLogs); ?></div>
                    <div class="kpi-label">Peringatan (Warning)</div>
                </div>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon-box" style="background: #FEE2E2; color: #DC2626;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                </div>
                <div>
                    <div class="kpi-value"><?php echo number_format($dangerLogs); ?></div>
                    <div class="kpi-label">Tindakan Kritis (Danger)</div>
                </div>
            </div>
        </div>

        <!-- Filter & Search Bar -->
        <div class="filter-card">
            <form method="GET" action="" class="filter-form">
                <div class="search-box-grow">
                    <input type="text" name="q" class="filter-input" style="width: 100%;" placeholder="Cari user, aksi, IP, atau keterangan..." value="<?php echo htmlspecialchars($search); ?>">
                </div>

                <select name="module" class="filter-select">
                    <option value="">-- Semua Modul --</option>
                    <?php foreach ($modulesList as $mod): ?>
                        <option value="<?php echo htmlspecialchars($mod); ?>" <?php echo $filterModule === $mod ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($mod); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="severity" class="filter-select">
                    <option value="">-- Semua Severity --</option>
                    <option value="info" <?php echo $filterSeverity === 'info' ? 'selected' : ''; ?>>Info (Normal)</option>
                    <option value="warning" <?php echo $filterSeverity === 'warning' ? 'selected' : ''; ?>>Warning (Peringatan)</option>
                    <option value="danger" <?php echo $filterSeverity === 'danger' ? 'selected' : ''; ?>>Danger (Kritis)</option>
                </select>

                <select name="date_range" class="filter-select">
                    <option value="all" <?php echo $filterDate === 'all' ? 'selected' : ''; ?>>Semua Waktu</option>
                    <option value="today" <?php echo $filterDate === 'today' ? 'selected' : ''; ?>>Hari Ini</option>
                    <option value="7days" <?php echo $filterDate === '7days' ? 'selected' : ''; ?>>7 Hari Terakhir</option>
                    <option value="30days" <?php echo $filterDate === '30days' ? 'selected' : ''; ?>>30 Hari Terakhir</option>
                </select>

                <button type="submit" class="btn-filter">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    <span>Filter</span>
                </button>

                <?php if (!empty($search) || !empty($filterModule) || !empty($filterSeverity) || $filterDate !== 'all'): ?>
                    <a href="log-aktivitas.php" class="page-link" style="padding: 9px 14px;">Reset</a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Activity Log Table -->
        <div class="table-card">
            <div class="table-responsive">
                <table class="doyan-table">
                    <thead>
                        <tr>
                            <th>Waktu &amp; Tanggal</th>
                            <th>Pengguna</th>
                            <th>Modul</th>
                            <th>Aksi</th>
                            <th>Severity</th>
                            <th>IP Address</th>
                            <th style="text-align: right;">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 40px; color: var(--text-muted);">
                                    Tidak ada catatan log aktivitas yang cocok dengan filter.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 700; color: var(--brand-dark);">
                                            <?php echo date('d M Y, H:i:s', strtotime($log['created_at'])); ?>
                                        </div>
                                        <div style="font-size: 0.78em; color: var(--text-muted);">
                                            #LOG-<?php echo sprintf('%05d', $log['id']); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <div style="width: 28px; height: 28px; border-radius: 50%; background: #FAF0E8; color: var(--brand-orange); display: flex; align-items: center; justify-content: center; font-size: 0.8em; font-weight: 700;">
                                                <?php echo strtoupper(substr($log['user_name'] ?? 'U', 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div style="font-weight: 600; font-size: 0.95em;">
                                                    <?php echo htmlspecialchars($log['user_name'] ?? 'Anonim'); ?>
                                                </div>
                                                <span class="badge-role"><?php echo htmlspecialchars($log['role'] ?? 'guest'); ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-module">
                                            <?php echo htmlspecialchars($log['module']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div style="font-weight: 700; font-family: 'Consolas', monospace; font-size: 0.9em; color: var(--brand-dark);">
                                            <?php echo htmlspecialchars($log['action']); ?>
                                        </div>
                                        <div style="font-size: 0.82em; color: var(--text-muted); max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <?php echo htmlspecialchars($log['details'] ?? '-'); ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php 
                                        $sev = strtolower($log['severity']);
                                        $sevClass = 'badge-info';
                                        if ($sev === 'warning') $sevClass = 'badge-warning';
                                        elseif ($sev === 'danger') $sevClass = 'badge-danger';
                                        ?>
                                        <span class="badge <?php echo $sevClass; ?>">
                                            <?php echo strtoupper($log['severity']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span style="font-family: 'Consolas', monospace; font-size: 0.88em; color: #4A3E3B;">
                                            <?php echo htmlspecialchars($log['ip_address'] ?? '127.0.0.1'); ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;">
                                        <button type="button" class="btn-view-detail" onclick="viewLogDetail(<?php echo htmlspecialchars(json_encode($log), ENT_QUOTES, 'UTF-8'); ?>)">
                                            Inspeksi
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Bar -->
            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <div>Menampilkan <?php echo count($logs); ?> dari <?php echo number_format($filteredCount); ?> catatan log</div>
                    <div class="pagination-links">
                        <?php for ($i = 1; $i <= min($totalPages, 10); $i++): ?>
                            <a href="?page=<?php echo $i; ?>&module=<?php echo urlencode($filterModule); ?>&severity=<?php echo urlencode($filterSeverity); ?>&date_range=<?php echo urlencode($filterDate); ?>&q=<?php echo urlencode($search); ?>" 
                               class="page-link <?php echo $i === $page ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <!-- Modal Detail Log Payload -->
    <div class="modal-overlay" id="logDetailModal" onclick="handleModalOverlayClick(event)">
        <div class="modal-box">
            <div class="modal-header">
                <div>
                    <h3 style="font-size: 1.15em; font-weight: 800; color: var(--brand-dark);" id="modalLogTitle">Inspeksi Log Audit</h3>
                    <div style="font-size: 0.8em; color: var(--text-muted);" id="modalLogTime">-</div>
                </div>
                <button type="button" onclick="closeLogModal()" style="background: none; border: none; font-size: 1.4em; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>
            <div class="modal-body">
                <div class="detail-row">
                    <div class="detail-label">Pengguna &amp; Role</div>
                    <div class="detail-value" id="modalUser">-</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Aksi &amp; Modul</div>
                    <div class="detail-value" id="modalActionMod">-</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">IP Address &amp; User Agent</div>
                    <div class="detail-value" id="modalNetwork">-</div>
                </div>
                <div class="detail-row">
                    <div class="detail-label">Detail Payload / Perubahan</div>
                    <div class="detail-value" id="modalDetails">-</div>
                </div>
            </div>
        </div>
    </div>

    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>

    <script>
        function viewLogDetail(log) {
            document.getElementById('modalLogTitle').textContent = `Inspeksi Log #LOG-${String(log.id).padStart(5, '0')}`;
            document.getElementById('modalLogTime').textContent = `Tercatat pada: ${log.created_at}`;
            document.getElementById('modalUser').textContent = `${log.user_name || 'Anonim'} (Role: ${log.role || 'guest'} | ID: ${log.user_id || '-'})`;
            document.getElementById('modalActionMod').textContent = `Modul: ${log.module} | Aksi: ${log.action} | Tingkat: ${log.severity.toUpperCase()}`;
            document.getElementById('modalNetwork').textContent = `IP: ${log.ip_address}\nUser-Agent: ${log.user_agent || '-'}`;
            document.getElementById('modalDetails').textContent = log.details || '-';

            document.getElementById('logDetailModal').classList.add('active');
        }

        function closeLogModal() {
            document.getElementById('logDetailModal').classList.remove('active');
        }

        function handleModalOverlayClick(e) {
            if (e.target.id === 'logDetailModal') {
                closeLogModal();
            }
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeLogModal();
        });
    </script>
</body>
</html>
