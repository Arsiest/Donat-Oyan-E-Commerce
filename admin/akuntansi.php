<?php
// admin/akuntansi.php - Modul Akuntansi Penuh & Buku Besar Donat Oyan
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
$activeTab = $_GET['tab'] ?? 'coa';

// ==========================================
// HANDLE ACTIONS
// ==========================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. INPUT JURNAL MANUAL / CATAT BIAYA OPERASIONAL
    if ($action === 'create_manual_journal') {
        $entryDate = $_POST['entry_date'] ?? date('Y-m-d');
        $desc = trim($_POST['description'] ?? '');
        $debitAcc = trim($_POST['debit_account'] ?? '');
        $creditAcc = trim($_POST['credit_account'] ?? '');
        $amount = (float)($_POST['amount'] ?? 0);
        $memo = trim($_POST['memo'] ?? '');

        if ($amount > 0 && !empty($debitAcc) && !empty($creditAcc) && !empty($desc)) {
            $lines = [
                ['code' => $debitAcc, 'debit' => $amount, 'credit' => 0, 'memo' => $memo ?: $desc],
                ['code' => $creditAcc, 'debit' => 0, 'credit' => $amount, 'memo' => $memo ?: $desc]
            ];

            $jvId = postJournalEntry(
                $pdo,
                $entryDate,
                'expense',
                null,
                'MANUAL-' . date('Ymd-His'),
                $desc,
                $lines,
                $_SESSION['user_name'] ?? 'Super Admin'
            );

            if ($jvId) {
                $message = "Jurnal transaksi berhasil diterbitkan dan dibukukan ke Buku Besar.";
            } else {
                $message = "Gagal menerbitkan jurnal: periksa kode akun dan keseimbangan saldo.";
                $messageType = 'error';
            }
        } else {
            $message = "Harap lengkapi semua kolom: tanggal, akun debit, akun kredit, nominal, dan deskripsi.";
            $messageType = 'error';
        }
    }
}

// ==========================================
// QUERY DATA FOR ACCOUNTING
// ==========================================

// 1. Fetch Chart of Accounts with calculated balances
$accounts = $pdo->query("
    SELECT a.*,
           IFNULL(SUM(l.debit), 0) as total_debit,
           IFNULL(SUM(l.credit), 0) as total_credit
    FROM accounting_accounts a
    LEFT JOIN journal_entry_lines l ON a.id = l.account_id
    GROUP BY a.id
    ORDER BY a.code ASC
")->fetchAll(PDO::FETCH_ASSOC);

$totalAssets = 0.00;
$totalLiabilities = 0.00;
$totalEquity = 0.00;
$totalRevenue = 0.00;
$totalExpense = 0.00;

foreach ($accounts as &$acc) {
    $deb = (float)$acc['total_debit'];
    $crd = (float)$acc['total_credit'];
    
    // Normal Balance calculation
    if ($acc['normal_balance'] === 'debit') {
        $acc['balance'] = $deb - $crd;
    } else {
        $acc['balance'] = $crd - $deb;
    }

    if ($acc['category'] === 'asset') $totalAssets += $acc['balance'];
    elseif ($acc['category'] === 'liability') $totalLiabilities += $acc['balance'];
    elseif ($acc['category'] === 'equity') $totalEquity += $acc['balance'];
    elseif ($acc['category'] === 'revenue') $totalRevenue += $acc['balance'];
    elseif ($acc['category'] === 'expense') $totalExpense += $acc['balance'];
}
unset($acc);

$netProfit = $totalRevenue - $totalExpense;
$totalEquityWithProfit = $totalEquity + $netProfit;
$isBalanced = abs($totalAssets - ($totalLiabilities + $totalEquityWithProfit)) < 1.0;

// 2. Fetch Journal Entries with lines
$refFilter = $_GET['ref_filter'] ?? '';
$sqlJv = "SELECT * FROM journal_entries WHERE 1=1 ";
$paramsJv = [];
if (!empty($refFilter)) {
    $sqlJv .= "AND reference_type = ? ";
    $paramsJv[] = $refFilter;
}
$sqlJv .= "ORDER BY entry_date DESC, id DESC LIMIT 100";
$stmtJv = $pdo->prepare($sqlJv);
$stmtJv->execute($paramsJv);
$journalEntries = $stmtJv->fetchAll(PDO::FETCH_ASSOC);

// Map lines to entries
$entryIds = array_column($journalEntries, 'id');
$journalLinesGrouped = [];
if (!empty($entryIds)) {
    $inClause = implode(',', array_map('intval', $entryIds));
    $linesStmt = $pdo->query("
        SELECT l.*, a.code as account_code, a.name as account_name
        FROM journal_entry_lines l
        JOIN accounting_accounts a ON l.account_id = a.id
        WHERE l.journal_entry_id IN ({$inClause})
        ORDER BY l.id ASC
    ");
    while ($line = $linesStmt->fetch(PDO::FETCH_ASSOC)) {
        $journalLinesGrouped[$line['journal_entry_id']][] = $line;
    }
}

// 3. Ledger (Buku Besar) per Account
$selectedLedgerAccId = (int)($_GET['ledger_account'] ?? ($accounts[0]['id'] ?? 1));
$selectedLedgerAcc = null;
foreach ($accounts as $a) {
    if ($a['id'] == $selectedLedgerAccId) {
        $selectedLedgerAcc = $a;
        break;
    }
}

$ledgerRows = [];
if ($selectedLedgerAcc) {
    $lStmt = $pdo->prepare("
        SELECT j.entry_number, j.entry_date, j.description, j.reference_no, l.debit, l.credit, l.memo
        FROM journal_entry_lines l
        JOIN journal_entries j ON l.journal_entry_id = j.id
        WHERE l.account_id = ?
        ORDER BY j.entry_date ASC, j.id ASC
    ");
    $lStmt->execute([$selectedLedgerAccId]);
    $ledgerRows = $lStmt->fetchAll(PDO::FETCH_ASSOC);
}

// 4. Export CSV Action
if (isset($_GET['action']) && $_GET['action'] === 'export_general_ledger_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Jurnal_Umum_Donat_Oyan_' . date('Ymd_His') . '.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['No. Jurnal', 'Tanggal', 'Tipe Referensi', 'No. Referensi', 'Deskripsi', 'Kode Akun', 'Nama Akun', 'Debit (Rp)', 'Kredit (Rp)', 'Memo']);
    
    foreach ($journalEntries as $je) {
        $lines = $journalLinesGrouped[$je['id']] ?? [];
        foreach ($lines as $ln) {
            fputcsv($output, [
                $je['entry_number'],
                $je['entry_date'],
                $je['reference_type'],
                $je['reference_no'],
                $je['description'],
                $ln['account_code'],
                $ln['account_name'],
                $ln['debit'],
                $ln['credit'],
                $ln['memo']
            ]);
        }
    }
    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akuntansi &amp; Buku Besar - Donat Oyan Admin</title>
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
            
            --text-heading: #231815;
            --text-body: #4A3E3B;
            --text-muted: #8E7C77;
            
            --bg-canvas: #FAF7F2;
            --bg-card: #FFFFFF;
            --border-subtle: #EFE8E1;
            --border-divider: #F0EAE1;
            --card-shadow: 0 4px 20px rgba(59, 30, 22, 0.03);
            
            --success-color: #15803D;
            --danger-color: #DC2626;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-canvas);
            color: var(--text-body);
            margin: 0;
            display: flex;
            min-height: 100vh;
        }

        .main-content {
            flex: 1;
            padding: 30px 40px;
            overflow-y: auto;
            max-width: 1440px;
        }

        /* Page Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 24px;
            gap: 16px;
            flex-wrap: wrap;
        }

        .header-tagline {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--brand-orange);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 4px;
        }

        .page-title {
            font-size: 1.65rem;
            font-weight: 800;
            color: var(--text-heading);
            margin: 0 0 4px 0;
            letter-spacing: -0.3px;
        }

        .page-subtitle {
            font-size: 0.88rem;
            color: var(--text-muted);
            margin: 0;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-action-primary {
            background: var(--brand-primary);
            color: #FFFFFF;
            border: none;
            padding: 10px 18px;
            border-radius: 12px;
            font-size: 0.86rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            box-shadow: 0 2px 8px rgba(59, 30, 22, 0.15);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .btn-action-primary:hover {
            background: var(--brand-primary-hover);
            transform: translateY(-1px);
            box-shadow: 0 4px 14px rgba(59, 30, 22, 0.2);
        }

        .btn-action-secondary {
            background: #FFFFFF;
            color: var(--text-body);
            border: 1px solid var(--border-subtle);
            padding: 10px 16px;
            border-radius: 12px;
            font-size: 0.86rem;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-action-secondary:hover {
            background: #FAF7F2;
            border-color: #D6CBC1;
            color: var(--text-heading);
        }

        /* Metric Grid */
        .metric-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 24px;
        }

        @media (max-width: 1200px) {
            .metric-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 640px) {
            .metric-grid { grid-template-columns: 1fr; }
        }

        .metric-card {
            background: #FFFFFF;
            padding: 18px 20px;
            border-radius: 14px;
            border: 1px solid var(--border-subtle);
            box-shadow: var(--card-shadow);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 10px;
            position: relative;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .metric-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(59, 30, 22, 0.06);
        }

        .metric-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .metric-label {
            font-size: 0.74rem;
            color: var(--text-muted);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }

        .metric-icon-box {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #FAF7F2;
            color: var(--brand-primary);
        }

        .metric-value {
            font-size: 1.4rem;
            font-weight: 800;
            color: var(--text-heading);
            letter-spacing: -0.3px;
            line-height: 1.2;
            font-variant-numeric: tabular-nums;
        }

        .metric-sub {
            font-size: 0.74rem;
            color: var(--text-muted);
            font-weight: 500;
        }

        /* Modern Segmented Navigation Tabs */
        .tabs-container {
            background: #EDE6DE;
            padding: 4px;
            border-radius: 12px;
            display: inline-flex;
            gap: 4px;
            margin-bottom: 22px;
            max-width: 100%;
            overflow-x: auto;
        }

        .tab-segment {
            padding: 9px 18px;
            font-weight: 700;
            font-size: 0.84rem;
            color: #6E5D53;
            border-radius: 9px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
            transition: all 0.2s ease;
        }

        .tab-segment:hover {
            color: var(--text-heading);
        }

        .tab-segment.active {
            background: #FFFFFF;
            color: var(--text-heading);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.07);
        }

        .tab-badge {
            font-size: 0.7rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 20px;
            background: rgba(0,0,0,0.06);
            color: inherit;
        }

        /* Card & Table Styling */
        .card {
            background: #FFFFFF;
            border-radius: 16px;
            border: 1px solid var(--border-subtle);
            box-shadow: var(--card-shadow);
            overflow: hidden;
            margin-bottom: 26px;
        }

        .card-header {
            padding: 18px 24px;
            border-bottom: 1px solid var(--border-subtle);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .card-title {
            font-size: 1.05rem;
            font-weight: 800;
            color: var(--text-heading);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Filter Chips Bar */
        .filter-chips-bar {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-chip {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 700;
            background: #FAF7F2;
            color: var(--text-muted);
            border: 1px solid var(--border-subtle);
            cursor: pointer;
            transition: all 0.18s ease;
            text-decoration: none;
        }

        .filter-chip:hover {
            background: #F0EAE1;
            color: var(--text-heading);
        }

        .filter-chip.active {
            background: var(--brand-primary);
            color: #FFFFFF;
            border-color: var(--brand-primary);
        }

        .search-box-wrap {
            position: relative;
            min-width: 250px;
        }

        .search-box-input {
            width: 100%;
            padding: 8px 14px 8px 34px;
            border-radius: 10px;
            border: 1px solid var(--border-subtle);
            font-size: 0.82rem;
            font-family: inherit;
            background: #FAF7F2;
            color: var(--text-body);
            outline: none;
            transition: all 0.2s;
        }

        .search-box-input:focus {
            background: #FFFFFF;
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 3px rgba(230, 154, 59, 0.15);
        }

        .search-box-icon {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            pointer-events: none;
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
            padding: 12px 18px;
            font-size: 0.74rem;
            font-weight: 800;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.6px;
            border-bottom: 1px solid var(--border-subtle);
            white-space: nowrap;
        }

        table.data-table td {
            padding: 12px 18px;
            font-size: 0.85rem;
            border-bottom: 1px solid #F3EDE6;
            vertical-align: middle;
            color: var(--text-body);
        }

        table.data-table tr:hover td {
            background: #FDFBF8;
        }

        /* Section divider in table */
        tr.category-divider-row td {
            background: #F7F3EE !important;
            padding: 8px 18px !important;
            font-size: 0.72rem !important;
            font-weight: 800 !important;
            color: #8C786E !important;
            text-transform: uppercase !important;
            letter-spacing: 1px !important;
            border-bottom: 1px solid var(--border-subtle) !important;
        }

        /* Account Code Badge */
        .account-code-badge {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.78rem;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 6px;
            background: #FAF2EA;
            color: #5D3528;
            border: 1px solid #EFE4D8;
            display: inline-block;
            margin-right: 8px;
        }

        /* Badges for categories */
        .cat-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 9px;
            border-radius: 16px;
            font-size: 0.73rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .cat-asset { background: #EFF6FF; color: #1D4ED8; }
        .cat-liability { background: #FFFBEB; color: #B45309; }
        .cat-equity { background: #F5F3FF; color: #6D28D9; }
        .cat-revenue { background: #F0FDF4; color: #15803D; }
        .cat-expense { background: #FFF7ED; color: #C2410C; }

        /* Amount columns */
        .amount-col {
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            text-align: right;
            font-weight: 600;
        }

        .amount-muted {
            color: #B5A79E;
            font-weight: 400;
        }

        /* Ledger Link Button */
        .btn-ledger-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.78rem;
            font-weight: 700;
            color: #6E5448;
            background: #FAF7F2;
            border: 1px solid #E8DFD5;
            padding: 5px 10px;
            border-radius: 7px;
            text-decoration: none;
            transition: all 0.18s;
        }

        .btn-ledger-link:hover {
            background: #5D3528;
            color: #FFFFFF;
            border-color: #5D3528;
            transform: translateX(1px);
        }

        .btn-action-sm {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 700;
            border: none;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-bake {
            background: var(--brand-primary) !important;
            color: #FFFFFF !important;
        }

        /* Statement Rows (Laba Rugi & Neraca) */
        .statement-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 20px;
            border-bottom: 1px solid #F4EFE8;
            font-size: 0.88rem;
        }

        .statement-row.header {
            background: #FAF7F2;
            font-weight: 800;
            color: var(--brand-primary);
            text-transform: uppercase;
            font-size: 0.78rem;
            letter-spacing: 0.7px;
        }

        .statement-row.total {
            background: #FAF4ED;
            font-weight: 800;
            color: var(--text-heading);
            border-top: 2px solid var(--border-subtle);
            font-size: 0.98rem;
        }

        /* Alert Boxes */
        .alert-box {
            padding: 12px 18px;
            border-radius: 12px;
            font-size: 0.86rem;
            font-weight: 600;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success { background: #DCFCE7; color: #166534; border: 1px solid #BBF7D0; }
        .alert-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FECACA; }

        .badge-status {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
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
            background: rgba(35, 24, 21, 0.55);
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
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            border: 1px solid var(--border-subtle);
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
            font-size: 0.82rem;
            font-weight: 700;
            margin-bottom: 6px;
            color: var(--text-heading);
        }

        .form-control {
            width: 100%;
            padding: 10px 14px;
            border-radius: 10px;
            border: 1px solid var(--border-subtle);
            font-family: inherit;
            font-size: 0.88rem;
            box-sizing: border-box;
            background: #FAF7F2;
            color: var(--text-heading);
            outline: none;
            transition: all 0.2s;
        }

        .form-control:focus {
            background: #FFFFFF;
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 3px rgba(230, 154, 59, 0.15);
        }
    </style>
</head>
<body>

    <!-- UNIFIED ADMIN SIDEBAR -->
    <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

    <main class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <div class="header-tagline">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="9" y1="21" x2="9" y2="9"></line></svg>
                    <span>Modul Keuangan &amp; Akuntansi ERP</span>
                </div>
                <h1 class="page-title">Sistem Akuntansi &amp; Buku Besar</h1>
                <p class="page-subtitle">Pencatatan pembukuan otomatis, jurnal umum, laba rugi operasional, dan neraca real-time.</p>
            </div>
            <div class="header-actions">
                <a href="?action=export_general_ledger_csv" class="btn-action-secondary" title="Ekspor Jurnal Umum ke CSV">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    <span>Ekspor CSV</span>
                </a>
                <button type="button" class="btn-action-primary" onclick="openJournalModal()">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    <span>Catat Jurnal / Beban</span>
                </button>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert-box <?php echo $messageType === 'error' ? 'alert-error' : 'alert-success'; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                <span><?php echo htmlspecialchars($message); ?></span>
            </div>
        <?php endif; ?>

        <!-- KPI Metrics (Executive 4-Card Summary) -->
        <div class="metric-grid">
            <!-- 1. Total Aktiva -->
            <div class="metric-card">
                <div class="metric-card-header">
                    <span class="metric-label">Total Aktiva (Aset Lancar)</span>
                    <div class="metric-icon-box">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
                    </div>
                </div>
                <div>
                    <div class="metric-value">Rp <?php echo number_format($totalAssets, 0, ',', '.'); ?></div>
                    <div class="metric-sub">Kas, bank &amp; persediaan toko</div>
                </div>
            </div>

            <!-- 2. Kewajiban -->
            <div class="metric-card">
                <div class="metric-card-header">
                    <span class="metric-label">Kewajiban (Hutang Usaha)</span>
                    <div class="metric-icon-box" style="background:#FFFBEB; color:#B45309;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><line x1="9" y1="15" x2="15" y2="15"></line></svg>
                    </div>
                </div>
                <div>
                    <div class="metric-value">Rp <?php echo number_format($totalLiabilities, 0, ',', '.'); ?></div>
                    <div class="metric-sub">Hutang supplier &amp; vendor</div>
                </div>
            </div>

            <!-- 3. Pendapatan Usaha -->
            <div class="metric-card">
                <div class="metric-card-header">
                    <span class="metric-label">Pendapatan Penjualan</span>
                    <div class="metric-icon-box" style="background:#F0FDF4; color:#15803D;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
                    </div>
                </div>
                <div>
                    <div class="metric-value">Rp <?php echo number_format($totalRevenue, 0, ',', '.'); ?></div>
                    <div class="metric-sub">Omset kotor penjualan donat</div>
                </div>
            </div>

            <!-- 4. Laba Bersih -->
            <div class="metric-card">
                <div class="metric-card-header">
                    <span class="metric-label">Laba Bersih Berjalan</span>
                    <div class="metric-icon-box" style="background:<?php echo $netProfit >= 0 ? '#F0FDF4' : '#FEF2F2'; ?>; color:<?php echo $netProfit >= 0 ? '#15803D' : '#DC2626'; ?>;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"></path></svg>
                    </div>
                </div>
                <div>
                    <div class="metric-value" style="color: <?php echo $netProfit >= 0 ? '#15803D' : '#DC2626'; ?>;">
                        Rp <?php echo number_format($netProfit, 0, ',', '.'); ?>
                    </div>
                    <div class="metric-sub"><?php echo $netProfit >= 0 ? 'Surplus laba operasional' : 'Defisit beban melebihi omset'; ?></div>
                </div>
            </div>
        </div>

        <!-- Navigation Tabs: Segmented Control Style -->
        <div class="tabs-container">
            <a href="?tab=coa" class="tab-segment <?php echo $activeTab === 'coa' ? 'active' : ''; ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                <span>Bagan Akun (COA)</span>
                <span class="tab-badge"><?php echo count($accounts); ?></span>
            </a>
            <a href="?tab=jurnal" class="tab-segment <?php echo $activeTab === 'jurnal' ? 'active' : ''; ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                <span>Jurnal Umum</span>
            </a>
            <a href="?tab=buku-besar" class="tab-segment <?php echo $activeTab === 'buku-besar' ? 'active' : ''; ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                <span>Buku Besar</span>
            </a>
            <a href="?tab=laba-rugi" class="tab-segment <?php echo $activeTab === 'laba-rugi' ? 'active' : ''; ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
                <span>Laba Rugi</span>
            </a>
            <a href="?tab=neraca" class="tab-segment <?php echo $activeTab === 'neraca' ? 'active' : ''; ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="12" y1="3" x2="12" y2="21"></line></svg>
                <span>Neraca Keuangan</span>
            </a>
        </div>

        <?php if ($activeTab === 'coa'): ?>
            <!-- TAB 1: CHART OF ACCOUNTS (COA) -->
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">
                            <span>Bagan Akun Standar (COA)</span>
                        </h3>
                        <p style="margin: 3px 0 0 0; font-size: 0.78rem; color: var(--text-muted);">Saldo berjalan terhitung otomatis secara berpasangan (*double-entry*)</p>
                    </div>

                    <!-- Category Filter Chips & Quick Search -->
                    <div style="display:flex; align-items:center; gap: 12px; flex-wrap:wrap;">
                        <div class="filter-chips-bar">
                            <button type="button" class="filter-chip active" onclick="filterCOACategory('all', this)">Semua (<?php echo count($accounts); ?>)</button>
                            <button type="button" class="filter-chip" onclick="filterCOACategory('asset', this)">Aset &amp; Kas</button>
                            <button type="button" class="filter-chip" onclick="filterCOACategory('liability', this)">Kewajiban</button>
                            <button type="button" class="filter-chip" onclick="filterCOACategory('equity', this)">Modal</button>
                            <button type="button" class="filter-chip" onclick="filterCOACategory('revenue', this)">Pendapatan</button>
                            <button type="button" class="filter-chip" onclick="filterCOACategory('expense', this)">Beban Usaha</button>
                        </div>
                        <div class="search-box-wrap">
                            <svg class="search-box-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <input type="text" id="coaSearchInput" class="search-box-input" placeholder="Cari akun atau kode..." oninput="searchCOA(this.value)">
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="data-table" id="coaTable">
                        <thead>
                            <tr>
                                <th style="width: 32%;">Akun (Kode &amp; Nama)</th>
                                <th style="width: 14%;">Kategori</th>
                                <th style="text-align: right; width: 14%;">Total Debit</th>
                                <th style="text-align: right; width: 14%;">Total Kredit</th>
                                <th style="text-align: right; width: 16%;">Saldo Berjalan</th>
                                <th style="text-align: right; width: 10%;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $lastCat = null;
                            $catTitles = [
                                'asset' => '1000 • AKTIVA & KAS (ASET LANCAR)',
                                'liability' => '2000 • KEWAJIBAN & HUTANG USAHA',
                                'equity' => '3000 • EKUITAS & MODAL PEMILIK',
                                'revenue' => '4000 • PENDAPATAN PENJUALAN',
                                'expense' => '5000 • BEBAN OPERASIONAL USAHA'
                            ];
                            foreach ($accounts as $acc): 
                                $cat = $acc['category'];
                                $catLabel = [
                                    'asset' => 'Aktiva (Aset)',
                                    'liability' => 'Kewajiban',
                                    'equity' => 'Ekuitas',
                                    'revenue' => 'Pendapatan',
                                    'expense' => 'Beban Operasional'
                                ][$cat] ?? $cat;

                                if ($lastCat !== $cat):
                                    $lastCat = $cat;
                            ?>
                                <tr class="category-divider-row" data-cat-divider="<?php echo $cat; ?>">
                                    <td colspan="6">
                                        <span style="display:inline-flex; align-items:center; gap:6px;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="3"></circle></svg>
                                            <?php echo $catTitles[$cat] ?? strtoupper($cat); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endif; ?>
                                <tr class="account-row" data-category="<?php echo $cat; ?>" data-search="<?php echo strtolower($acc['code'] . ' ' . $acc['name']); ?>">
                                    <td>
                                        <div style="display:flex; align-items:center;">
                                            <span class="account-code-badge"><?php echo htmlspecialchars($acc['code']); ?></span>
                                            <div>
                                                <span style="font-weight: 700; color: var(--text-heading);"><?php echo htmlspecialchars($acc['name']); ?></span>
                                                <?php if (!empty($acc['description'])): ?>
                                                    <span style="font-size: 0.72rem; color: var(--text-muted); display: block; margin-top: 1px;"><?php echo htmlspecialchars($acc['description']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="cat-badge cat-<?php echo $cat; ?>">
                                            <?php echo $catLabel; ?>
                                        </span>
                                    </td>
                                    <td class="amount-col">
                                        <?php if ($acc['total_debit'] > 0): ?>
                                            Rp <?php echo number_format($acc['total_debit'], 0, ',', '.'); ?>
                                        <?php else: ?>
                                            <span class="amount-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="amount-col">
                                        <?php if ($acc['total_credit'] > 0): ?>
                                            Rp <?php echo number_format($acc['total_credit'], 0, ',', '.'); ?>
                                        <?php else: ?>
                                            <span class="amount-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="amount-col">
                                        <strong style="color: <?php echo $acc['balance'] >= 0 ? '#15803D' : '#DC2626'; ?>;">
                                            Rp <?php echo number_format($acc['balance'], 0, ',', '.'); ?>
                                        </strong>
                                    </td>
                                    <td style="text-align: right;">
                                        <a href="?tab=buku-besar&ledger_account=<?php echo $acc['id']; ?>" class="btn-ledger-link" title="Buka Buku Besar Akun">
                                            <span>Buku Besar</span>
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($activeTab === 'jurnal'): ?>
            <!-- TAB 2: JURNAL UMUM (GENERAL JOURNAL) -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Jurnal Umum Transaksi (Double-Entry Ledger)</h3>
                    <div style="display:flex; gap: 8px;">
                        <a href="?tab=jurnal" class="btn-action-sm <?php echo empty($refFilter) ? 'btn-bake' : ''; ?>" style="text-decoration:none;">Semua</a>
                        <a href="?tab=jurnal&ref_filter=sales_order" class="btn-action-sm <?php echo $refFilter === 'sales_order' ? 'btn-bake' : ''; ?>" style="text-decoration:none;">Penjualan</a>
                        <a href="?tab=jurnal&ref_filter=purchase_order" class="btn-action-sm <?php echo $refFilter === 'purchase_order' ? 'btn-bake' : ''; ?>" style="text-decoration:none;">Pengadaan</a>
                        <a href="?tab=jurnal&ref_filter=production" class="btn-action-sm <?php echo $refFilter === 'production' ? 'btn-bake' : ''; ?>" style="text-decoration:none;">Produksi</a>
                        <a href="?tab=jurnal&ref_filter=expense" class="btn-action-sm <?php echo $refFilter === 'expense' ? 'btn-bake' : ''; ?>" style="text-decoration:none;">Beban Operasional</a>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>No. Jurnal</th>
                                <th>Tanggal</th>
                                <th>Keterangan Transaksi</th>
                                <th>Akun Debit &amp; Kredit</th>
                                <th style="text-align: right;">Debit (Rp)</th>
                                <th style="text-align: right;">Kredit (Rp)</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($journalEntries)): ?>
                                <tr>
                                    <td colspan="7" style="text-align:center; padding: 30px; color: var(--text-muted);">Tidak ada transaksi jurnal pada filter ini.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($journalEntries as $je): 
                                    $lines = $journalLinesGrouped[$je['id']] ?? [];
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($je['entry_number']); ?></strong>
                                            <div style="font-size: 0.75em; color: var(--text-muted);"><?php echo htmlspecialchars($je['reference_no'] ?? '-'); ?></div>
                                        </td>
                                        <td><?php echo date('d M Y', strtotime($je['entry_date'])); ?></td>
                                        <td>
                                            <div style="font-weight: 700; color: var(--text-dark);"><?php echo htmlspecialchars($je['description']); ?></div>
                                            <div style="font-size: 0.75em; color: var(--text-muted);">Operator: <?php echo htmlspecialchars($je['created_by']); ?></div>
                                        </td>
                                        <td colspan="3" style="padding: 0;">
                                            <table style="width: 100%; border-collapse: collapse;">
                                                <?php foreach ($lines as $ln): ?>
                                                    <tr style="border-bottom: 1px dashed #EDE6DD;">
                                                        <td style="padding: 6px 12px; width: 45%; <?php echo $ln['credit'] > 0 ? 'padding-left: 28px;' : ''; ?>">
                                                            <span style="font-weight: 600; color: <?php echo $ln['credit'] > 0 ? '#7A6E65' : '#2A1B18'; ?>;">
                                                                <?php echo htmlspecialchars($ln['account_code']); ?> - <?php echo htmlspecialchars($ln['account_name']); ?>
                                                            </span>
                                                        </td>
                                                        <td style="padding: 6px 12px; text-align: right; width: 27%;">
                                                            <?php echo $ln['debit'] > 0 ? number_format($ln['debit'], 0, ',', '.') : '-'; ?>
                                                        </td>
                                                        <td style="padding: 6px 12px; text-align: right; width: 28%;">
                                                            <?php echo $ln['credit'] > 0 ? number_format($ln['credit'], 0, ',', '.') : '-'; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </table>
                                        </td>
                                        <td><span class="badge-status badge-safe">Posted</span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($activeTab === 'buku-besar'): ?>
            <!-- TAB 3: BUKU BESAR (LEDGER PER AKUN) -->
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Buku Besar Akun: <?php echo htmlspecialchars($selectedLedgerAcc['code'] . ' - ' . $selectedLedgerAcc['name']); ?></h3>
                        <span style="font-size: 0.85em; color: var(--text-muted);"><?php echo htmlspecialchars($selectedLedgerAcc['description']); ?></span>
                    </div>
                    <div>
                        <form method="GET" style="display:flex; gap: 8px;">
                            <input type="hidden" name="tab" value="buku-besar">
                            <select name="ledger_account" class="form-control" style="width: auto; padding: 6px 12px;" onchange="this.form.submit()">
                                <?php foreach ($accounts as $a): ?>
                                    <option value="<?php echo $a['id']; ?>" <?php echo $a['id'] == $selectedLedgerAccId ? 'selected' : ''; ?>>
                                        <?php echo $a['code']; ?> - <?php echo htmlspecialchars($a['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>No. Jurnal</th>
                                <th>Keterangan Transaksi</th>
                                <th>Memo / Referensi</th>
                                <th style="text-align: right;">Debit (Rp)</th>
                                <th style="text-align: right;">Kredit (Rp)</th>
                                <th style="text-align: right;">Saldo Kumulatif</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($ledgerRows)): ?>
                                <tr>
                                    <td colspan="7" style="text-align:center; padding: 30px; color: var(--text-muted);">Belum ada pergerakan transaksi pada akun ini.</td>
                                </tr>
                            <?php else: 
                                $running = 0.00;
                                foreach ($ledgerRows as $lr):
                                    $d = (float)$lr['debit'];
                                    $c = (float)$lr['credit'];
                                    if ($selectedLedgerAcc['normal_balance'] === 'debit') {
                                        $running += ($d - $c);
                                    } else {
                                        $running += ($c - $d);
                                    }
                            ?>
                                <tr>
                                    <td><?php echo date('d M Y', strtotime($lr['entry_date'])); ?></td>
                                    <td><strong><?php echo htmlspecialchars($lr['entry_number']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($lr['description']); ?></td>
                                    <td><span style="font-size: 0.82em; color: var(--text-muted);"><?php echo htmlspecialchars($lr['memo'] ?: $lr['reference_no']); ?></span></td>
                                    <td style="text-align: right;"><?php echo $d > 0 ? number_format($d, 0, ',', '.') : '-'; ?></td>
                                    <td style="text-align: right;"><?php echo $c > 0 ? number_format($c, 0, ',', '.') : '-'; ?></td>
                                    <td style="text-align: right; font-weight: 700; color: <?php echo $running >= 0 ? '#166534' : '#DC2626'; ?>;">
                                        Rp <?php echo number_format($running, 0, ',', '.'); ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($activeTab === 'laba-rugi'): ?>
            <!-- TAB 4: LAPORAN LABA RUGI PENUH (INCOME STATEMENT) -->
            <div class="card" style="max-width: 800px; margin: 0 auto 30px auto;">
                <div class="card-header" style="text-align: center; display:block;">
                    <h2 style="margin: 0; font-family:'Playfair Display', serif; color: var(--brand-primary);">DONAT OYAN</h2>
                    <h4 style="margin: 4px 0 0 0; color: var(--text-dark);">LAPORAN LABA RUGI OPERASIONAL</h4>
                    <span style="font-size: 0.82em; color: var(--text-muted);">Periode Berjalan Tahun <?php echo date('Y'); ?></span>
                </div>
                <div>
                    <!-- Pendapatan -->
                    <div class="statement-row header">1. PENDAPATAN USAHA (REVENUE)</div>
                    <div class="statement-row">
                        <span>4110 - Pendapatan Penjualan Donat</span>
                        <strong>Rp <?php echo number_format($accounts[array_search('4110', array_column($accounts, 'code'))]['balance'] ?? 0, 0, ',', '.'); ?></strong>
                    </div>
                    <div class="statement-row">
                        <span>4120 - Pendapatan Ongkos Kirim (Delivery)</span>
                        <strong>Rp <?php echo number_format($accounts[array_search('4120', array_column($accounts, 'code'))]['balance'] ?? 0, 0, ',', '.'); ?></strong>
                    </div>
                    <div class="statement-row total" style="background:#FAF7F2;">
                        <span>TOTAL PENDAPATAN BERSIH</span>
                        <span>Rp <?php echo number_format($totalRevenue, 0, ',', '.'); ?></span>
                    </div>

                    <!-- HPP -->
                    <div class="statement-row header" style="margin-top: 10px;">2. HARGA POKOK PENJUALAN (COGS)</div>
                    <?php 
                        $hppAcc = $accounts[array_search('5110', array_column($accounts, 'code'))] ?? null;
                        $hppAmount = $hppAcc ? $hppAcc['balance'] : 0;
                        $grossProfit = $totalRevenue - $hppAmount;
                    ?>
                    <div class="statement-row">
                        <span>5110 - Biaya Bahan Baku Donat Terjual (HPP)</span>
                        <strong style="color: #DC2626;">(Rp <?php echo number_format($hppAmount, 0, ',', '.'); ?>)</strong>
                    </div>
                    <div class="statement-row total" style="background: #F0FDF4; color: #166534;">
                        <span>LABA KOTOR (GROSS PROFIT)</span>
                        <span>Rp <?php echo number_format($grossProfit, 0, ',', '.'); ?></span>
                    </div>

                    <!-- Beban Operasional -->
                    <div class="statement-row header" style="margin-top: 10px;">3. BEBAN OPERASIONAL TOKO</div>
                    <?php 
                        $totalOpExpenses = 0.00;
                        foreach ($accounts as $a):
                            if ($a['category'] === 'expense' && $a['code'] !== '5110'):
                                $totalOpExpenses += $a['balance'];
                    ?>
                        <div class="statement-row">
                            <span><?php echo $a['code']; ?> - <?php echo htmlspecialchars($a['name']); ?></span>
                            <span>Rp <?php echo number_format($a['balance'], 0, ',', '.'); ?></span>
                        </div>
                    <?php endif; endforeach; ?>
                    <div class="statement-row total" style="background:#FAF7F2;">
                        <span>TOTAL BEBAN OPERASIONAL</span>
                        <span style="color: #DC2626;">(Rp <?php echo number_format($totalOpExpenses, 0, ',', '.'); ?>)</span>
                    </div>

                    <!-- Laba Bersih -->
                    <div class="statement-row total" style="background: var(--brand-accent); font-size: 1.2em; border-top: 3px double var(--brand-primary); margin-top: 15px;">
                        <span>LABA BERSIH BERJALAN (NET PROFIT)</span>
                        <span style="color: <?php echo $netProfit >= 0 ? '#166534' : '#DC2626'; ?>;">
                            Rp <?php echo number_format($netProfit, 0, ',', '.'); ?>
                        </span>
                    </div>
                </div>
            </div>

        <?php elseif ($activeTab === 'neraca'): ?>
            <!-- TAB 5: NERACA KEUANGAN (BALANCE SHEET) -->
            <div class="card" style="max-width: 900px; margin: 0 auto 30px auto;">
                <div class="card-header" style="text-align: center; display:block;">
                    <h2 style="margin: 0; font-family:'Playfair Display', serif; color: var(--brand-primary);">DONAT OYAN</h2>
                    <h4 style="margin: 4px 0 0 0; color: var(--text-dark);">NERACA KEUANGAN (BALANCE SHEET)</h4>
                    <span style="font-size: 0.82em; color: var(--text-muted);">Per <?php echo date('d F Y'); ?> (Dalam Rupiah)</span>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0;">
                    <!-- Sisi Kiri: AKTIVA (ASET) -->
                    <div style="border-right: 1px solid var(--border-subtle);">
                        <div class="statement-row header">AKTIVA (ASET)</div>
                        <?php foreach ($accounts as $a): if ($a['category'] === 'asset'): ?>
                            <div class="statement-row">
                                <span><?php echo $a['code']; ?> - <?php echo htmlspecialchars($a['name']); ?></span>
                                <strong>Rp <?php echo number_format($a['balance'], 0, ',', '.'); ?></strong>
                            </div>
                        <?php endif; endforeach; ?>
                        <div class="statement-row total" style="background: #F0FDF4; color: #166534; margin-top: auto;">
                            <span>TOTAL AKTIVA</span>
                            <span>Rp <?php echo number_format($totalAssets, 0, ',', '.'); ?></span>
                        </div>
                    </div>

                    <!-- Sisi Kanan: PASIVA (KEWAJIBAN & EKUITAS) -->
                    <div>
                        <div class="statement-row header">KEWAJIBAN (LIABILITAS)</div>
                        <?php foreach ($accounts as $a): if ($a['category'] === 'liability'): ?>
                            <div class="statement-row">
                                <span><?php echo $a['code']; ?> - <?php echo htmlspecialchars($a['name']); ?></span>
                                <strong>Rp <?php echo number_format($a['balance'], 0, ',', '.'); ?></strong>
                            </div>
                        <?php endif; endforeach; ?>
                        <div class="statement-row" style="background:#FAF7F2; font-weight:700;">
                            <span>Total Kewajiban</span>
                            <span>Rp <?php echo number_format($totalLiabilities, 0, ',', '.'); ?></span>
                        </div>

                        <div class="statement-row header" style="margin-top: 10px;">EKUITAS (MODAL)</div>
                        <?php foreach ($accounts as $a): if ($a['category'] === 'equity'): ?>
                            <div class="statement-row">
                                <span><?php echo $a['code']; ?> - <?php echo htmlspecialchars($a['name']); ?></span>
                                <strong>Rp <?php echo number_format($a['balance'], 0, ',', '.'); ?></strong>
                            </div>
                        <?php endif; endforeach; ?>
                        <div class="statement-row">
                            <span>Laba Bersih Tahun Berjalan</span>
                            <strong style="color: <?php echo $netProfit >= 0 ? '#166534' : '#DC2626'; ?>;">
                                Rp <?php echo number_format($netProfit, 0, ',', '.'); ?>
                            </strong>
                        </div>
                        <div class="statement-row" style="background:#FAF7F2; font-weight:700;">
                            <span>Total Ekuitas</span>
                            <span>Rp <?php echo number_format($totalEquityWithProfit, 0, ',', '.'); ?></span>
                        </div>

                        <div class="statement-row total" style="background: #FAF0E6; color: var(--brand-primary); margin-top: auto;">
                            <span>TOTAL PASIVA</span>
                            <span>Rp <?php echo number_format($totalLiabilities + $totalEquityWithProfit, 0, ',', '.'); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Balance Check Footer -->
                <div style="padding: 16px 24px; background: #FAF7F2; border-top: 1px solid var(--border-subtle); display:flex; justify-content:space-between; align-items:center;">
                    <span style="font-size: 0.88em; font-weight: 700;">Status Keseimbangan Akuntansi:</span>
                    <?php if ($isBalanced): ?>
                        <span class="badge-status badge-safe" style="font-size: 0.88em; padding: 6px 14px;">
                            ✓ NERACA SEIMBANG (BALANCE) — Aktiva = Pasiva
                        </span>
                    <?php else: ?>
                        <span class="badge-status badge-danger" style="font-size: 0.88em; padding: 6px 14px;">
                            ⚠️ SELISIH: Rp <?php echo number_format(abs($totalAssets - ($totalLiabilities + $totalEquityWithProfit)), 0, ',', '.'); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

    </main>

    <!-- ======================================================== -->
    <!-- MODAL: INPUT JURNAL MANUAL / BIAYA OPERASIONAL           -->
    <!-- ======================================================== -->
    <div class="modal-backdrop" id="manualJournalModal">
        <div class="modal-card">
            <div class="modal-header">
                <div>
                    <h3 style="margin:0; font-size: 1.2em; color: var(--brand-primary);">Catat Beban / Jurnal Manual</h3>
                    <p style="margin: 4px 0 0 0; font-size: 0.8em; color: var(--text-muted);">Pencatatan biaya listrik, sewa, gaji, atau penyesuaian modal kas</p>
                </div>
                <button type="button" onclick="closeJournalModal()" style="border:none; background:none; font-size: 1.5em; cursor:pointer;">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="create_manual_journal">

                <div class="modal-body">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                        <div class="form-group">
                            <label class="form-label">Tanggal Transaksi *</label>
                            <input type="date" name="entry_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nominal (Rp) *</label>
                            <input type="number" name="amount" class="form-control" placeholder="Contoh: 500000" min="1" step="1000" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Deskripsi Transaksi *</label>
                        <input type="text" name="description" class="form-control" placeholder="Contoh: Pembayaran Listrik &amp; Gas Dapur Donat" required>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                        <div class="form-group">
                            <label class="form-label">Akun Debit (Tujuan Biaya/Aset) *</label>
                            <select name="debit_account" class="form-control" required>
                                <option value="">-- Pilih Akun Debit --</option>
                                <optgroup label="Beban Operasional">
                                    <?php foreach ($accounts as $a): if ($a['category'] === 'expense'): ?>
                                        <option value="<?php echo $a['code']; ?>"><?php echo $a['code']; ?> - <?php echo htmlspecialchars($a['name']); ?></option>
                                    <?php endif; endforeach; ?>
                                </optgroup>
                                <optgroup label="Aset Lancar">
                                    <?php foreach ($accounts as $a): if ($a['category'] === 'asset'): ?>
                                        <option value="<?php echo $a['code']; ?>"><?php echo $a['code']; ?> - <?php echo htmlspecialchars($a['name']); ?></option>
                                    <?php endif; endforeach; ?>
                                </optgroup>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Akun Kredit (Sumber Kas/Bank) *</label>
                            <select name="credit_account" class="form-control" required>
                                <option value="">-- Pilih Akun Kredit --</option>
                                <optgroup label="Sumber Dana / Kas">
                                    <option value="1110" selected>1110 - Kas Toko / Kasir Tunai</option>
                                </optgroup>
                                <optgroup label="Kewajiban / Hutang">
                                    <?php foreach ($accounts as $a): if ($a['category'] === 'liability'): ?>
                                        <option value="<?php echo $a['code']; ?>"><?php echo $a['code']; ?> - <?php echo htmlspecialchars($a['name']); ?></option>
                                    <?php endif; endforeach; ?>
                                </optgroup>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Catatan Tambahan / Memo</label>
                        <input type="text" name="memo" class="form-control" placeholder="Nomor bukti pembayaran / kuitansi">
                    </div>
                </div>
                <div style="padding: 16px 24px; border-top: 1px solid var(--border-subtle); display:flex; justify-content:flex-end; gap: 10px; background:#FAF7F2;">
                    <button type="button" onclick="closeJournalModal()" class="btn-action-sm" style="background:#E2E8F0; color:#334155;">Batal</button>
                    <button type="submit" class="btn-action-primary">Bukukan Jurnal Transaksi</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openJournalModal() {
            document.getElementById('manualJournalModal').style.display = 'flex';
        }
        function closeJournalModal() {
            document.getElementById('manualJournalModal').style.display = 'none';
        }

        // Interactive COA Category Filtering
        function filterCOACategory(category, btn) {
            document.querySelectorAll('.filter-chip').forEach(function(b) {
                b.classList.remove('active');
            });
            if (btn) btn.classList.add('active');

            var searchInput = document.getElementById('coaSearchInput');
            if (searchInput) searchInput.value = '';

            var rows = document.querySelectorAll('.account-row');
            var dividers = document.querySelectorAll('.category-divider-row');

            rows.forEach(function(r) {
                if (category === 'all' || r.getAttribute('data-category') === category) {
                    r.style.display = '';
                } else {
                    r.style.display = 'none';
                }
            });

            dividers.forEach(function(d) {
                if (category === 'all') {
                    d.style.display = '';
                } else {
                    d.style.display = 'none';
                }
            });
        }

        // Interactive COA Real-time Search
        function searchCOA(query) {
            query = (query || '').toLowerCase().trim();
            var rows = document.querySelectorAll('.account-row');
            var dividers = document.querySelectorAll('.category-divider-row');

            if (!query) {
                // Restore according to currently active filter chip
                var activeChip = document.querySelector('.filter-chip.active');
                var currentCat = 'all';
                if (activeChip) {
                    var onclickText = activeChip.getAttribute('onclick') || '';
                    var match = onclickText.match(/filterCOACategory\('([^']+)'/);
                    if (match) currentCat = match[1];
                }
                rows.forEach(function(r) {
                    if (currentCat === 'all' || r.getAttribute('data-category') === currentCat) {
                        r.style.display = '';
                    } else {
                        r.style.display = 'none';
                    }
                });
                dividers.forEach(function(d) {
                    d.style.display = (currentCat === 'all') ? '' : 'none';
                });
                return;
            }

            dividers.forEach(function(d) { d.style.display = 'none'; });
            rows.forEach(function(r) {
                var str = (r.getAttribute('data-search') || '').toLowerCase();
                if (str.indexOf(query) !== -1) {
                    r.style.display = '';
                } else {
                    r.style.display = 'none';
                }
            });
        }
    </script>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>
</body>
</html>
