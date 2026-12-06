<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');

// Admin authentication check
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Akses ditolak: Hanya admin yang diizinkan']);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$server_key = xxx;

try {
    // 1. Ambil semua pesanan yang statusnya pending dan bukan pembayaran cash
    $stmt = $pdo->prepare("SELECT id, midtrans_order_id, payment_method, status, payment_status FROM orders WHERE status = 'pending' AND payment_method != 'cash'");
    $stmt->execute();
    $pending_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $updated_orders = [];

    foreach ($pending_orders as $ord) {
        // Tentukan kandidat order_id untuk dicek ke Midtrans
        $candidates = [];
        if (!empty($ord['midtrans_order_id'])) {
            $candidates[] = $ord['midtrans_order_id'];
        }
        $candidates[] = 'ORD-' . sprintf('%03d', $ord['id']);
        $candidates[] = 'ORD-' . $ord['id'];
        $candidates[] = 'ORDER-' . $ord['id'];

        $transaction_status = null;
        $found_midtrans_id = null;

        foreach ($candidates as $mid_id) {
            $ch = curl_init('xxx' . urlencode($mid_id) . '/status');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Basic ' . base64_encode($server_key . ':')
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            $res = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($http_code == 200 && $res) {
                $data = json_decode($res, true);
                if (isset($data['transaction_status'])) {
                    $transaction_status = strtolower($data['transaction_status']);
                    $found_midtrans_id = $mid_id;
                    break;
                }
            }
        }

        if (!$transaction_status) {
            continue; // Belum ada transaksi di sandbox / belum dibuka snap
        }

        $new_status = null;
        $new_payment_status = null;

        if (in_array($transaction_status, ['settlement', 'capture'])) {
            $new_status = 'processing';
            $new_payment_status = 'paid';
        } elseif (in_array($transaction_status, ['expire', 'cancel', 'deny'])) {
            $new_status = 'cancelled';
            $new_payment_status = 'failed';
        }

        if ($new_status && ($new_status !== $ord['status'] || $new_payment_status !== $ord['payment_status'])) {
            $updateStmt = $pdo->prepare("UPDATE orders SET status = ?, payment_status = ?, midtrans_order_id = COALESCE(midtrans_order_id, ?) WHERE id = ?");
            $updateStmt->execute([$new_status, $new_payment_status, $found_midtrans_id, $ord['id']]);

            // Terbitkan Jurnal Akuntansi otomatis ke Buku Besar jika status berubah menjadi Lunas
            if ($new_payment_status === 'paid') {
                require_once __DIR__ . '/../includes/accounting.php';
                ensureSaleJournalRecorded($pdo, (int)$ord['id'], 'Midtrans Sync Admin');
            }

            $updated_orders[] = [
                'id' => (int)$ord['id'],
                'order_id_formatted' => '#ORD-' . sprintf('%03d', $ord['id']),
                'status' => $new_status,
                'status_label' => ($new_status === 'processing') ? 'Diproses' : (($new_status === 'cancelled') ? 'Dibatalkan' : $new_status),
                'badge_class' => ($new_status === 'processing') ? 'status-processing' : 'status-cancelled',
                'payment_status' => $new_payment_status,
                'payment_label' => ($new_payment_status === 'paid') ? 'Lunas' : 'Gagal'
            ];
        }
    }

    // Ambil rekap counter terkini untuk tab
    $countAll = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $countProcessing = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending', 'processing')")->fetchColumn();
    $countCompleted = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('delivered', 'completed')")->fetchColumn();
    $countCancelled = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'cancelled'")->fetchColumn();

    echo json_encode([
        'status' => 'success',
        'updated_count' => count($updated_orders),
        'updated_orders' => $updated_orders,
        'checked_count' => count($pending_orders),
        'counts' => [
            'all' => $countAll,
            'processing' => $countProcessing,
            'completed' => $countCompleted,
            'cancelled' => $countCancelled
        ]
    ]);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
