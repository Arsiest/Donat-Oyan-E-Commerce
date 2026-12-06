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

// Filter parameters from GET
$startDate = trim($_GET['start_date'] ?? '');
$endDate = trim($_GET['end_date'] ?? '');
$filterStatus = trim($_GET['status'] ?? 'all');

// Build query dynamically based on active filters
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
if (!empty($filterStatus) && $filterStatus !== 'all') {
    if ($filterStatus === 'processing') {
        $whereClauses[] = "o.status IN ('pending', 'processing')";
    } elseif ($filterStatus === 'delivered') {
        $whereClauses[] = "o.status IN ('delivered', 'completed')";
    } elseif ($filterStatus === 'cancelled') {
        $whereClauses[] = "o.status = 'cancelled'";
    }
}

$whereSQL = '';
if (!empty($whereClauses)) {
    $whereSQL = 'WHERE ' . implode(' AND ', $whereClauses);
}

$sql = "SELECT o.*, u.full_name, u.email, u.phone,
        COALESCE(SUM(oi.quantity), 1) as total_qty,
        GROUP_CONCAT(CONCAT(p.name, ' (x', oi.quantity, ')') SEPARATOR ', ') as items_summary
        FROM orders o
        LEFT JOIN users u ON o.user_id = u.id
        LEFT JOIN order_items oi ON o.id = oi.order_id
        LEFT JOIN products p ON oi.product_id = p.id
        {$whereSQL}
        GROUP BY o.id
        ORDER BY o.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate summary totals
$totalOrders = count($orders);
$totalQty = 0;
$totalRevenue = 0;

foreach ($orders as $ord) {
    if ($filterStatus === 'cancelled' || $ord['status'] !== 'cancelled') {
        $totalQty += (int)$ord['total_qty'];
        $totalRevenue += (float)$ord['total_amount'];
    }
}

// Indonesian month mapping
$blnIndo = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

// Format period label
$periodeText = 'Semua Periode';
if (!empty($startDate) && !empty($endDate)) {
    $sTime = strtotime($startDate);
    $eTime = strtotime($endDate);
    $periodeText = date('d', $sTime) . ' ' . $blnIndo[(int)date('m', $sTime)] . ' ' . date('Y', $sTime) . ' - ' . date('d', $eTime) . ' ' . $blnIndo[(int)date('m', $eTime)] . ' ' . date('Y', $eTime);
} elseif (!empty($startDate)) {
    $sTime = strtotime($startDate);
    $periodeText = 'Mulai ' . date('d', $sTime) . ' ' . $blnIndo[(int)date('m', $sTime)] . ' ' . date('Y', $sTime);
} elseif (!empty($endDate)) {
    $eTime = strtotime($endDate);
    $periodeText = 'Sampai ' . date('d', $eTime) . ' ' . $blnIndo[(int)date('m', $eTime)] . ' ' . date('Y', $eTime);
}

// Current print timestamp
$now = time();
$waktuCetak = date('d', $now) . ' ' . $blnIndo[(int)date('m', $now)] . ' ' . date('Y', $now) . ' ' . date('H:i', $now) . ' WIB';

// Status label translation
$statusName = 'Semua Status';
if ($filterStatus === 'processing') $statusName = 'Status: Diproses (Pending / Processing)';
elseif ($filterStatus === 'delivered') $statusName = 'Status: Selesai (Delivered)';
elseif ($filterStatus === 'cancelled') $statusName = 'Status: Dibatalkan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Detail Pesanan - Donat Oyan</title>
    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Poppins', Arial, sans-serif;
            color: #1A202C;
        }

        body {
            background-color: #F8FAFC;
            padding: 30px 20px;
            font-size: 12px;
            line-height: 1.4;
        }

        /* --- SCREEN ACTION BAR (NOT PRINTED) --- */
        .screen-toolbar {
            max-width: 1050px;
            margin: 0 auto 20px auto;
            background: #FFFFFF;
            padding: 14px 24px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #E2E8F0;
        }

        .toolbar-info {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 13px;
        }

        .badge-info {
            background: #EFF6FF;
            color: #1D4ED8;
            padding: 4px 12px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 12px;
        }

        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 18px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            text-decoration: none;
            transition: all 0.2s ease;
            font-family: inherit;
        }

        .btn-print-primary {
            background: #1E293B;
            color: #FFFFFF;
            box-shadow: 0 2px 8px rgba(30, 41, 59, 0.2);
        }
        .btn-print-primary:hover {
            background: #0F172A;
            transform: translateY(-1px);
        }

        .btn-close-secondary {
            background: #F1F5F9;
            color: #475569;
            border: 1px solid #CBD5E1;
        }
        .btn-close-secondary:hover {
            background: #E2E8F0;
            color: #0F172A;
        }

        /* --- PRINT SHEET / DOCUMENT CONTAINER (A4) --- */
        .print-sheet {
            max-width: 1050px;
            margin: 0 auto;
            background: #FFFFFF;
            padding: 40px 45px;
            border-radius: 12px;
            box-shadow: 0 4px 25px rgba(0, 0, 0, 0.06);
            border: 1px solid #E2E8F0;
        }

        /* 1. Header Laporan */
        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding-bottom: 20px;
            border-bottom: 2px solid #1E293B;
            margin-bottom: 20px;
        }

        .header-brand {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .brand-title {
            font-size: 24px;
            font-weight: 800;
            color: #1E293B;
            letter-spacing: -0.5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .brand-subtitle {
            font-size: 11px;
            color: #64748B;
        }

        .report-meta {
            text-align: right;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .report-doc-title {
            font-size: 18px;
            font-weight: 800;
            color: #1E293B;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .meta-item {
            font-size: 11px;
            color: #475569;
        }

        .meta-item strong {
            color: #1E293B;
        }

        /* Filter Summary Bar */
        .filter-status-banner {
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 6px;
            padding: 8px 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            font-size: 11px;
            color: #475569;
        }

        /* 2. Main Data Table */
        .report-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
            margin-bottom: 25px;
        }

        .report-table th {
            background-color: #F1F5F9;
            color: #1E293B;
            font-weight: 700;
            text-align: left;
            padding: 10px 10px;
            border-top: 1.5px solid #CBD5E1;
            border-bottom: 1.5px solid #CBD5E1;
            text-transform: uppercase;
            font-size: 10px;
            letter-spacing: 0.5px;
        }

        .report-table td {
            padding: 10px 10px;
            border-bottom: 1px solid #E2E8F0;
            vertical-align: top;
            color: #334155;
        }

        .report-table tbody tr:nth-child(even) td {
            background-color: #FAFAFA;
        }

        .col-no { width: 35px; text-align: center; }
        .col-date { width: 115px; }
        .col-id { width: 85px; font-weight: 700; color: #0F172A; }
        .col-customer { width: 130px; font-weight: 600; color: #0F172A; }
        .col-items { }
        .col-payment { width: 115px; }
        .col-qty { width: 65px; text-align: center; font-weight: 600; }
        .col-total { width: 100px; text-align: right; font-weight: 700; color: #0F172A; }
        .col-status { width: 85px; text-align: center; }

        .items-detail-list {
            line-height: 1.4;
            color: #334155;
        }

        .status-tag {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 700;
            border: 1px solid transparent;
        }

        .tag-selesai { background: #DEF7EC; color: #03543F; border-color: #BCF0DA; }
        .tag-diproses { background: #FEF3C7; color: #92400E; border-color: #FDE68A; }
        .tag-dibatalkan { background: #FDE8E8; color: #9B1C1C; border-color: #FBD5D5; }
        .tag-menunggu { background: #FFEDD5; color: #9A3412; border-color: #FED7AA; }

        .pay-tag {
            font-size: 9.5px;
            color: #64748B;
            display: block;
            margin-top: 2px;
        }

        /* 3. Footer / Summary Section */
        .report-footer-grid {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-top: 15px;
            page-break-inside: avoid;
        }

        .signature-box {
            display: flex;
            gap: 50px;
            margin-top: 10px;
        }

        .sig-block {
            text-align: center;
            width: 160px;
        }

        .sig-role {
            font-size: 11px;
            color: #64748B;
            margin-bottom: 60px;
        }

        .sig-name {
            font-size: 11px;
            font-weight: 700;
            color: #1E293B;
            border-top: 1px solid #64748B;
            padding-top: 4px;
        }

        /* Summary Box (Kanan Bawah) */
        .summary-card {
            width: 320px;
            border: 1.5px solid #CBD5E1;
            border-radius: 8px;
            overflow: hidden;
            background: #FFFFFF;
        }

        .summary-card-header {
            background: #F1F5F9;
            padding: 8px 14px;
            font-weight: 700;
            font-size: 11px;
            color: #1E293B;
            border-bottom: 1px solid #CBD5E1;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 14px;
            font-size: 11px;
            border-bottom: 1px solid #F1F5F9;
        }

        .summary-row:last-child {
            border-bottom: none;
            background: #F8FAFC;
            font-size: 13px;
            font-weight: 800;
            color: #0F172A;
            border-top: 1.5px solid #CBD5E1;
            padding: 10px 14px;
        }

        .summary-label {
            color: #475569;
        }

        .summary-val {
            font-weight: 700;
            color: #1E293B;
        }

        .summary-grand-total {
            color: #0F172A;
        }

        /* Print Page Break Rules */
        @media print {
            body {
                background-color: #FFFFFF !important;
                padding: 0 !important;
                font-size: 10.5px !important;
            }

            .no-print {
                display: none !important;
            }

            .print-sheet {
                max-width: 100% !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
                box-shadow: none !important;
                border-radius: 0 !important;
            }

            .report-table th {
                background-color: #E2E8F0 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .report-table tbody tr:nth-child(even) td {
                background-color: #F8FAFC !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .status-tag {
                border: 1px solid #94A3B8 !important;
                background: transparent !important;
                color: #0F172A !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            tr {
                page-break-inside: avoid !important;
            }

            thead {
                display: table-header-group !important;
            }

            @page {
                size: A4 portrait;
                margin: 12mm 10mm 15mm 10mm;
            }
        }
    </style>
</head>
<body>

    <!-- SCREEN-ONLY ACTION TOOLBAR -->
    <div class="screen-toolbar no-print">
        <div class="toolbar-info">
            <span style="display:inline-flex; align-items:center;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg></span>
            <div>
                <strong>Pratinjau Cetak Laporan Penjualan</strong>
                <div style="color: #64748B; font-size: 11px;">Format dioptimalkan otomatis untuk kertas A4 (Landscape/Portrait) & PDF</div>
            </div>
            <span class="badge-info"><?php echo $totalOrders; ?> Data Pesanan Ditemukan</span>
        </div>

        <div class="toolbar-actions">
            <button type="button" class="btn-action btn-print-primary" onclick="window.print()">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg> Cetak Sekarang (Print / PDF)
            </button>
            <a href="kelola-pesanan.php" class="btn-action btn-close-secondary" onclick="window.close();">
                <span>&larr;</span> Kembali
            </a>
        </div>
    </div>

    <!-- MAIN A4 PRINT SHEET -->
    <div class="print-sheet">
        
        <!-- 1. HEADER LAPORAN -->
        <header class="report-header">
            <div class="header-brand">
                <div class="brand-title" style="display: flex; align-items: center; gap: 10px;">
                    <img src="../assets/images/logo_cropped.png" alt="Donat Oyan" style="height: 38px; width: auto; object-fit: contain;">
                    <span>Donat Oyan</span>
                </div>
                <div class="brand-subtitle">
                    Artisan Fresh Donut &amp; Beverage Shop<br>
                    Jl. Kebahagiaan Manis No. 88, Jakarta Selatan &bull; Telp: +62 812-3456-7890<br>
                    Website: donutoyan.com &bull; Email: order@donutoyan.com
                </div>
            </div>

            <div class="report-meta">
                <div class="report-doc-title">Laporan Detail Pesanan</div>
                <div class="meta-item">Periode: <strong><?php echo htmlspecialchars($periodeText); ?></strong></div>
                <div class="meta-item">Waktu Dicetak: <strong><?php echo $waktuCetak; ?></strong></div>
                <div class="meta-item">Operator: <strong>Administrator Donat Oyan</strong></div>
            </div>
        </header>

        <!-- Banner Info Filter -->
        <div class="filter-status-banner">
            <div>
                <strong>Filter Diterapkan:</strong> <?php echo htmlspecialchars($periodeText); ?> &bull; <?php echo htmlspecialchars($statusName); ?>
            </div>
            <div>
                Total Rekap: <strong><?php echo $totalOrders; ?> Pesanan</strong> | <strong><?php echo $totalQty; ?> Pcs Donat &amp; Minuman</strong>
            </div>
        </div>

        <!-- 2. TABEL DATA UTAMA -->
        <table class="report-table">
            <thead>
                <tr>
                    <th class="col-no">No.</th>
                    <th class="col-date">Waktu &amp; Tanggal</th>
                    <th class="col-id">ID Pesanan</th>
                    <th class="col-customer">Nama Pelanggan</th>
                    <th class="col-items">Detail Item (Varian &amp; Qty)</th>
                    <th class="col-payment">Pembayaran</th>
                    <th class="col-qty">Total Qty</th>
                    <th class="col-total">Total (Rp)</th>
                    <th class="col-status">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 40px; color: #64748B;">
                            Tidak ada data pesanan yang sesuai dengan filter periode atau status ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php 
                        foreach ($orders as $index => $ord): 
                            $orderTime = strtotime($ord['created_at']);
                            $tglFmt = date('d', $orderTime) . ' ' . substr($blnIndo[(int)date('m', $orderTime)], 0, 3) . ' ' . date('Y, H:i', $orderTime);
                            
                            $st = strtolower($ord['status']);
                            $stClass = 'tag-menunggu';
                            $stLabel = 'Menunggu';
                            if ($st === 'delivered' || $st === 'completed') {
                                $stClass = 'tag-selesai';
                                $stLabel = 'Selesai';
                            } elseif ($st === 'processing') {
                                $stClass = 'tag-diproses';
                                $stLabel = 'Diproses';
                            } elseif ($st === 'cancelled') {
                                $stClass = 'tag-dibatalkan';
                                $stLabel = 'Dibatalkan';
                            }

                            $shipMethod = ($ord['shipping_method'] === 'delivery') ? 'Kirim' : 'Ambil';
                            $payStatusText = (strtolower($ord['payment_status'] ?? '') === 'paid') ? 'Lunas' : 'Belum Lunas';
                    ?>
                    <tr>
                        <td class="col-no"><?php echo ($index + 1); ?></td>
                        <td class="col-date"><?php echo $tglFmt; ?></td>
                        <td class="col-id">#ORD-<?php echo sprintf('%03d', $ord['id']); ?></td>
                        <td class="col-customer">
                            <div><?php echo htmlspecialchars($ord['full_name']); ?></div>
                            <div style="font-size: 9.5px; color: #64748B;"><?php echo htmlspecialchars($ord['phone'] ?: '-'); ?></div>
                        </td>
                        <td class="col-items">
                            <div class="items-detail-list">
                                <?php echo htmlspecialchars($ord['items_summary'] ?: 'Menu Donat Oyan'); ?>
                            </div>
                        </td>
                        <td class="col-payment">
                            <strong><?php echo strtoupper(htmlspecialchars($ord['payment_method'])); ?></strong>
                            <span class="pay-tag"><?php echo $shipMethod; ?> &bull; <?php echo $payStatusText; ?></span>
                        </td>
                        <td class="col-qty"><?php echo (int)$ord['total_qty']; ?> Pcs</td>
                        <td class="col-total">Rp <?php echo number_format($ord['total_amount'], 0, ',', '.'); ?></td>
                        <td class="col-status">
                            <span class="status-tag <?php echo $stClass; ?>">
                                <?php echo $stLabel; ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- 3. FOOTER / SUMMARY (KANAN BAWAH) & TANDA TANGAN -->
        <footer class="report-footer-grid">
            
            <!-- Tanda Tangan / Verifikasi Petugas -->
            <div class="signature-box">
                <div class="sig-block">
                    <div class="sig-role">Dicetak Oleh:</div>
                    <div class="sig-name">Administrator Donat Oyan</div>
                </div>
                <div class="sig-block">
                    <div class="sig-role">Penanggung Jawab Toko:</div>
                    <div class="sig-name">( ........................................ )</div>
                </div>
            </div>

            <!-- Rekapitulasi Summary Card (Kanan Bawah) -->
            <div class="summary-card">
                <div class="summary-card-header">Rekapitulasi Laporan</div>
                <div class="summary-row">
                    <span class="summary-label">Total Pesanan Masuk:</span>
                    <span class="summary-val"><?php echo $totalOrders; ?> Transaksi</span>
                </div>
                <div class="summary-row">
                    <span class="summary-label">Total Item Terjual:</span>
                    <span class="summary-val"><?php echo $totalQty; ?> Pcs</span>
                </div>
                <div class="summary-row">
                    <span class="summary-label">Total Omzet Penjualan:</span>
                    <span class="summary-grand-total">Rp <?php echo number_format($totalRevenue, 0, ',', '.'); ?></span>
                </div>
            </div>

        </footer>

    </div>

</body>
</html>
