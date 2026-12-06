<?php
// api-check-promo.php - Verifikasi & Validasi Kupon Promo Donat Oyan
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/config/db.php';

$rawInput = json_decode(file_get_contents('php://input'), true);
if (!$rawInput) {
    $rawInput = $_POST;
}

$action = trim($rawInput['action'] ?? 'check_coupon');

// 1. Ambil daftar promo yang sedang aktif (untuk inspirasi pelanggan)
if ($action === 'get_available_promos') {
    try {
        $stmt = $pdo->query("
            SELECT code, discount_type, discount_value, min_spend, valid_until 
            FROM coupons 
            WHERE is_active = 1 
              AND (valid_until IS NULL OR valid_until >= CURDATE()) 
              AND (quota = 0 OR used_count < quota)
            ORDER BY min_spend ASC, discount_value DESC
            LIMIT 5
        ");
        $promos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['status' => 'success', 'promos' => $promos]);
        exit;
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit;
    }
}

// 2. Validasi kode promo
$code = strtoupper(trim($rawInput['code'] ?? ''));
$subtotal = (float)($rawInput['subtotal'] ?? 0);

if (empty($code)) {
    echo json_encode(['status' => 'error', 'message' => 'Silakan ketikkan kode promo.']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM coupons WHERE UPPER(code) = ? LIMIT 1");
    $stmt->execute([$code]);
    $coupon = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$coupon) {
        echo json_encode(['status' => 'error', 'message' => "Kode kupon \"{$code}\" tidak ditemukan."]);
        exit;
    }

    if ((int)$coupon['is_active'] !== 1) {
        echo json_encode(['status' => 'error', 'message' => "Kupon promo \"{$code}\" saat ini sedang dinonaktifkan."]);
        exit;
    }

    if (!empty($coupon['valid_until']) && strtotime($coupon['valid_until']) < strtotime(date('Y-m-d'))) {
        echo json_encode([
            'status' => 'error', 
            'message' => "Kupon promo \"{$code}\" telah kedaluwarsa pada " . date('d M Y', strtotime($coupon['valid_until'])) . "."
        ]);
        exit;
    }

    $quota = (int)$coupon['quota'];
    $usedCount = (int)$coupon['used_count'];
    if ($quota > 0 && $usedCount >= $quota) {
        echo json_encode(['status' => 'error', 'message' => "Kuota pemakaian kupon \"{$code}\" sudah habis."]);
        exit;
    }

    $minSpend = (float)$coupon['min_spend'];
    if ($subtotal < $minSpend) {
        echo json_encode([
            'status' => 'error', 
            'message' => "Minimal total belanja untuk kupon ini adalah Rp " . number_format($minSpend, 0, ',', '.') . ". Belanjaan Anda saat ini Rp " . number_format($subtotal, 0, ',', '.') . "."
        ]);
        exit;
    }

    // Hitung potongan diskon
    $discountAmount = 0.00;
    $discVal = (float)$coupon['discount_value'];
    if ($coupon['discount_type'] === 'percentage') {
        $discountAmount = round(($subtotal * $discVal) / 100);
        $discountLabel = "Diskon " . (int)$discVal . "%";
    } else {
        $discountAmount = min($discVal, $subtotal);
        $discountLabel = "Potongan Rp " . number_format($discVal, 0, ',', '.');
    }

    echo json_encode([
        'status' => 'success',
        'code' => $coupon['code'],
        'discount_type' => $coupon['discount_type'],
        'discount_value' => $discVal,
        'discount_amount' => $discountAmount,
        'formatted_discount' => 'Rp ' . number_format($discountAmount, 0, ',', '.'),
        'discount_label' => $discountLabel,
        'message' => "Kupon \"{$coupon['code']}\" berhasil digunakan! Hemat Rp " . number_format($discountAmount, 0, ',', '.') . "."
    ]);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Terjadi kesalahan database: ' . $e->getMessage()]);
}
