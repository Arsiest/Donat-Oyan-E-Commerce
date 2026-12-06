<?php
session_start();
require_once 'config/db.php';

if(!isset($_SESSION['user_id'])) {
    if (isset($_POST['is_ajax']) && $_POST['is_ajax']) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Silakan masuk ke akun Anda terlebih dahulu untuk menambahkan donat ke keranjang belanja.']);
        exit;
    }
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $user_id = $_SESSION['user_id'];
    
    if ($action == 'add') {
        $product_id = $_POST['product_id'];
        $qty = $_POST['qty'] ?? 1;
        $is_ajax = $_POST['is_ajax'] ?? 0;
        
        try {
            $stmt = $pdo->prepare("SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ?");
            $stmt->execute([$user_id, $product_id]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                $stmt = $pdo->prepare("UPDATE cart SET quantity = quantity + ? WHERE id = ?");
                $stmt->execute([$qty, $existing['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)");
                $stmt->execute([$user_id, $product_id, $qty]);
            }
        } catch (PDOException $e) {
            // Error 23000 is Integrity constraint violation (likely stale session)
            if ($e->getCode() == '23000') {
                session_destroy();
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'message' => 'Sesi tidak valid atau telah kedaluwarsa. Silakan login ulang.']);
                    exit;
                } else {
                    header("Location: login.php");
                    exit;
                }
            }
            throw $e;
        }
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'success', 'message' => 'Berhasil ditambahkan ke keranjang belanja!']);
            exit;
        } else {
            header("Location: catalog.php");
            exit;
        }
    }
    
    if ($action == 'remove') {
        $cart_id = $_POST['cart_id'];
        $stmt = $pdo->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?");
        $stmt->execute([$cart_id, $user_id]);
        header("Location: cart.php");
        exit;
    }
    
    if ($action == 'update') {
        $cart_id = $_POST['cart_id'];
        $qty = $_POST['qty'];
        if ($qty > 0) {
            $stmt = $pdo->prepare("UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$qty, $cart_id, $user_id]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?");
            $stmt->execute([$cart_id, $user_id]);
        }
        header("Location: cart.php");
        exit;
    }
}
?>
