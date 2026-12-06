<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/db.php'; 

$cart_count = 0;
if(isset($_SESSION['user_id'])) {
    // Check if user actually exists (handles stale sessions after DB reset)
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    if (!$stmt->fetch()) {
        session_destroy();
        header("Location: login.php");
        exit;
    }

    $stmt = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $cart_count = $stmt->fetchColumn() ?: 0;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donat Oyan - Toko Donat Lezat & Lembut</title>
    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<?php 
$currentPage = basename($_SERVER['PHP_SELF']); 
?>
<body class="bg-cream">
    <!-- Top Bar -->
    <div class="top-bar">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
        <span>PROMO SPESIAL: GRATIS ONGKIR untuk pesanan di atas Rp 50.000!</span>
    </div>

    <!-- Main Navigation -->
    <nav class="main-nav">
        <div class="logo">
            <a href="index.php" style="text-decoration: none; color: var(--login-bg-maroon); font-size: 1.8em; font-weight: 900; letter-spacing: -0.5px; font-family: 'Poppins', sans-serif; display: flex; align-items: center; gap: 8px;">
                <span>Donat Oyan</span>
            </a>
        </div>
        <div class="nav-links">
            <a href="index.php" class="<?php echo ($currentPage == 'index.php') ? 'active' : ''; ?>">Beranda</a>
            <a href="catalog.php" class="<?php echo ($currentPage == 'catalog.php') ? 'active' : ''; ?>">Menu</a>
            <a href="about.php" class="<?php echo ($currentPage == 'about.php') ? 'active' : ''; ?>">Tentang Kami</a>
            <a href="contact.php" class="<?php echo ($currentPage == 'contact.php') ? 'active' : ''; ?>">Hubungi Kami</a>
        </div>
        <div class="nav-actions" style="display:flex; align-items:center; gap: 15px;">
            <a href="cart.php" style="color: var(--text-dark); text-decoration: none; font-weight: 700; display: flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 50px; background: rgba(109, 33, 79, 0.05); transition: all 0.2s ease;">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: var(--login-bg-maroon);"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                <span>Keranjang</span>
                <span class="cart-count-badge"><?php echo (int)$cart_count; ?></span>
            </a>
            <?php if(isset($_SESSION['user_id'])): ?>
                <a href="account.php" class="btn btn-outline-pink" style="display: inline-flex; align-items: center; gap: 7px; padding: 8px 20px; font-size: 0.92em;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                    <span>Akun Saya</span>
                </a>
            <?php else: ?>
                <a href="login.php" class="btn btn-capsule" style="padding: 8px 24px; font-size: 0.92em;">Masuk</a>
            <?php endif; ?>
        </div>
    </nav>
