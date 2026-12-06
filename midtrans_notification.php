<?php
header('Content-Type: application/json');
require_once 'config/db.php';

$server_key = 'Mid-server-Ayrn0yFRjoDrDsf77JV0ZV3t';

$raw_input = file_get_contents('php://input');
$notif = json_decode($raw_input, true);

if (!$notif) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid notification payload']);
    exit;
}

$order_id = $notif['order_id'] ?? '';
$status_code = $notif['status_code'] ?? '';
$gross_amount = $notif['gross_amount'] ?? '';
$signature_key = $notif['signature_key'] ?? '';
$transaction_status = strtolower($notif['transaction_status'] ?? '');
$fraud_status = strtolower($notif['fraud_status'] ?? '');

// 1. Verifikasi SHA512 Signature Key
$expected_signature = hash('sha512', $order_id . $status_code . $gross_amount . $server_key);

if ($signature_key !== $expected_signature) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Invalid signature key']);
    exit;
}

// 2. Pemetaan Status Midtrans ke Status Pesanan Donat Oyan
$order_status = null;
$payment_status = null;

if ($transaction_status === 'capture') {
    if ($fraud_status === 'challenge') {
        $order_status = 'pending';
        $payment_status = 'unpaid';
    } elseif ($fraud_status === 'accept') {
        $order_status = 'processing';
        $payment_status = 'paid';
    }
} elseif ($transaction_status === 'settlement') {
    $order_status = 'processing';
    $payment_status = 'paid';
} elseif ($transaction_status === 'pending') {
    $order_status = 'pending';
    $payment_status = 'unpaid';
} elseif (in_array($transaction_status, ['deny', 'expire', 'cancel'])) {
    $order_status = 'cancelled';
    $payment_status = 'failed';
}

if (!$order_status) {
    echo json_encode(['status' => 'ok', 'message' => 'No action required']);
    exit;
}

try {
    // 3. Cari pesanan berdasarkan midtrans_order_id atau numeric ID
    $stmt = $pdo->prepare("SELECT id FROM orders WHERE midtrans_order_id = ? LIMIT 1");
    $stmt->execute([$order_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        if (preg_match('/(?:ORD-|ORDER-|#ORD-|#)?0*(\d+)/i', $order_id, $matches)) {
            $num_id = (int)$matches[1];
            $stmt = $pdo->prepare("SELECT id FROM orders WHERE id = ? LIMIT 1");
            $stmt->execute([$num_id]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }

    if ($order) {
        $updateStmt = $pdo->prepare("UPDATE orders SET status = ?, payment_status = ?, midtrans_order_id = COALESCE(midtrans_order_id, ?) WHERE id = ?");
        $updateStmt->execute([$order_status, $payment_status, $order_id, $order['id']]);

        // Catat Jurnal Akuntansi otomatis ke Buku Besar jika status pembayaran Lunas (Paid)
        if ($payment_status === 'paid') {
            require_once __DIR__ . '/includes/accounting.php';
            ensureSaleJournalRecorded($pdo, (int)$order['id'], 'Midtrans Webhook Settlement');
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'ok',
            'order_id' => $order['id'],
            'new_status' => $order_status,
            'payment_status' => $payment_status
        ]);
    } else {
        http_response_code(404);
        echo json_encode(['status' => 'not_found', 'message' => 'Order not found in database']);
    }
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
