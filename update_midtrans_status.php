<?php
header('Content-Type: application/json');
require_once 'config/db.php';

// Accept both JSON payload and standard form POST
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$raw_order_id = trim($input['order_id'] ?? '');
$transaction_status = strtolower(trim($input['transaction_status'] ?? ''));

if (empty($raw_order_id) || empty($transaction_status)) {
    echo json_encode(['status' => 'error', 'message' => 'Missing order_id or transaction_status']);
    exit;
}

// 1. Map Midtrans transaction_status to Donat Oyan order status
$order_status = null;
$payment_status = null;

if (in_array($transaction_status, ['settlement', 'capture'])) {
    $order_status = 'processing';
    $payment_status = 'paid';
} elseif ($transaction_status === 'pending') {
    $order_status = 'pending';
    $payment_status = 'unpaid';
} elseif (in_array($transaction_status, ['expire', 'cancel', 'deny'])) {
    $order_status = 'cancelled';
    $payment_status = 'failed';
} else {
    $order_status = 'pending';
    $payment_status = 'unpaid';
}

try {
    // 2. Locate order in database
    // Strategy A: Direct match on midtrans_order_id
    $stmt = $pdo->prepare("SELECT id, status, payment_status, payment_method FROM orders WHERE midtrans_order_id = ? LIMIT 1");
    $stmt->execute([$raw_order_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    // Strategy B: If not found, extract numeric ID from order_id (e.g. ORD-003-12345 or #ORD-003 or 3)
    if (!$order) {
        if (preg_match('/(?:ORD-|ORDER-|#ORD-|#)?0*(\d+)/i', $raw_order_id, $matches)) {
            $num_id = (int)$matches[1];
            $stmt = $pdo->prepare("SELECT id, status, payment_status, payment_method FROM orders WHERE id = ? LIMIT 1");
            $stmt->execute([$num_id]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }

    if (!$order) {
        echo json_encode(['status' => 'error', 'message' => "Order not found for {$raw_order_id}"]);
        exit;
    }

    $db_order_id = $order['id'];

    // 3. Update status in database
    $updateStmt = $pdo->prepare("UPDATE orders SET status = ?, payment_status = ?, midtrans_order_id = COALESCE(midtrans_order_id, ?) WHERE id = ?");
    $updateStmt->execute([$order_status, $payment_status, $raw_order_id, $db_order_id]);

    // 4. Catat Jurnal Akuntansi otomatis jika status pembayaran Lunas (Paid)
    if ($payment_status === 'paid') {
        require_once __DIR__ . '/includes/accounting.php';
        ensureSaleJournalRecorded($pdo, $db_order_id, 'Midtrans Online Settlement');
    }

    echo json_encode([
        'status' => 'success',
        'order_id' => $db_order_id,
        'midtrans_order_id' => $raw_order_id,
        'order_status' => $order_status,
        'payment_status' => $payment_status,
        'message' => "Order #{$db_order_id} status updated to {$order_status} ({$payment_status})"
    ]);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
