<?php
session_start();
header('Content-Type: application/json');
require_once 'config/db.php';

if(!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Silakan masuk ke akun Anda terlebih dahulu untuk menyimpan menu favorit.']);
    exit;
}

$user_id = $_SESSION['user_id'];
$product_id = $_POST['product_id'] ?? null;

if(!$product_id) {
    echo json_encode(['status' => 'error', 'message' => 'ID produk tidak ditemukan.']);
    exit;
}

// Check if already in wishlist
$stmt = $pdo->prepare("SELECT id FROM wishlist WHERE user_id = ? AND product_id = ?");
$stmt->execute([$user_id, $product_id]);
$exists = $stmt->fetch();

if ($exists) {
    // Remove from wishlist
    $stmt = $pdo->prepare("DELETE FROM wishlist WHERE id = ?");
    $stmt->execute([$exists['id']]);
    echo json_encode(['status' => 'success', 'action' => 'removed']);
} else {
    // Add to wishlist
    $stmt = $pdo->prepare("INSERT INTO wishlist (user_id, product_id) VALUES (?, ?)");
    $stmt->execute([$user_id, $product_id]);
    echo json_encode(['status' => 'success', 'action' => 'added']);
}
?>
