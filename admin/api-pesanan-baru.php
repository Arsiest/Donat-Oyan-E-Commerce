<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

// Strictly restrict access to admin only
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak. Silakan login sebagai administrator.']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Metode request tidak valid.']);
    exit;
}

try {
    $customerId = (int)($_POST['customer_id'] ?? 0);
    $shippingMethod = trim($_POST['shipping_method'] ?? 'Ambil di Toko');
    $shippingAddress = trim($_POST['shipping_address'] ?? 'Ambil Langsung di Toko');
    $paymentMethod = trim($_POST['payment_method'] ?? 'Tunai di Kasir (Cash)');
    $paymentStatus = trim($_POST['payment_status'] ?? 'paid');
    $orderStatus = trim($_POST['order_status'] ?? 'processing');
    $shippingCost = (float)($_POST['shipping_cost'] ?? 0);
    $itemsJson = $_POST['items'] ?? '[]';
    $items = json_decode($itemsJson, true);

    if (!$customerId) {
        echo json_encode(['status' => 'error', 'message' => 'Harap pilih pelanggan terlebih dahulu!']);
        exit;
    }

    if (empty($items) || !is_array($items)) {
        echo json_encode(['status' => 'error', 'message' => 'Harap tambahkan minimal 1 item produk donat!']);
        exit;
    }

    // Verify customer exists
    $custStmt = $pdo->prepare("SELECT id, full_name, phone, address FROM users WHERE id = ?");
    $custStmt->execute([$customerId]);
    $customer = $custStmt->fetch(PDO::FETCH_ASSOC);
    if (!$customer) {
        echo json_encode(['status' => 'error', 'message' => 'Data pelanggan tidak ditemukan di database!']);
        exit;
    }

    // Calculate subtotal & validate products
    $subtotal = 0;
    $orderItemsData = [];
    foreach ($items as $item) {
        $prodId = (int)($item['product_id'] ?? 0);
        $qty = max(1, (int)($item['qty'] ?? 1));

        $prodStmt = $pdo->prepare("SELECT id, name, price, stock FROM products WHERE id = ?");
        $prodStmt->execute([$prodId]);
        $product = $prodStmt->fetch(PDO::FETCH_ASSOC);
        if (!$product) {
            echo json_encode(['status' => 'error', 'message' => 'Produk ID #' . $prodId . ' tidak ditemukan!']);
            exit;
        }

        $price = (float)$product['price'];
        $itemTotal = $price * $qty;
        $subtotal += $itemTotal;
        $orderItemsData[] = [
            'product_id' => $prodId,
            'name' => $product['name'],
            'quantity' => $qty,
            'price_at_purchase' => $price
        ];
    }

    $totalAmount = $subtotal + $shippingCost;

    $pdo->beginTransaction();

    $insOrder = $pdo->prepare("
        INSERT INTO orders (user_id, total_amount, shipping_address, shipping_method, payment_method, status, payment_status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $insOrder->execute([
        $customerId,
        $totalAmount,
        $shippingAddress,
        $shippingMethod,
        $paymentMethod,
        $orderStatus,
        $paymentStatus
    ]);
    $orderId = (int)$pdo->lastInsertId();

    $insItem = $pdo->prepare("
        INSERT INTO order_items (order_id, product_id, quantity, price_at_purchase)
        VALUES (?, ?, ?, ?)
    ");
    $updateStock = $pdo->prepare("UPDATE products SET stock = GREATEST(0, stock - ?) WHERE id = ?");

    foreach ($orderItemsData as $oi) {
        $insItem->execute([$orderId, $oi['product_id'], $oi['quantity'], $oi['price_at_purchase']]);
        $updateStock->execute([$oi['quantity'], $oi['product_id']]);
    }

    $pdo->commit();

    echo json_encode([
        'status' => 'success',
        'message' => 'Pesanan baru #' . $orderId . ' untuk ' . htmlspecialchars($customer['full_name']) . ' berhasil disimpan!',
        'order_id' => $orderId
    ]);
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => 'Gagal memproses pesanan: ' . $e->getMessage()]);
    exit;
}
