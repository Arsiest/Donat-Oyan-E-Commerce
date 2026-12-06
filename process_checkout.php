<?php
session_start();
header('Content-Type: application/json');
require_once 'config/db.php';

if(!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Silakan masuk terlebih dahulu untuk melanjutkan pesanan.']);
    exit;
}

$user_id = $_SESSION['user_id'];
$order_type = $_POST['order_type'] ?? 'pickup';
$payment = $_POST['payment'] ?? 'cash';

$shipping_name = $_POST['shipping_name'] ?? 'Pelanggan';
$shipping_phone = $_POST['shipping_phone'] ?? '-';
$shipping_address = $_POST['shipping_address'] ?? 'Ambil di Toko';
$delivery_notes = ($order_type === 'delivery') ? trim($_POST['delivery_notes'] ?? '') : null;

// Hitung total dari keranjang
$stmt = $pdo->prepare("SELECT c.quantity, p.id as product_id, p.name, p.price FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?");
$stmt->execute([$user_id]);
$cart_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

if(empty($cart_items)) {
    echo json_encode(['status' => 'error', 'message' => 'Keranjang belanja Anda masih kosong.']);
    exit;
}

$subtotal = 0;
foreach($cart_items as $item) {
    $subtotal += $item['price'] * $item['quantity'];
}

$is_free_shipping = ($subtotal >= 50000);
$shipping_cost = ($order_type == 'delivery' && !$is_free_shipping) ? 10000.00 : 0.00;

// Validasi Kode Promo dari Modul Promosi Admin
$promo_code = strtoupper(trim($_POST['promo_code'] ?? ''));
$discount_amount = 0.00;
$applied_coupon_id = null;
if (!empty($promo_code)) {
    $cStmt = $pdo->prepare("SELECT * FROM coupons WHERE UPPER(code) = ? AND is_active = 1");
    $cStmt->execute([$promo_code]);
    $coupon = $cStmt->fetch(PDO::FETCH_ASSOC);
    if ($coupon) {
        $isValidDate = empty($coupon['valid_until']) || (strtotime($coupon['valid_until']) >= strtotime(date('Y-m-d')));
        $isValidQuota = ($coupon['quota'] == 0 || (int)$coupon['used_count'] < (int)$coupon['quota']);
        $isValidSpend = ($subtotal >= (float)$coupon['min_spend']);
        if ($isValidDate && $isValidQuota && $isValidSpend) {
            $applied_coupon_id = (int)$coupon['id'];
            if ($coupon['discount_type'] === 'percentage') {
                $discount_amount = round(($subtotal * (float)$coupon['discount_value']) / 100);
            } else {
                $discount_amount = min((float)$coupon['discount_value'], $subtotal);
            }
        } else {
            $promo_code = null;
        }
    } else {
        $promo_code = null;
    }
}

$total_amount = max(0, $subtotal + $shipping_cost - $discount_amount);

try {
    $pdo->beginTransaction();
    
    // Simpan pesanan beserta kupon promo, diskon & catatan kurir
    $stmt = $pdo->prepare("INSERT INTO orders (user_id, total_amount, shipping_address, shipping_method, payment_method, coupon_code, discount_amount, delivery_notes, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
    $full_address = $order_type == 'delivery' ? "$shipping_name | $shipping_phone | $shipping_address" : "Ambil di Toko";
    $stmt->execute([$user_id, $total_amount, $full_address, $order_type, $payment, $promo_code, $discount_amount, $delivery_notes]);
    $order_id = $pdo->lastInsertId();

    // Update counter pemakaian kupon jika valid
    if ($applied_coupon_id) {
        $pdo->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = ?")->execute([$applied_coupon_id]);
    }
    
    // Simpan detail item & potong stok donat secara real-time
    $updateStockStmt = $pdo->prepare("UPDATE products SET stock = GREATEST(0, stock - ?) WHERE id = ?");
    $curStockStmt = $pdo->prepare("SELECT stock FROM products WHERE id = ?");
    $insertMovStmt = $pdo->prepare("
        INSERT INTO stock_movements (item_type, item_id, item_name, movement_type, quantity, previous_stock, new_stock, reference_no, notes, created_by)
        VALUES ('product', ?, ?, 'sale_out', ?, ?, ?, ?, 'Penjualan donat via checkout etalase', 'Customer')
    ");

    foreach($cart_items as $item) {
        $stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, price_at_purchase) VALUES (?, ?, ?, ?)");
        $stmt->execute([$order_id, $item['product_id'], $item['quantity'], $item['price']]);

        // 1. Kurangi stok produk donat di admin
        $updateStockStmt->execute([$item['quantity'], $item['product_id']]);

        // 2. Ambil stok baru & catat ke kartu mutasi stok inventaris
        $curStockStmt->execute([$item['product_id']]);
        $newStock = (int)$curStockStmt->fetchColumn();
        $prevStock = $newStock + (int)$item['quantity'];

        $insertMovStmt->execute([
            $item['product_id'],
            $item['name'],
            -$item['quantity'],
            $prevStock,
            $newStock,
            '#ORD-' . sprintf('%03d', $order_id)
        ]);
    }
    
    // Kosongkan keranjang
    $stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ?");
    $stmt->execute([$user_id]);

    require_once __DIR__ . '/includes/logger.php';
    require_once __DIR__ . '/includes/accounting.php';

    logActivity(
        'checkout_order_created',
        'orders',
        "Pesanan baru #{$order_id} dibuat oleh {$shipping_name} senilai Rp " . number_format($total_amount, 0, ',', '.') . " (Stok donat otomatis berkurang).",
        'info',
        $user_id,
        $shipping_name
    );

    // Jika pembayaran tunai/cash, langsung catat jurnal akuntansi pendapatan & HPP
    if ($payment == 'cash') {
        recordSaleJournal($pdo, $order_id, $total_amount, $shipping_cost, $payment, $cart_items, 'Checkout Cash', (float)$discount_amount);
    }
    
    $pdo->commit();
    
    if ($payment == 'cash') {
        echo json_encode(['status' => 'success', 'payment_type' => 'cash', 'order_id' => $order_id]);
        exit;
    } else {
        // --- MIDTRANS INTEGRATION ---
        $server_key = 'Mid-server-Ayrn0yFRjoDrDsf77JV0ZV3t';
        
        // Nilai harga sudah dalam Rupiah (IDR)
        $item_details = [];
        foreach($cart_items as $item) {
            $item_details[] = [
                'id' => $item['product_id'],
                'price' => (int)$item['price'],
                'quantity' => $item['quantity'],
                'name' => substr($item['name'], 0, 50)
            ];
        }
        
        if ($shipping_cost > 0) {
            $item_details[] = [
                'id' => 'SHIPPING',
                'price' => (int)$shipping_cost,
                'quantity' => 1,
                'name' => 'Biaya Pengiriman (Delivery)'
            ];
        }
        
        if ($discount_amount > 0) {
            $item_details[] = [
                'id' => 'DISCOUNT',
                'price' => -(int)$discount_amount,
                'quantity' => 1,
                'name' => 'Kupon Diskon (' . $promo_code . ')'
            ];
        }
        
        $gross_amount = (int)$total_amount;
        
        $midtrans_order_id = 'ORD-' . sprintf('%03d', $order_id) . '-' . time();
        
        $transaction = [
            'transaction_details' => [
                'order_id' => $midtrans_order_id,
                'gross_amount' => $gross_amount,
            ],
            'item_details' => $item_details,
            'customer_details' => [
                'first_name' => $shipping_name,
                'phone' => $shipping_phone,
            ]
        ];
        
        // Simpan midtrans_order_id ke database
        $stmtOrder = $pdo->prepare("UPDATE orders SET midtrans_order_id = ? WHERE id = ?");
        $stmtOrder->execute([$midtrans_order_id, $order_id]);
        
        // Kirim request ke Midtrans SNAP API (Sandbox)
        $ch = curl_init('https://app.sandbox.midtrans.com/snap/v1/transactions');
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($transaction));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Basic ' . base64_encode($server_key . ':')
        ]);
        
        $result = curl_exec($ch);
        $http_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_status == 201 || $http_status == 200) {
            $response = json_decode($result, true);
            echo json_encode([
                'status' => 'success', 
                'payment_type' => 'midtrans', 
                'token' => $response['token'],
                'order_id' => $order_id,
                'midtrans_order_id' => $midtrans_order_id
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Midtrans API Error: ' . $result]);
        }
    }
    
} catch (Exception $e) {
    if($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
?>
