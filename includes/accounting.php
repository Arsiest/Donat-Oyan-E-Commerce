<?php
// includes/accounting.php - Double-Entry General Ledger Engine for Donat Oyan
require_once __DIR__ . '/logger.php';

/**
 * Mendapatkan peta kode akun (COA) ke data akun
 */
function getAccountMap(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $stmt = $pdo->query("SELECT id, code, name, category, normal_balance FROM accounting_accounts WHERE is_active = 1");
    $cache = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $cache[$row['code']] = $row;
    }
    return $cache;
}

/**
 * Mencatat Jurnal Umum Berpasangan (Double-Entry: Total Debit = Total Kredit)
 * 
 * @param array $lines Format: [ ['code' => '1110', 'debit' => 50000, 'credit' => 0, 'memo' => '...'], ... ]
 */
function postJournalEntry(
    PDO $pdo,
    string $date,
    string $refType,
    ?int $refId,
    ?string $refNo,
    string $description,
    array $lines,
    string $createdBy = 'System'
): ?int {
    if (empty($lines)) {
        return null;
    }

    $coa = getAccountMap($pdo);

    $totalDebit = 0.00;
    $totalCredit = 0.00;
    $validLines = [];

    foreach ($lines as $line) {
        $code = $line['code'] ?? '';
        if (!isset($coa[$code])) {
            continue;
        }
        $accId = (int)$coa[$code]['id'];
        $debit = round((float)($line['debit'] ?? 0), 2);
        $credit = round((float)($line['credit'] ?? 0), 2);
        $memo = trim($line['memo'] ?? '');

        if ($debit == 0 && $credit == 0) {
            continue;
        }

        $totalDebit += $debit;
        $totalCredit += $credit;
        $validLines[] = [
            'account_id' => $accId,
            'code' => $code,
            'debit' => $debit,
            'credit' => $credit,
            'memo' => $memo
        ];
    }

    if (empty($validLines)) {
        return null;
    }

    // Validasi keseimbangan (Double-entry principle: Debit MUST equal Credit)
    if (abs($totalDebit - $totalCredit) > 0.05) {
        error_log("Accounting Error: Journal {$refNo} not balanced! Debit: {$totalDebit}, Credit: {$totalCredit}");
        return null;
    }

    // Generate Entry Number
    $prefix = 'JV-' . date('Ym', strtotime($date)) . '-';
    $count = (int)$pdo->query("SELECT COUNT(*) FROM journal_entries WHERE entry_number LIKE '{$prefix}%'")->fetchColumn() + 1;
    $entryNumber = $prefix . str_pad((string)$count, 4, '0', STR_PAD_LEFT);

    // Pastikan unique
    $check = $pdo->prepare("SELECT id FROM journal_entries WHERE entry_number = ?");
    $check->execute([$entryNumber]);
    if ($check->fetch()) {
        $entryNumber = $prefix . str_pad((string)($count + mt_rand(10, 99)), 4, '0', STR_PAD_LEFT);
    }

    $stmt = $pdo->prepare("
        INSERT INTO journal_entries (entry_number, entry_date, reference_type, reference_id, reference_no, description, total_debit, total_credit, status, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'posted', ?)
    ");
    $stmt->execute([
        $entryNumber,
        $date,
        $refType,
        $refId,
        $refNo,
        $description,
        $totalDebit,
        $totalCredit,
        $createdBy
    ]);
    $journalId = (int)$pdo->lastInsertId();

    $stmtLine = $pdo->prepare("
        INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, memo)
        VALUES (?, ?, ?, ?, ?)
    ");

    foreach ($validLines as $vl) {
        $stmtLine->execute([
            $journalId,
            $vl['account_id'],
            $vl['debit'],
            $vl['credit'],
            $vl['memo']
        ]);
    }

    logActivity(
        'post_journal_entry',
        'accounting',
        "Jurnal otomatis diterbitkan: {$entryNumber} ({$description}) senilai Rp " . number_format($totalDebit, 0, ',', '.'),
        'info',
        null,
        $createdBy
    );

    return $journalId;
}

/**
 * Menghitung estimasi HPP (biaya bahan baku) dari item donat berdasarkan resep (BOM)
 */
function calculateOrderCOGS(PDO $pdo, array $orderItems): float {
    $totalCOGS = 0.00;
    foreach ($orderItems as $item) {
        $prodId = (int)($item['product_id'] ?? 0);
        $qty = (int)($item['quantity'] ?? 1);

        // Cari resep donat
        $stmt = $pdo->prepare("
            SELECT r.quantity_required, m.cost_per_unit
            FROM product_recipes r
            JOIN raw_materials m ON r.raw_material_id = m.id
            WHERE r.product_id = ?
        ");
        $stmt->execute([$prodId]);
        $recipeRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($recipeRows)) {
            $costPerDonut = 0.00;
            foreach ($recipeRows as $r) {
                $costPerDonut += ((float)$r['quantity_required'] * (float)$r['cost_per_unit']);
            }
            $totalCOGS += ($costPerDonut * $qty);
        } else {
            // Fallback: 40% dari harga jual produk
            $price = (float)($item['price_at_purchase'] ?? 5000);
            $totalCOGS += ($price * 0.40 * $qty);
        }
    }
    return round($totalCOGS, 2);
}

/**
 * Otomasi Jurnal Penjualan Donat (Revenue & HPP)
 */
function recordSaleJournal(
    PDO $pdo,
    int $orderId,
    float $totalAmount,
    float $shippingCost,
    string $paymentMethod,
    array $orderItems,
    string $createdBy = 'System',
    float $discountAmount = 0.0
): ?int {
    $coa = getAccountMap($pdo);
    if (!isset($coa['4110'])) return null;

    $isCash = (stripos($paymentMethod, 'cash') !== false || stripos($paymentMethod, 'tunai') !== false || stripos($paymentMethod, 'cod') !== false);
    $cashOrBankAcc = $isCash ? '1110' : '1120'; // Kas Toko vs Bank/Midtrans
    $refNo = '#ORD-' . str_pad((string)$orderId, 5, '0', STR_PAD_LEFT);

    $productSales = max(0, $totalAmount - $shippingCost);
    $cogs = calculateOrderCOGS($pdo, $orderItems);

    $lines = [];
    // 1. Debit Kas/Bank (Total Uang Diterima dari Pelanggan)
    $lines[] = [
        'code' => $cashOrBankAcc,
        'debit' => $totalAmount,
        'credit' => 0,
        'memo' => "Penerimaan pembayaran pesanan {$refNo} via {$paymentMethod}"
    ];

    // Jika ada diskon promosi / kupon voucher
    if ($discountAmount > 0) {
        $lines[] = [
            'code' => '6140', // Beban Promosi & Diskon Penjualan
            'debit' => $discountAmount,
            'credit' => 0,
            'memo' => "Diskon kupon promo pesanan {$refNo}"
        ];
        // Kredit Penjualan Bruto
        $lines[] = [
            'code' => '4110',
            'debit' => 0,
            'credit' => $productSales + $discountAmount,
            'memo' => "Penjualan donat (bruto) {$refNo}"
        ];
    } else {
        // 2. Kredit Pendapatan Penjualan Donat Netto
        $lines[] = [
            'code' => '4110',
            'debit' => 0,
            'credit' => $productSales,
            'memo' => "Penjualan donat {$refNo}"
        ];
    }

    // 3. Kredit Pendapatan Ongkir (jika ada)
    if ($shippingCost > 0) {
        $lines[] = [
            'code' => '4120',
            'debit' => 0,
            'credit' => $shippingCost,
            'memo' => "Ongkir pesanan delivery {$refNo}"
        ];
    }

    // 4. Pengakuan HPP (Harga Pokok Penjualan) & Pengurangan Persediaan Donat Jadi
    if ($cogs > 0) {
        $lines[] = [
            'code' => '5110',
            'debit' => $cogs,
            'credit' => 0,
            'memo' => "HPP beban bahan donat terjual {$refNo}"
        ];
        $lines[] = [
            'code' => '1130',
            'debit' => 0,
            'credit' => $cogs,
            'memo' => "Pengurangan persediaan donat jadi {$refNo}"
        ];
    }

    return postJournalEntry(
        $pdo,
        date('Y-m-d'),
        'sales_order',
        $orderId,
        $refNo,
        "Pendapatan & HPP Penjualan Pesanan {$refNo}",
        $lines,
        $createdBy
    );
}

/**
 * Memastikan Jurnal Penjualan otomatis tercatat ke Buku Besar jika belum pernah dibukukan.
 * Aman dipanggil berkali-kali dari berbagai webhook/halaman tanpa risiko duplikasi (idempotent).
 */
function ensureSaleJournalRecorded(PDO $pdo, int $orderId, string $triggerSource = 'System'): ?int {
    if ($orderId <= 0) {
        return null;
    }

    // 1. Cek apakah sudah pernah dibukukan di jurnal umum
    $checkJv = $pdo->prepare("SELECT id FROM journal_entries WHERE reference_type = 'sales_order' AND reference_id = ? LIMIT 1");
    $checkJv->execute([$orderId]);
    $existing = $checkJv->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        return (int)$existing['id']; // Sudah tercatat, hindari duplikasi
    }

    // 2. Ambil data pesanan
    $stmtOrd = $pdo->prepare("SELECT total_amount, shipping_method, payment_method, discount_amount FROM orders WHERE id = ?");
    $stmtOrd->execute([$orderId]);
    $order = $stmtOrd->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        return null;
    }

    // 3. Ambil item produk dalam pesanan
    $stmtItems = $pdo->prepare("SELECT product_id, quantity, price_at_purchase FROM order_items WHERE order_id = ?");
    $stmtItems->execute([$orderId]);
    $orderItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    // 4. Hitung parameter jurnal
    $shippingCost = (($order['shipping_method'] ?? '') === 'delivery') ? 10000.00 : 0.00;
    $totalAmount = (float)($order['total_amount'] ?? 0);
    $paymentMethod = $order['payment_method'] ?? 'cash';
    $discountAmount = (float)($order['discount_amount'] ?? 0);

    return recordSaleJournal($pdo, $orderId, $totalAmount, $shippingCost, $paymentMethod, $orderItems, $triggerSource, $discountAmount);
}

/**
 * Mencatat Jurnal Kerusakan / Waste Barang (Beban Waste vs Pengurangan Persediaan)
 */
function recordWasteJournal(
    PDO $pdo,
    string $itemType,
    int $itemId,
    string $itemName,
    float $qty,
    string $reason,
    string $refNo,
    string $createdBy = 'Admin'
): ?int {
    if ($qty <= 0) return null;

    $lossAmount = 0.00;
    $inventoryAcc = '1140'; // Default: Persediaan Bahan Baku

    if ($itemType === 'product') {
        $inventoryAcc = '1130'; // Persediaan Donat Jadi
        // Hitung estimasi HPP donat per pcs dari resep
        $unitCogs = calculateOrderCOGS($pdo, [['product_id' => $itemId, 'quantity' => 1]]);
        if ($unitCogs <= 0) {
            $stmtP = $pdo->prepare("SELECT price FROM products WHERE id = ?");
            $stmtP->execute([$itemId]);
            $prodPrice = (float)$stmtP->fetchColumn();
            $unitCogs = max(1000, $prodPrice * 0.40);
        }
        $lossAmount = round($qty * $unitCogs, 2);
    } else {
        $inventoryAcc = '1140'; // Persediaan Bahan Baku
        $stmtM = $pdo->prepare("SELECT cost_per_unit FROM raw_materials WHERE id = ?");
        $stmtM->execute([$itemId]);
        $costPerUnit = (float)$stmtM->fetchColumn();
        $lossAmount = round($qty * $costPerUnit, 2);
    }

    if ($lossAmount <= 0) {
        return null;
    }

    $lines = [
        [
            'code' => '6150', // Beban Waste & Kerusakan Adonan
            'debit' => $lossAmount,
            'credit' => 0,
            'memo' => "Beban waste/kerusakan {$itemType} '{$itemName}' ({$qty} unit): {$reason}"
        ],
        [
            'code' => $inventoryAcc, // Persediaan Donat Jadi / Bahan Baku
            'debit' => 0,
            'credit' => $lossAmount,
            'memo' => "Pengurangan persediaan karena waste/kerusakan {$refNo}"
        ]
    ];

    return postJournalEntry(
        $pdo,
        date('Y-m-d'),
        'inventory_waste',
        $itemId,
        $refNo,
        "Kerusakan/Waste {$itemName} ({$qty} unit)",
        $lines,
        $createdBy
    );
}

/**
 * Mencatat Jurnal Penyesuaian Rekonsiliasi Stock Opname
 */
function recordOpnameJournal(
    PDO $pdo,
    int $opnameId,
    string $soNumber,
    string $itemType,
    array $discrepancies,
    string $createdBy = 'Admin'
): ?int {
    if (empty($discrepancies)) {
        return null;
    }

    $lines = [];
    $inventoryAcc = ($itemType === 'product') ? '1130' : '1140';

    foreach ($discrepancies as $disc) {
        $itemId = (int)($disc['item_id'] ?? 0);
        $itemName = trim($disc['name'] ?? 'Item');
        $diff = (float)($disc['difference'] ?? 0);
        $reason = trim($disc['reason'] ?? 'Selisih Stock Opname');

        if ($diff == 0) continue;

        $unitCost = 0.00;
        if ($itemType === 'product') {
            $unitCost = calculateOrderCOGS($pdo, [['product_id' => $itemId, 'quantity' => 1]]);
            if ($unitCost <= 0) {
                $stmtP = $pdo->prepare("SELECT price FROM products WHERE id = ?");
                $stmtP->execute([$itemId]);
                $prodPrice = (float)$stmtP->fetchColumn();
                $unitCost = max(1000, $prodPrice * 0.40);
            }
        } else {
            $stmtM = $pdo->prepare("SELECT cost_per_unit FROM raw_materials WHERE id = ?");
            $stmtM->execute([$itemId]);
            $unitCost = (float)$stmtM->fetchColumn();
        }

        $val = round(abs($diff) * $unitCost, 2);
        if ($val <= 0) continue;

        if ($diff < 0) {
            // Stok fisik kurang (Shortage / Susut / Hilang) -> Beban Waste (Debit), Persediaan berkurang (Kredit)
            $lines[] = [
                'code' => '6150',
                'debit' => $val,
                'credit' => 0,
                'memo' => "Selisih kurang opname {$soNumber}: {$itemName} (" . $diff . " unit) - {$reason}"
            ];
            $lines[] = [
                'code' => $inventoryAcc,
                'debit' => 0,
                'credit' => $val,
                'memo' => "Koreksi persediaan selisih opname {$soNumber}: {$itemName}"
            ];
        } else {
            // Stok fisik lebih (Surplus / Temuan) -> Persediaan bertambah (Debit), Koreksi Beban Waste (Kredit)
            $lines[] = [
                'code' => $inventoryAcc,
                'debit' => $val,
                'credit' => 0,
                'memo' => "Koreksi tambah persediaan fisik opname {$soNumber}: {$itemName} (+" . $diff . " unit)"
            ];
            $lines[] = [
                'code' => '6150',
                'debit' => 0,
                'credit' => $val,
                'memo' => "Pemulihan beban selisih lebih opname {$soNumber}: {$itemName} - {$reason}"
            ];
        }
    }

    if (empty($lines)) {
        return null;
    }

    return postJournalEntry(
        $pdo,
        date('Y-m-d'),
        'stock_opname',
        $opnameId,
        $soNumber,
        "Penyesuaian Selisih Stock Opname {$soNumber}",
        $lines,
        $createdBy
    );
}
