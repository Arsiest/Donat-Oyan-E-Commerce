<?php
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/logger.php';

if (isset($_SESSION['user_id'])) {
    $uName = $_SESSION['user_name'] ?? ($_SESSION['full_name'] ?? 'User');
    $uRole = $_SESSION['role'] ?? 'customer';
    logActivity('logout', 'auth', "Pengguna '{$uName}' ({$uRole}) telah logout dari sistem.", 'info');
}

session_destroy();
header("Location: index.php");
exit;
?>
