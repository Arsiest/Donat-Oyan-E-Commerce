<?php
// config/db.php
$host = 'localhost';
$dbname = 'donut_shop';
$username = 'root'; // default XAMPP username
$password = ''; // default XAMPP password

try {
    // Connect to MySQL server without DB name first to create it if it doesn't exist
    $pdo = new PDO("mysql:host=$host", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Create database and select it
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname`");
    $pdo->exec("USE `$dbname`");
    
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}
?>
