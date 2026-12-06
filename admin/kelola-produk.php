<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Strictly restrict access to admin only
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login-admin.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';

// Helper function to resolve image URL properly inside the admin directory
function getAdminProductImg($url) {
    if (empty($url)) {
        return 'https://images.unsplash.com/photo-1551024601-bec78aea704b?q=80&w=300&auto=format&fit=crop';
    }
    // If it's an external URL (http/https) or data URI
    if (preg_match('#^(https?://|data:)#i', $url)) {
        return $url;
    }
    // If it already starts with ../ or /
    if (strpos($url, '../') === 0 || strpos($url, '/') === 0) {
        return $url;
    }
    // Relative path from shop root (e.g. images/donut_xxx.jpg)
    return '../' . ltrim($url, '/');
}

$success_msg = '';
$error_msg = '';
$edit_product = null;

// Handle CRUD Operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. TAMBAH ATAU PERBARUI PRODUK
    if ($action === 'save_product') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $sku = trim($_POST['sku'] ?? '');
        $category_id = (int)($_POST['category_id'] ?? 1);
        $price = (float)($_POST['price'] ?? 0);
        $stock = (int)($_POST['stock'] ?? 0);
        $min_stock = (int)($_POST['min_stock'] ?? 5);
        $description = trim($_POST['description'] ?? '');
        $image_url = trim($_POST['image_url'] ?? '');

        // Auto-generate SKU if blank
        if (empty($sku)) {
            $sku = 'DO-' . strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $name), 0, 3)) . '-' . rand(100, 999);
        }

        // Handle Image File Upload if provided
        if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            if (in_array($ext, $allowed)) {
                $target_dir = '../images/';
                if (!is_dir($target_dir)) {
                    mkdir($target_dir, 0777, true);
                }
                $filename = 'donut_' . time() . '_' . rand(100, 999) . '.' . $ext;
                $target_file = $target_dir . $filename;
                if (move_uploaded_file($_FILES['image_file']['tmp_name'], $target_file)) {
                    $image_url = 'images/' . $filename;
                }
            }
        }

        // Auto-convert Unsplash webpage link to direct CDN image URL if pasted
        if (preg_match('#^https?://(?:www\.)?unsplash\.com/photos/#i', $image_url)) {
            if (preg_match('#/photos/(?:[a-zA-Z0-9_\-]+-)?([a-zA-Z0-9_-]+)$#i', $image_url, $m)) {
                $photoId = $m[1];
                $ch = curl_init("https://unsplash.com/photos/{$photoId}/download?force=true");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_HEADER, true);
                curl_setopt($ch, CURLOPT_NOBODY, true);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 3);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
                curl_exec($ch);
                $redir = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
                curl_close($ch);
                if (!empty($redir)) {
                    $base = strtok($redir, '?');
                    $image_url = $base . '?q=80&w=500&auto=format&fit=crop';
                }
            }
        }

        // Normalize image_url (strip accidental leading ../)
        if (!empty($image_url) && !preg_match('#^https?://#i', $image_url)) {
            $image_url = preg_replace('#^\.\./#', '', $image_url);
        }

        // If editing and no new file or URL provided, preserve existing image
        if ($id > 0 && empty($image_url)) {
            $oldStmt = $pdo->prepare("SELECT image_url FROM products WHERE id = ?");
            $oldStmt->execute([$id]);
            $oldImg = $oldStmt->fetchColumn();
            if (!empty($oldImg)) {
                $image_url = $oldImg;
            }
        }

        // Default placeholder image if none provided
        if (empty($image_url)) {
            $image_url = 'https://images.unsplash.com/photo-1551024601-bec78aea704b?q=80&w=300&auto=format&fit=crop';
        }

        if (!empty($name) && $price > 0) {
            if ($id > 0) {
                // Update Product
                try {
                    $stmt = $pdo->prepare("UPDATE products SET category_id = ?, name = ?, sku = ?, price = ?, stock = ?, description = ?, image_url = ? WHERE id = ?");
                    $stmt->execute([$category_id, $name, $sku, $price, $stock, $description, $image_url, $id]);
                    $success_msg = "Produk '{$name}' (#{$id}) berhasil diperbarui & tersinkronkan ke E-Commerce!";
                } catch(PDOException $e) {
                    $error_msg = "Gagal memperbarui produk: " . $e->getMessage();
                }
            } else {
                // Insert New Product
                try {
                    $stmt = $pdo->prepare("INSERT INTO products (category_id, name, sku, price, stock, description, image_url, rating) VALUES (?, ?, ?, ?, ?, ?, ?, 5.0)");
                    $stmt->execute([$category_id, $name, $sku, $price, $stock, $description, $image_url]);
                    $success_msg = "Produk '{$name}' berhasil diterbitkan dan live di toko e-commerce!";
                } catch(PDOException $e) {
                    $error_msg = "Gagal menyimpan produk: " . $e->getMessage();
                }
            }
        } else {
            $error_msg = "Mohon isi Nama Produk dan Harga Jual dengan benar.";
        }
    }

    // 2. HAPUS PRODUK
    elseif ($action === 'delete_product') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
                $stmt->execute([$id]);
                $success_msg = "Produk #{$id} berhasil dihapus dari katalog.";
            } catch(PDOException $e) {
                $error_msg = "Gagal menghapus produk: " . $e->getMessage();
            }
        }
    }
}

// Check if Editing a Product via GET
if (isset($_GET['edit_id'])) {
    $edit_id = (int)$_GET['edit_id'];
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$edit_id]);
    $edit_product = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Fetch Categories for Dropdown
$categories = $pdo->query("SELECT * FROM categories ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch All Products for the Connected Table
$products = $pdo->query("SELECT p.*, c.name as category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Produk - Donat Oyan Admin</title>
    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-canvas: #FAF7F2;         /* Warm cream background matching dashboard */
            --card-bg: #FFFFFF;
            --brand-dark: #3B1E16;       /* Deep dark chocolate brown */
            --brand-orange: #D95328;     /* Warm terracotta / orange */
            --brand-orange-hover: #BF441D;
            --text-main: #231815;
            --text-muted: #8E7C77;
            --border-subtle: #F0EAE1;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        body {
            background-color: var(--bg-canvas);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
        }



        /* --- UNIFIED BAKERY SIDEBAR --- */
        .sidebar {
            width: 260px;
            min-width: 260px;
            background-color: #3B1E16;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 100vh;
            padding: 28px 18px 24px 18px;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .sidebar-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 8px 26px 8px;
            text-decoration: none;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            margin-bottom: 22px;
        }

        .brand-logo-box {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, #5D3528 0%, #452219 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            flex-shrink: 0;
        }

        .brand-text-box {
            display: flex;
            flex-direction: column;
            line-height: 1.15;
        }

        .brand-name {
            font-family: 'Poppins', sans-serif;
            font-size: 1.18em;
            font-weight: 800;
            color: #FFFFFF;
            letter-spacing: -0.3px;
        }

        .brand-tagline {
            font-size: 0.65em;
            font-weight: 700;
            color: #BFA598;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-top: 2px;
        }

        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 16px;
            color: #D7C4BA;
            text-decoration: none;
            font-size: 0.9em;
            font-weight: 600;
            border-radius: 12px;
            transition: all 0.22s ease;
        }

        .sidebar-link:hover {
            background: rgba(255, 255, 255, 0.08);
            color: #FFFFFF;
            transform: translateX(2px);
        }

        .sidebar-link.active-main {
            background-color: #542F24;
            color: #FFFFFF;
            font-weight: 700;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.18);
        }

        .sidebar-footer {
            margin-top: 24px;
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        
        .promo-card-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #EDE0D0;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .promo-title {
            font-size: 0.82em;
            font-weight: 700;
            color: #3B1E16;
        }

        .promo-desc {
            font-size: 0.72em;
            color: #8C7065;
            font-weight: 500;
        }

        .sidebar-profile-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 14px;
            padding: 10px 12px;
        }

        .profile-avatar-circle {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #734232;
            color: #FFFFFF;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8em;
            font-weight: 800;
            flex-shrink: 0;
        }

        .profile-user-name {
            font-size: 0.82em;
            font-weight: 700;
            color: #FFFFFF;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .profile-user-role {
            font-size: 0.7em;
            color: #BFA598;
        }

        .btn-sidebar-logout {
            color: #BFA598;
            background: transparent;
            border: none;
            padding: 6px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-sidebar-logout:hover {
            color: #FF8A80;
            background: rgba(255, 255, 255, 0.08);
        }

        /* STRICTLY 2 SUB-MENUS UNDER MANAJEMEN PRODUK */
        .sub-menu-box {
            display: flex;
            flex-direction: column;
            gap: 4px;
            margin: 6px 0 10px 14px;
            padding-left: 14px;
            border-left: 2px solid #EDF2F7;
        }

        .sub-menu-item {
            padding: 10px 16px;
            border-radius: 10px;
            text-decoration: none;
            font-size: 0.85em;
            font-weight: 600;
            color: #718096;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sub-menu-item:hover {
            background: #FFF5F2;
            color: var(--brand-orange);
        }

        /* Active Sub-menu Highlighted in Warm Vibrant Orange */
        .sub-menu-item.active-sub {
            background: var(--brand-orange);
            color: #FFFFFF;
            box-shadow: 0 4px 12px rgba(242, 92, 34, 0.3);
        }

        .sidebar-divider {
            height: 1px;
            background: #EDF2F7;
            margin: 14px 10px;
        }

        /* --- MAIN CONTENT AREA --- */
        .main-content {
            flex: 1;
            padding: 30px 40px;
            max-width: 1380px;
        }

        /* Alerts */
        .alert-bar {
            padding: 14px 20px;
            border-radius: 12px;
            font-size: 0.9em;
            font-weight: 600;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-success { background: #DEF7EC; color: #03543F; border: 1px solid #BCF0DA; }
        .alert-error { background: #FDE8E8; color: #9B1C1C; border: 1px solid #FBD5D5; }

        /* --- CARD 1: ADD NEW PRODUCT FORM (SADA X POS LAYOUT) --- */
        .form-card-container {
            background: var(--card-bg);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            padding: 32px 36px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.03);
            margin-bottom: 35px;
        }

        .form-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
            border-bottom: 1px solid #EDF2F7;
            padding-bottom: 18px;
        }

        .form-card-title {
            font-size: 1.35em;
            font-weight: 800;
            color: #1A202C;
            letter-spacing: -0.5px;
        }

        .btn-publish-orange {
            background: var(--brand-orange);
            color: #FFFFFF;
            border: none;
            padding: 12px 28px;
            border-radius: 50px;
            font-size: 0.92em;
            font-weight: 700;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 6px 18px rgba(242, 92, 34, 0.35);
            transition: all 0.25s ease;
            font-family: inherit;
        }
        .btn-publish-orange:hover {
            background: var(--brand-orange-hover);
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(242, 92, 34, 0.45);
        }

        /* 2-Column Split: Image on Left (1:1), Inputs Grid on Right */
        .product-form-layout {
            display: grid;
            grid-template-columns: 240px 1fr;
            gap: 38px;
            align-items: flex-start;
        }

        /* Left Column: Product Image Box */
        .image-upload-column {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .image-upload-box {
            width: 220px;
            height: 220px;
            border: 2px dashed #CBD5E0;
            border-radius: 18px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            background: #F8FAFC;
            position: relative;
            overflow: hidden;
            margin-bottom: 16px;
            transition: all 0.25s ease;
        }
        .image-upload-box:hover {
            border-color: var(--brand-orange);
            background: #FFF5F2;
        }

        .image-preview-elem {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: none;
        }

        .upload-icon-graphic {
            font-size: 40px;
            color: #A0AEC0;
            margin-bottom: 8px;
        }

        .btn-upload-orange {
            background: var(--brand-orange);
            color: #FFFFFF;
            border: none;
            padding: 10px 22px;
            border-radius: 50px;
            font-size: 0.88em;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(242, 92, 34, 0.25);
            transition: all 0.2s ease;
            font-family: inherit;
            margin-bottom: 8px;
        }
        .btn-upload-orange:hover {
            background: var(--brand-orange-hover);
            transform: translateY(-1px);
        }

        .upload-helper-text {
            font-size: 0.75em;
            color: #A0AEC0;
            font-weight: 500;
            line-height: 1.4;
        }

        /* Right Column: 3-Column Inputs Grid */
        .inputs-column {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .input-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .form-label {
            font-size: 0.86em;
            font-weight: 700;
            color: #2D3748;
        }

        .form-label .required {
            color: #EF4444;
        }

        .form-control-input {
            width: 100%;
            padding: 12px 16px;
            background: #FFFFFF;
            border: 1px solid #CBD5E0;
            border-radius: 10px;
            font-size: 0.9em;
            font-family: inherit;
            color: #1A202C;
            outline: none;
            transition: all 0.2s ease;
        }
        .form-control-input:focus {
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 3px rgba(242, 92, 34, 0.15);
        }

        .textarea-control {
            resize: vertical;
            min-height: 90px;
            line-height: 1.5;
        }

        .checkbox-container {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.88em;
            font-weight: 600;
            color: #2D3748;
            cursor: pointer;
            margin-top: 5px;
        }

        .checkbox-container input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--brand-orange);
            cursor: pointer;
        }

        /* --- CARD 2: CONNECTED PRODUCT LIST PREVIEW (BOTTOM SECTION) --- */
        .list-card-container {
            background: var(--card-bg);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            padding: 30px 34px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.03);
        }

        .list-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 22px;
        }

        .list-card-title {
            font-size: 1.25em;
            font-weight: 800;
            color: #1A202C;
            letter-spacing: -0.5px;
        }

        .list-card-subtitle {
            font-size: 0.84em;
            color: var(--text-muted);
            margin-top: 3px;
        }

        .table-search-input {
            padding: 8px 18px;
            border: 1px solid #CBD5E0;
            border-radius: 50px;
            font-size: 0.88em;
            outline: none;
            width: 250px;
            font-family: inherit;
        }
        .table-search-input:focus {
            border-color: var(--brand-orange);
        }

        /* Connected Table */
        .connected-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88em;
        }

        .connected-table th {
            text-align: left;
            padding: 14px 18px;
            color: #718096;
            font-weight: 700;
            background: #F8FAFC;
            border-bottom: 1px solid #EDF2F7;
        }
        .connected-table th:first-child { border-radius: 10px 0 0 10px; }
        .connected-table th:last-child { border-radius: 0 10px 10px 0; }

        .connected-table td {
            padding: 16px 18px;
            border-bottom: 1px solid #F1F5F9;
            color: #2D3748;
            vertical-align: middle;
        }
        .connected-table tr:hover td {
            background: #FDFEFE;
        }

        .product-thumb-img {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            object-fit: cover;
            border: 1px solid #E2E8F0;
            background: #F8FAFC;
        }

        .sku-code-text {
            font-size: 0.78em;
            color: #A0AEC0;
            font-weight: 600;
            margin-top: 2px;
        }

        .badge-category-pill {
            background: #EFF6FF;
            color: #2563EB;
            font-size: 0.78em;
            font-weight: 700;
            padding: 4px 12px;
            border-radius: 50px;
            display: inline-block;
        }

        .badge-stock-count {
            background: #F0FDF4;
            color: #16A34A;
            border: 1px solid #DCFCE7;
            font-size: 0.8em;
            font-weight: 800;
            padding: 4px 10px;
            border-radius: 6px;
            display: inline-block;
        }

        /* E-Commerce Live Sync Badge */
        .badge-live-sync {
            background: #DEF7EC;
            color: #03543F;
            font-size: 0.8em;
            font-weight: 700;
            padding: 5px 14px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .badge-live-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10B981;
        }

        /* CRUD Action Buttons */
        .actions-group {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-table-edit {
            background: #3B82F6;
            color: #FFFFFF;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-table-edit:hover { background: #2563EB; transform: scale(1.05); }

        .btn-table-delete {
            background: #EF4444;
            color: #FFFFFF;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            transition: all 0.2s;
        }
        .btn-table-delete:hover { background: #DC2626; transform: scale(1.05); }
    </style>
    <!-- Immediate sidebar state check to prevent layout flash -->
    <script>
        (function() {
            try {
                if (localStorage.getItem('donat_sidebar_collapsed') === 'true' && window.innerWidth > 768) {
                    document.documentElement.classList.add('sidebar-preload-collapsed');
                }
            } catch(e) {}
        })();
    </script>
    <link rel="stylesheet" href="../assets/css/admin-sidebar.css?v=2.2">
</head>
<body>

    <!-- UNIFIED FULL-HEIGHT BAKERY SIDEBAR -->
        <!-- ========================================================================= -->
    <!-- 1. LEFT SIDEBAR: DARK CHOCOLATE BROWN (GEMINI AI COLLAPSIBLE)             -->
    <!-- ========================================================================= -->
        <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

        <!-- MAIN CONTENT -->
        <main class="main-content">
            
            <!-- TOP PAGE BAR -->
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px;">
                <div>
                    <h1 style="font-family:'Poppins',sans-serif; font-size:1.6em; font-weight:800; color:#231815;">Manajemen Produk Donat</h1>
                    <p style="font-size:0.88em; color:#8E7C77; margin-top:3px;">Kelola stok, harga, varian donat, dan katalog toko online.</p>
                </div>
            </div>

            <?php if($success_msg): ?>
                <div class="alert-bar alert-success">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="vertical-align: -1px; margin-right: 3px;"><polyline points="20 6 9 17 4 12"></polyline></svg> <?php echo htmlspecialchars($success_msg); ?>
                </div>
            <?php endif; ?>

            <?php if($error_msg): ?>
                <div class="alert-bar alert-error">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:4px;"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg> <?php echo htmlspecialchars($error_msg); ?>
                </div>
            <?php endif; ?>

            <!-- ========================================================================= -->
            <!-- 1. ADD NEW PRODUCT CARD (SADA X POS FORM LAYOUT)                         -->
            <!-- ========================================================================= -->
            <div class="form-card-container" id="tambah-produk-section">
                
                <form action="kelola-produk.php" method="POST" enctype="multipart/form-data" id="product-form">
                    <input type="hidden" name="action" value="save_product">
                    <input type="hidden" name="id" value="<?php echo $edit_product['id'] ?? 0; ?>">

                    <div class="form-card-header">
                        <h2 class="form-card-title">
                            <?php echo $edit_product ? 'Edit Data Produk' : 'Tambah Produk Baru'; ?>
                        </h2>
                        
                        <button type="submit" class="btn-publish-orange">
                            <span><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-2px; margin-right:4px;"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg></span> 
                            <?php echo $edit_product ? 'Perbarui & Simpan Perubahan' : 'Simpan & Terbitkan ke Toko'; ?>
                        </button>
                    </div>

                    <div class="product-form-layout">
                        
                        <!-- Left Column: 1:1 Square Image Upload Box -->
                        <div class="image-upload-column">
                            <label for="image_file_input" style="cursor: pointer; width: 100%;">
                                <div class="image-upload-box" id="image-box">
                                    <?php 
                                        $initialImg = $edit_product['image_url'] ?? ''; 
                                        $hasImg = !empty($initialImg);
                                        $initialImgSrc = getAdminProductImg($initialImg);
                                    ?>
                                    <img src="<?php echo htmlspecialchars($initialImgSrc); ?>" id="preview-img" class="image-preview-elem" style="<?php echo $hasImg ? 'display: block;' : ''; ?>" alt="Preview" onerror="this.src='https://images.unsplash.com/photo-1551024601-bec78aea704b?q=80&w=300&auto=format&fit=crop';">
                                    
                                    <div id="placeholder-content" style="<?php echo $hasImg ? 'display: none;' : ''; ?>">
                                        <div class="upload-icon-graphic"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg></div>
                                        <div style="font-weight: 700; color: #718096; font-size: 0.85em;">Pilih Foto Donat</div>
                                    </div>
                                </div>
                            </label>

                            <input type="file" name="image_file" id="image_file_input" accept="image/*" style="display: none;" onchange="previewSelectedFile(event)">
                            
                            <button type="button" class="btn-upload-orange" onclick="document.getElementById('image_file_input').click()">
                                + Unggah Foto Donat
                            </button>

                            <!-- Optional Image URL fallback -->
                            <div style="width: 100%; margin-top: 6px;">
                                <input type="text" name="image_url" id="image_url_input" class="form-control-input" style="font-size: 0.78em; padding: 6px 10px;" placeholder="Atau tempel tautan gambar..." value="<?php echo htmlspecialchars($initialImg); ?>" oninput="previewUrlInput(this.value)">
                            </div>

                            <p class="upload-helper-text" style="margin-top: 8px;">
                                Maks. Ukuran File: 5MB<br>Rasio Aspek 1:1 (Persegi)
                            </p>
                        </div>

                        <!-- Right Column: 3-Column Inputs Grid -->
                        <div class="inputs-column">
                            
                            <!-- Row 1: Nama Produk, SKU / Kode, Kategori -->
                            <div class="input-grid-3">
                                <div class="form-group">
                                    <label class="form-label">Nama Produk <span class="required">*</span></label>
                                    <input type="text" name="name" class="form-control-input" placeholder="Nama Produk" required value="<?php echo htmlspecialchars($edit_product['name'] ?? ''); ?>">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">SKU / Kode</label>
                                    <input type="text" name="sku" class="form-control-input" placeholder="SKU / Kode" value="<?php echo htmlspecialchars($edit_product['sku'] ?? ''); ?>">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Kategori <span class="required">*</span></label>
                                    <select name="category_id" class="form-control-input">
                                        <?php foreach($categories as $cat): ?>
                                             <option value="<?php echo $cat['id']; ?>" <?php echo (isset($edit_product['category_id']) && $edit_product['category_id'] == $cat['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($cat['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Row 2: Harga Jual, Stok Tersedia, Batas Stok Minimum -->
                            <div class="input-grid-3">
                                <div class="form-group">
                                    <label class="form-label">Harga Jual (Rp) <span class="required">*</span></label>
                                    <input type="number" step="500" name="price" class="form-control-input" placeholder="Harga Jual (Rp, misal: 5000)" required value="<?php echo htmlspecialchars($edit_product['price'] ?? ''); ?>">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Stok Tersedia <span class="required">*</span></label>
                                    <input type="number" name="stock" class="form-control-input" placeholder="Stok" required value="<?php echo htmlspecialchars($edit_product['stock'] ?? '50'); ?>">
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Batas Stok Minimum</label>
                                    <input type="number" name="min_stock" class="form-control-input" placeholder="Batas Stok Minimum" value="5">
                                </div>
                            </div>

                            <!-- Row 3: Deskripsi Produk Textarea -->
                            <div class="form-group">
                                <label class="form-label">Deskripsi Produk</label>
                                <textarea name="description" class="form-control-input textarea-control" placeholder="Tuliskan deskripsi produk... Jelaskan cita rasa, bahan premium, dan pilihan topping donat..."><?php echo htmlspecialchars($edit_product['description'] ?? ''); ?></textarea>
                            </div>

                            <!-- Row 4: Auto-sync E-Commerce Checkbox -->
                            <label class="checkbox-container">
                                <input type="checkbox" name="auto_sync" value="1" checked>
                                <span>Kelola Stok & Sinkronkan ke Toko Otomatis</span>
                            </label>

                        </div>

                    </div>
                </form>

            </div>

            <!-- ========================================================================= -->
            <!-- 2. CONNECTED PRODUCT LIST PREVIEW (BOTTOM SECTION)                       -->
            <!-- ========================================================================= -->
            <div class="list-card-container" id="daftar-produk-section">
                
                <div class="list-card-header">
                    <div>
                        <h3 class="list-card-title">Daftar Produk Aktif (Tersambung ke E-Commerce)</h3>
                        <p class="list-card-subtitle">Produk yang aktif ditampilkan di katalog website pembeli Donat Oyan</p>
                    </div>

                    <div>
                        <input type="text" class="table-search-input" placeholder="Cari nama atau SKU donat..." oninput="filterProductTable(this.value)">
                    </div>
                </div>

                <table class="connected-table">
                    <thead>
                        <tr>
                            <th style="width: 70px;">Gambar</th>
                            <th>Nama Produk</th>
                            <th>Kategori</th>
                            <th>Harga</th>
                            <th>Stok</th>
                            <th>Status Toko</th>
                            <th style="width: 90px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="table-product-body">
                        <?php if(empty($products)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 40px; color: #718096;">
                                    Belum ada produk yang tersambung ke database e-commerce.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($products as $p): ?>
                            <tr class="product-row-item" data-search="<?php echo strtolower(htmlspecialchars($p['name'] . ' ' . ($p['sku'] ?? ''))); ?>">
                                <td>
                                    <img src="<?php echo htmlspecialchars(getAdminProductImg($p['image_url'])); ?>" class="product-thumb-img" alt="<?php echo htmlspecialchars($p['name']); ?>" onerror="this.src='https://images.unsplash.com/photo-1551024601-bec78aea704b?q=80&w=300&auto=format&fit=crop';">
                                </td>
                                <td>
                                    <div style="font-weight: 700; color: #1A202C;"><?php echo htmlspecialchars($p['name']); ?></div>
                                    <div class="sku-code-text">SKU: <?php echo htmlspecialchars($p['sku'] ?? 'DO-00' . $p['id']); ?></div>
                                </td>
                                <td>
                                    <span class="badge-category-pill"><?php echo htmlspecialchars($p['category_name'] ?? 'Donat'); ?></span>
                                </td>
                                <td style="font-weight: 800; color: #1A202C;">Rp <?php echo number_format($p['price'], 0, ',', '.'); ?></td>
                                <td>
                                    <span class="badge-stock-count"><?php echo (int)$p['stock']; ?> Pcs</span>
                                </td>
                                <td>
                                    <span class="badge-live-sync">
                                        <span class="badge-live-dot"></span>
                                        Aktif di Toko
                                    </span>
                                </td>
                                <td>
                                    <div class="actions-group">
                                        <!-- Edit Action: Pre-fills top form -->
                                        <a href="kelola-produk.php?edit_id=<?php echo $p['id']; ?>" class="btn-table-edit" title="Ubah Produk">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:-1px; margin-right:3px;"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </a>

                                        <!-- Delete Action -->
                                        <form method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menghapus produk ini?');" style="margin: 0;">
                                            <input type="hidden" name="action" value="delete_product">
                                            <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
                                            <button type="submit" class="btn-table-delete" title="Hapus Produk"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

            </div>

        </main>

    <script>
        // Smooth scroll helper for sidebar sub-menus
        function scrollToSection(sectionId) {
            const elem = document.getElementById(sectionId);
            if (elem) {
                elem.scrollIntoView({ behavior: 'smooth' });
            }
        }

        // Live file preview for square 1:1 image box
        function previewSelectedFile(event) {
            const file = event.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const previewImg = document.getElementById('preview-img');
                    const placeholder = document.getElementById('placeholder-content');
                    previewImg.src = e.target.result;
                    previewImg.style.display = 'block';
                    placeholder.style.display = 'none';
                };
                reader.readAsDataURL(file);
            }
        }

        // Live URL preview
        function previewUrlInput(url) {
            const previewImg = document.getElementById('preview-img');
            const placeholder = document.getElementById('placeholder-content');
            url = url.trim();
            if (url !== '') {
                let displaySrc = url;
                if (!url.match(/^(https?:\/\/|data:|\/|\.\.\/)/i)) {
                    displaySrc = '../' + url;
                }
                previewImg.src = displaySrc;
                previewImg.style.display = 'block';
                placeholder.style.display = 'none';
            } else {
                previewImg.style.display = 'none';
                placeholder.style.display = 'block';
            }
        }

        // Live Search in Connected Product Table
        function filterProductTable(query) {
            query = query.toLowerCase().trim();
            const rows = document.querySelectorAll('.product-row-item');
            rows.forEach(row => {
                const searchStr = row.getAttribute('data-search');
                if (searchStr.includes(query)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }
    </script>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>
</body>
</html>
