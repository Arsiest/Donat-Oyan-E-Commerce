<?php
// process_resume_payment.php - Endpoint untuk melanjutkan pembayaran online (QRIS/VA) & pembatalan pesanan pending
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/logger.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Silakan login terlebih dahulu.']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$rawInput = json_decode(file_get_contents('php://input'), true);
if (!$rawInput) {
    $rawInput = $_POST;
}

$action = trim($rawInput['action'] ?? 'get_snap_token');
$order_id = (int)($rawInput['order_id'] ?? 0);

if ($order_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'ID pesanan tidak valid.']);
    exit;
}

try {
    // 1. Ambil detail pesanan dan pastikan milik user yang sedang login
    $stmt = $pdo->prepare("
        SELECT o.*, u.full_name, u.phone, u.email 
        FROM orders o 
        JOIN users u ON o.user_id = u.id 
        WHERE o.id = ? AND o.user_id = ?
    ");
    $stmt->execute([$order_id, $user_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        echo json_encode(['status' => 'error', 'message' => 'Pesanan tidak ditemukan atau bukan milik akun Anda.']);
        exit;
    }

    if ($order['status'] !== 'pending' || $order['payment_status'] === 'paid') {
        echo json_encode([
            'status' => 'error', 
            'message' => 'Pesanan ini sudah ' . ($order['payment_status'] === 'paid' ? 'lunas' : $order['status']) . ' dan tidak memerlukan pembayaran lagi.'
        ]);
        exit;
    }

    // ==========================================
    // ACTION: BATALKAN PESANAN PENDING
    // ==========================================
    if ($action === 'cancel_order') {
        $pdo->beginTransaction();

        // 1. Update status pesanan
        $updOrder = $pdo->prepare("UPDATE orders SET status = 'cancelled', payment_status = 'failed' WHERE id = ?");
        $updOrder->execute([$order_id]);

        // 2. Kembalikan stok donat ke etalase & catat mutasi stok
        $itemStmt = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
        $itemStmt->execute([$order_id]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        $retStock = $pdo->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
        $getCurStock = $pdo->prepare("SELECT stock, name FROM products WHERE id = ?");
        $insMov = $pdo->prepare("
            INSERT INTO stock_movements (item_type, item_id, item_name, movement_type, quantity, previous_stock, new_stock, reference_no, notes, created_by)
            VALUES ('product', ?, ?, 'cancel_return', ?, ?, ?, ?, 'Pengembalian stok pesanan dibatalkan oleh pelanggan', ?)
        ");

        $userName = $_SESSION['user_name'] ?? $order['full_name'];

        foreach ($items as $ci) {
            $pId = (int)$ci['product_id'];
            $qty = (int)$ci['quantity'];

            $getCurStock->execute([$pId]);
            $pData = $getCurStock->fetch(PDO::FETCH_ASSOC);
            $prevStk = (int)($pData['stock'] ?? 0);
            $nextStk = $prevStk + $qty;

            $retStock->execute([$qty, $pId]);
            $insMov->execute([
                $pId,
                $pData['name'] ?? 'Donat',
                $qty,
                $prevStk,
                $nextStk,
                '#ORD-' . sprintf('%03d', $order_id),
                $userName
            ]);
        }

        // 3. Catat audit log
        logActivity(
            'customer_cancel_order',
            'orders',
            "Pelanggan {$userName} membatalkan pesanan #ORD-" . sprintf('%03d', $order_id) . " senilai Rp " . number_format($order['total_amount'], 0, ',', '.') . ". Stok donat telah dikembalikan.",
            'warning',
            $user_id,
            $userName
        );

        $pdo->commit();

        echo json_encode([
            'status' => 'success',
            'order_id' => $order_id,
            'message' => "Pesanan #ORD-" . sprintf('%03d', $order_id) . " berhasil dibatalkan dan stok donat telah dikembalikan ke etalase."
        ]);
        exit;
    }

    // ==========================================
    // ACTION: DAPATKAN SNAP TOKEN MIDTRANS (QRIS / VA)
    // ==========================================
    if ($action === 'get_snap_token') {
        $server_key = 'Mid-server-Ayrn0yFRjoDrDsf77JV0ZV3t';

        // Ambil item pesanan
        $itemStmt = $pdo->prepare("
            SELECT oi.*, p.name 
            FROM order_items oi 
            JOIN products p ON oi.product_id = p.id 
            WHERE oi.order_id = ?
        ");
        $itemStmt->execute([$order_id]);
        $order_items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        $item_details = [];
        $subtotal = 0;
        foreach ($order_items as $item) {
            $price = (int)$item['price_at_purchase'];
            $qty = (int)$item['quantity'];
            $subtotal += ($price * $qty);

            $item_details[] = [
                'id' => (string)$item['product_id'],
                'price' => $price,
                'quantity' => $qty,
                'name' => substr($item['name'], 0, 50)
            ];
        }

        $discount_amount = (float)($order['discount_amount'] ?? 0);
        $shipping_cost = (int)$order['total_amount'] + (int)$discount_amount - $subtotal;
        if ($shipping_cost > 0) {
            $item_details[] = [
                'id' => 'SHIPPING',
                'price' => $shipping_cost,
                'quantity' => 1,
                'name' => 'Biaya Pengiriman (Delivery)'
            ];
        }

        if ($discount_amount > 0) {
            $item_details[] = [
                'id' => 'DISCOUNT',
                'price' => -(int)$discount_amount,
                'quantity' => 1,
                'name' => 'Kupon Diskon (' . ($order['coupon_code'] ?? 'PROMO') . ')'
            ];
        }

        $gross_amount = (int)$order['total_amount'];
        $midtrans_order_id = 'ORD-' . sprintf('%03d', $order_id) . '-' . time();

        $transaction = [
            'transaction_details' => [
                'order_id' => $midtrans_order_id,
                'gross_amount' => $gross_amount,
            ],
            'item_details' => $item_details,
            'customer_details' => [
                'first_name' => $order['full_name'],
                'phone' => $order['phone'] ?: '08123456789',
                'email' => $order['email'] ?: 'customer@donatoyan.com'
            ]
        ];

        // Simpan midtrans_order_id baru ke orders
        $stmtOrder = $pdo->prepare("UPDATE orders SET midtrans_order_id = ? WHERE id = ?");
        $stmtOrder->execute([$midtrans_order_id, $order_id]);

        // Request ke Midtrans SNAP API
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
                'token' => $response['token'],
                'order_id' => $order_id,
                'midtrans_order_id' => $midtrans_order_id,
                'gross_amount' => $gross_amount,
                'redirect_url' => $response['redirect_url'] ?? ''
            ]);
            exit;
        } else {
            echo json_encode([
                'status' => 'error',
                'message' => 'Gagal menghubungi gerbang pembayaran Midtrans: ' . $result
            ]);
            exit;
        }
    }

    echo json_encode(['status' => 'error', 'message' => 'Aksi tidak dikenali.']);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
