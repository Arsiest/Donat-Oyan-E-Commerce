<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Authentication check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/config/db.php';

// 2. Validate Order ID parameter
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

if ($order_id <= 0) {
    die("ID Pesanan tidak valid.");
}

// 3. Fetch Order & Customer Details
$stmt = $pdo->prepare("
    SELECT o.*, u.full_name, u.email, u.phone, u.address as user_address 
    FROM orders o 
    JOIN users u ON o.user_id = u.id 
    WHERE o.id = ?
");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    die("Pesanan tidak ditemukan.");
}

// Security Check: Customer can only print their own receipt (unless Admin)
$isAdmin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
if ($order['user_id'] != $_SESSION['user_id'] && !$isAdmin) {
    die("Akses ditolak. Anda tidak memiliki izin untuk melihat struk pesanan ini.");
}

// 4. Fetch Order Items
$stmtItems = $pdo->prepare("
    SELECT oi.*, p.name as product_name 
    FROM order_items oi 
    JOIN products p ON oi.product_id = p.id 
    WHERE oi.order_id = ? 
    ORDER BY oi.id ASC
");
$stmtItems->execute([$order_id]);
$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

// 5. Parse Customer & Shipping Information
$shippingMethod = $order['shipping_method'] ?? 'pickup';
$isDelivery = ($shippingMethod === 'delivery');

if ($isDelivery) {
    $shippingParts = explode('|', $order['shipping_address']);
    if (count($shippingParts) >= 3) {
        $customerName = trim($shippingParts[0]);
        $customerPhone = trim($shippingParts[1]);
        $customerAddress = trim($shippingParts[2]);
    } else {
        $customerName = !empty($order['full_name']) ? $order['full_name'] : 'Pelanggan';
        $customerPhone = !empty($order['phone']) ? $order['phone'] : '-';
        $customerAddress = !empty($order['shipping_address']) ? $order['shipping_address'] : ($order['user_address'] ?? '-');
    }
} else {
    $customerName = !empty($order['full_name']) ? $order['full_name'] : 'Pelanggan';
    $customerPhone = !empty($order['phone']) ? $order['phone'] : '-';
    $customerAddress = 'Ambil Langsung di Toko (Pickup)';
}

// 6. Calculate Subtotal, Shipping, and Final Total
$subtotal = 0;
foreach ($items as $item) {
    $subtotal += (float)$item['price_at_purchase'] * (int)$item['quantity'];
}
$totalAmount = (float)$order['total_amount'];
$discountAmount = (float)($order['discount_amount'] ?? 0);
$shippingCost = max(0, $totalAmount + $discountAmount - $subtotal);

// Format Payment Details
$paymentMethodMap = [
    'cash' => 'Tunai (Cash on Delivery/Store)',
    'qris' => 'QRIS',
    'gopay' => 'GoPay / QRIS',
    'va' => 'Virtual Account',
    'bank_transfer' => 'Transfer Bank'
];
$paymentMethodName = $paymentMethodMap[strtolower($order['payment_method'])] ?? strtoupper($order['payment_method']);

$paymentStatusMap = [
    'paid' => 'LUNAS',
    'unpaid' => 'BELUM LUNAS',
    'failed' => 'GAGAL'
];
$paymentStatusName = $paymentStatusMap[strtolower($order['payment_status'])] ?? strtoupper($order['payment_status']);

$orderStatusMap = [
    'pending' => 'Menunggu Pembayaran',
    'processing' => 'Sedang Diproses',
    'shipped' => 'Sedang Dikirim',
    'delivered' => 'Pesanan Selesai',
    'cancelled' => 'Dibatalkan'
];
$orderStatusName = $orderStatusMap[strtolower($order['status'])] ?? ucfirst($order['status']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Pembelian #ORD-<?php echo sprintf('%03d', $order['id']); ?> - Donat Oyan</title>
    <!-- Google Fonts: Plus Jakarta Sans / Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        /* ========================================================================= */
        /* RESET & BASE STYLING                                                      */
        /* ========================================================================= */
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            background-color: #E5E7EB;
            color: #111827;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            padding: 40px 15px;
        }

        /* ========================================================================= */
        /* SCREEN ACTION BAR (HIDDEN IN PRINT)                                       */
        /* ========================================================================= */
        .screen-action-bar {
            max-width: 800px;
            margin: 0 auto 20px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #FFFFFF;
            padding: 14px 24px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .action-bar-left {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.9em;
            color: #4B5563;
            font-weight: 600;
        }

        .action-bar-buttons {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 18px;
            border-radius: 8px;
            font-size: 0.88em;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s ease;
            border: 1px solid transparent;
            font-family: inherit;
        }

        .btn-print {
            background-color: #111827;
            color: #FFFFFF;
        }

        .btn-print:hover {
            background-color: #374151;
            transform: translateY(-1px);
        }

        .btn-back {
            background-color: #FFFFFF;
            color: #4B5563;
            border-color: #D1D5DB;
        }

        .btn-back:hover {
            background-color: #F9FAFB;
            color: #111827;
        }

        /* ========================================================================= */
        /* RECEIPT SHEET CONTAINER (PRINT-FRIENDLY MONOCHROME DESIGN)                */
        /* ========================================================================= */
        .receipt-sheet {
            max-width: 800px;
            margin: 0 auto;
            background: #FFFFFF;
            padding: 56px 56px 64px 56px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            position: relative;
            min-height: 980px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* --- 1. HEADER SECTION --- */
        .receipt-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 36px;
        }

        .header-company-info {
            max-width: 60%;
        }

        .receipt-main-title {
            font-size: 28px;
            font-weight: 900;
            color: #111827;
            letter-spacing: -0.5px;
            margin-bottom: 8px;
            text-transform: uppercase;
        }

        .company-name {
            font-size: 14px;
            font-weight: 700;
            color: #111827;
            margin-bottom: 2px;
        }

        .company-meta {
            font-size: 13px;
            color: #4B5563;
            line-height: 1.45;
        }

        .header-logo-container {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
        }

        /* Clean Minimalist Geometric Vector Logo Badge */
        .brand-logo-badge {
            width: 88px;
            height: 88px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* --- 2. CUSTOMER & ORDER DETAILS ROW --- */
        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 32px;
            align-items: start;
        }

        .customer-col {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .section-label {
            font-size: 13px;
            font-weight: 700;
            color: #111827;
            margin-bottom: 4px;
            text-transform: capitalize;
        }

        .customer-name {
            font-size: 14px;
            font-weight: 700;
            color: #1F2937;
        }

        .customer-text {
            font-size: 13px;
            color: #4B5563;
            line-height: 1.45;
        }

        .order-col {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            text-align: right;
            gap: 4px;
        }

        .order-meta-line {
            font-size: 13px;
            color: #374151;
        }

        .order-meta-line strong {
            color: #111827;
            font-weight: 700;
        }

        .order-code-badge {
            font-family: inherit;
            font-weight: 800;
            color: #111827;
        }

        /* --- 3. ITEMS TABLE --- */
        .items-table-wrapper {
            width: 100%;
            margin-bottom: 28px;
        }

        .receipt-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .receipt-table th {
            background-color: #F3F4F6;
            color: #111827;
            font-weight: 700;
            padding: 12px 14px;
            border-top: 1px solid #E5E7EB;
            border-bottom: 1px solid #E5E7EB;
            text-transform: capitalize;
        }

        .receipt-table th.col-no {
            width: 50px;
            text-align: center;
        }

        .receipt-table th.col-desc {
            text-align: left;
        }

        .receipt-table th.col-qty {
            width: 90px;
            text-align: center;
        }

        .receipt-table th.col-price {
            width: 130px;
            text-align: right;
        }

        .receipt-table th.col-total {
            width: 130px;
            text-align: right;
        }

        .receipt-table td {
            padding: 13px 14px;
            border-bottom: 1px solid #E5E7EB;
            color: #374151;
            vertical-align: middle;
        }

        .receipt-table td.col-no {
            text-align: center;
            color: #6B7280;
            font-weight: 600;
        }

        .receipt-table td.col-desc {
            text-align: left;
            font-weight: 600;
            color: #111827;
        }

        .receipt-table td.col-qty {
            text-align: center;
            font-weight: 600;
        }

        .receipt-table td.col-price {
            text-align: right;
        }

        .receipt-table td.col-total {
            text-align: right;
            font-weight: 700;
            color: #111827;
        }

        /* --- 4. SUMMARY & NOTE ROW --- */
        .summary-grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 24px;
            margin-bottom: 40px;
            align-items: start;
        }

        .note-container {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .note-title {
            font-size: 13px;
            font-weight: 700;
            color: #111827;
        }

        .note-body {
            font-size: 12.5px;
            color: #4B5563;
            line-height: 1.5;
        }

        .note-body p {
            margin-bottom: 3px;
        }

        .pricing-summary {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .summary-line {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
            color: #374151;
            padding: 2px 0;
        }

        .summary-line-label {
            font-weight: 600;
            color: #4B5563;
        }

        .summary-line-value {
            font-weight: 700;
            color: #111827;
        }

        /* TOTAL PILL: PROMINENT BLACK BOX WITH WHITE TEXT (MATCHING REFERENCE) */
        .total-highlight-box {
            background-color: #111827;
            color: #FFFFFF;
            padding: 10px 18px;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 6px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .total-highlight-label {
            font-size: 14px;
            font-weight: 800;
            color: #FFFFFF;
            letter-spacing: 0.3px;
        }

        .total-highlight-value {
            font-size: 16px;
            font-weight: 900;
            color: #FFFFFF;
        }

        /* --- 5. FOOTER SECTION --- */
        .receipt-footer {
            text-align: center;
            padding-top: 40px;
            border-top: 1px dashed #E5E7EB;
            margin-top: 40px;
        }

        .footer-thankyou {
            font-size: 14px;
            font-weight: 600;
            color: #111827;
            letter-spacing: -0.2px;
        }

        .footer-footnote {
            font-size: 11px;
            color: #9CA3AF;
            margin-top: 4px;
        }

        /* ========================================================================= */
        /* PRINT SPECIFIC STYLES (@media print)                                      */
        /* ========================================================================= */
        @media print {
            @page {
                size: A4 portrait;
                margin: 14mm 16mm;
            }

            body {
                background: #FFFFFF !important;
                padding: 0 !important;
                color: #000000 !important;
            }

            .screen-action-bar,
            .no-print {
                display: none !important;
            }

            .receipt-sheet {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                min-height: auto !important;
            }

            /* Preserve Exact Colors for Print */
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;

            .receipt-table th {
                background-color: #F3F4F6 !important;
                color: #000000 !important;
            }

            .total-highlight-box {
                background-color: #000000 !important;
                color: #FFFFFF !important;
            }

            .total-highlight-label,
            .total-highlight-value {
                color: #FFFFFF !important;
            }
        }
    </style>
</head>
<body>

    <!-- SCREEN-ONLY ACTION BAR -->
    <div class="screen-action-bar no-print">
        <div class="action-bar-left">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            <span>Pratinjau Struk Pembelian - Donat Oyan</span>
        </div>
        <div class="action-bar-buttons">
            <a href="account.php" class="btn-action btn-back">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                <span>Kembali ke Akun</span>
            </a>
            <button type="button" class="btn-action btn-print" onclick="window.print()">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <polyline points="6 9 6 2 18 2 18 9"></polyline>
                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                    <rect x="6" y="14" width="12" height="8"></rect>
                </svg>
                <span>Cetak Struk Sekarang</span>
            </button>
        </div>
    </div>

    <!-- MAIN PRINTABLE RECEIPT SHEET -->
    <main class="receipt-sheet">
        <div>
            <!-- HEADER ROW -->
            <header class="receipt-header">
                <div class="header-company-info">
                    <h1 class="receipt-main-title">STRUK PEMBELIAN</h1>
                    <div class="company-name">Donat Oyan</div>
                    <div class="company-meta">support@donatoyan.com</div>
                    <div class="company-meta">Jl. Manis Raya No. 88, Jakarta Selatan 12340</div>
                    <div class="company-meta">WhatsApp: +62 812-3456-7890</div>
                </div>

                <div class="header-logo-container">
                    <div class="brand-logo-badge" title="Donat Oyan Official Receipt" style="width: auto; height: auto;">
                        <img src="assets/images/logo_cropped.png" alt="Donat Oyan" style="max-height: 80px; width: auto; object-fit: contain;">
                    </div>
                </div>
            </header>

            <!-- CUSTOMER & ORDER INFO GRID -->
            <section class="details-grid">
                <!-- Left: Customer Details -->
                <div class="customer-col">
                    <div class="section-label">Detail Pelanggan:</div>
                    <div class="customer-name"><?php echo htmlspecialchars($customerName); ?></div>
                    <div class="customer-text"><?php echo htmlspecialchars($customerAddress); ?></div>
                    <div class="customer-text"><?php echo htmlspecialchars($customerPhone); ?></div>
                </div>

                <!-- Right: Order Details -->
                <div class="order-col">
                    <div class="order-meta-line">
                        <strong>No. Pesanan:</strong> 
                        <span class="order-code-badge">#ORD-<?php echo sprintf('%03d', $order['id']); ?></span>
                    </div>
                    <div class="order-meta-line">
                        <strong>Tanggal:</strong> 
                        <span><?php echo date('d-m-Y H:i', strtotime($order['created_at'])); ?></span>
                    </div>
                    <div class="order-meta-line">
                        <strong>Metode Bayar:</strong> 
                        <span><?php echo htmlspecialchars($paymentMethodName); ?></span>
                    </div>
                    <div class="order-meta-line">
                        <strong>Status:</strong> 
                        <span style="font-weight: 700; color: <?php echo ($order['payment_status'] === 'paid' ? '#047857' : '#B45309'); ?>;">
                            <?php echo $paymentStatusName; ?>
                        </span>
                    </div>
                </div>
            </section>

            <!-- ITEMS TABLE -->
            <section class="items-table-wrapper">
                <table class="receipt-table">
                    <thead>
                        <tr>
                            <th class="col-no">No.</th>
                            <th class="col-desc">Deskripsi (Nama Donat)</th>
                            <th class="col-qty">Kuantitas</th>
                            <th class="col-price">Harga Satuan</th>
                            <th class="col-total">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $no = 1;
                        foreach ($items as $item): 
                            $itemTotal = (float)$item['price_at_purchase'] * (int)$item['quantity'];
                        ?>
                        <tr>
                            <td class="col-no"><?php echo $no++; ?></td>
                            <td class="col-desc"><?php echo htmlspecialchars($item['product_name']); ?></td>
                            <td class="col-qty"><?php echo (int)$item['quantity']; ?></td>
                            <td class="col-price">Rp <?php echo number_format((float)$item['price_at_purchase'], 0, ',', '.'); ?></td>
                            <td class="col-total">Rp <?php echo number_format($itemTotal, 0, ',', '.'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <!-- SUMMARY & NOTES ROW -->
            <section class="summary-grid">
                <!-- Left: Notes -->
                <div class="note-container">
                    <div class="note-title">Catatan:</div>
                    <div class="note-body">
                        <p>&bull; <strong>Layanan:</strong> <?php echo $isDelivery ? 'Pengantaran ke Alamat (Delivery)' : 'Pengambilan Langsung di Gerai (Pickup)'; ?></p>
                        <p>&bull; <strong>Status Pesanan:</strong> <?php echo htmlspecialchars($orderStatusName); ?></p>
                        <?php if (!empty($order['delivery_notes'])): ?>
                            <p>&bull; <strong>Petunjuk Kurir:</strong> <?php echo htmlspecialchars($order['delivery_notes']); ?></p>
                        <?php endif; ?>
                        <p>&bull; Struk ini merupakan bukti pembayaran resmi yang sah dari gerai Donat Oyan.</p>
                    </div>
                </div>

                <!-- Right: Price Breakdown -->
                <div class="pricing-summary">
                    <div class="summary-line">
                        <span class="summary-line-label">Subtotal:</span>
                        <span class="summary-line-value">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                    </div>
                    <div class="summary-line">
                        <span class="summary-line-label">Ongkos Kirim:</span>
                        <span class="summary-line-value">
                            <?php 
                            if ($shippingCost > 0) {
                                echo 'Rp ' . number_format($shippingCost, 0, ',', '.');
                            } elseif ($isDelivery) {
                                echo 'Rp 0 <span style="font-weight: 600; color: #047857; font-size: 11px;">(Gratis Ongkir)</span>';
                            } else {
                                echo 'Rp 0 <span style="color: #6B7280; font-size: 11px;">(Ambil di Toko)</span>';
                            }
                            ?>
                        </span>
                    </div>

                    <?php if ($discountAmount > 0): ?>
                    <div class="summary-line" style="color: #059669;">
                        <span class="summary-line-label" style="color: #059669;">Diskon Kupon (<?php echo htmlspecialchars($order['coupon_code'] ?? 'PROMO'); ?>):</span>
                        <span class="summary-line-value" style="color: #059669;">- Rp <?php echo number_format($discountAmount, 0, ',', '.'); ?></span>
                    </div>
                    <?php endif; ?>

                    <!-- TOTAL AKHIR PILL (SOLID BLACK BOX WITH WHITE TEXT) -->
                    <div class="total-highlight-box">
                        <span class="total-highlight-label">Total Akhir:</span>
                        <span class="total-highlight-value">Rp <?php echo number_format($totalAmount, 0, ',', '.'); ?></span>
                    </div>
                </div>
            </section>
        </div>

        <!-- FOOTER SECTION -->
        <footer class="receipt-footer">
            <div class="footer-thankyou">Terima kasih telah berbelanja di Donat Oyan!</div>
            <div class="footer-footnote">Simpan struk ini untuk keperluan konfirmasi pesanan atau garansi kesegaran produk.</div>
        </footer>
    </main>

    <!-- AUTOMATIC PRINT TRIGGER SCRIPT -->
    <script>
        window.onload = function() {
            // Automatically launch the browser's print dialog
            window.print();
        };
    </script>
</body>
</html>
