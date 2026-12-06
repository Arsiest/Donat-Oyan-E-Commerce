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

// Ensure settings table exists
$pdo->exec("CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(100) PRIMARY KEY,
    setting_value TEXT
)");

// Default settings combining Store, Midtrans, Shipping, and Notifications
$defaultSettings = [
    // 1. Profil Toko
    'store_name' => 'Donat Oyan',
    'store_slogan' => 'Hari Lebih Manis Bersama Donat Oyan',
    'store_phone' => '0812-3456-7890',
    'store_email' => 'order@donutoyan.com',
    'store_address' => 'Jl. Kebahagiaan Manis No. 88, Jakarta Selatan',
    'store_status' => 'open', // open | closed
    'store_hours_open' => '08:00',
    'store_hours_close' => '21:00',
    'store_closed_message' => 'Maaf, saat ini dapur Donat Oyan sedang tutup untuk persiapan adonan segar. Silakan kembali pada jam buka operasional!',
    'store_currency' => 'IDR',
    'store_timezone' => 'Asia/Jakarta',

    // 2. Pembayaran & Midtrans
    'midtrans_environment' => 'sandbox',
    'midtrans_server_key' => 'Mid-server-Ayrn0yFRjoDrDsf77JV0ZV3t',
    'midtrans_client_key' => 'SB-Mid-client-0sIe5bB17YqX_t1F',
    'payment_qris_active' => '1',
    'payment_va_active' => '1',
    'payment_cash_active' => '1',

    // 3. Logistik & Pengiriman
    'shipping_flat_rate' => '10000',
    'shipping_free_threshold' => '50000',
    'shipping_max_radius' => '15',
    'pickup_option_active' => '1',

    // 4. Notifikasi WhatsApp
    'wa_notification_active' => '1',
    'wa_admin_number' => '081234567890',
    'wa_template_order' => 'Halo {nama}, pesanan donat Anda #{order_id} sebesar Rp {total} telah kami terima dan sedang diproses dengan cinta oleh tim Donat Oyan!'
];

$success_msg = '';
$error_msg = '';

$adminId = (int)$_SESSION['user_id'];
$adminUserStmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE id = ?");
$adminUserStmt->execute([$adminId]);
$adminUser = $adminUserStmt->fetch(PDO::FETCH_ASSOC);

// Active Tab handler (default: store)
$activeTab = $_POST['active_tab'] ?? $_GET['tab'] ?? 'store';
if (!in_array($activeTab, ['store', 'payment', 'admin'])) {
    $activeTab = 'store';
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_all' || $action === 'save_settings') {
        try {
            // Text inputs
            $keysToSave = [
                // Store
                'store_name',
                'store_slogan',
                'store_phone',
                'store_email',
                'store_address',
                'store_status',
                'store_hours_open',
                'store_hours_close',
                'store_closed_message',
                'store_currency',
                'store_timezone',
                // Midtrans & Shipping
                'midtrans_environment',
                'midtrans_server_key',
                'midtrans_client_key',
                'shipping_flat_rate',
                'shipping_free_threshold',
                'shipping_max_radius',
                'wa_admin_number',
                'wa_template_order'
            ];

            // Checkbox inputs (0 or 1)
            $checkboxKeys = [
                'payment_qris_active',
                'payment_va_active',
                'payment_cash_active',
                'pickup_option_active',
                'wa_notification_active'
            ];

            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");

            foreach ($keysToSave as $k) {
                if (isset($_POST[$k])) {
                    $val = trim($_POST[$k]);
                    $stmt->execute([$k, $val]);
                }
            }

            // Only update checkboxes if this tab was submitted or in save_all
            if ($activeTab === 'payment' || isset($_POST['submitted_payment'])) {
                foreach ($checkboxKeys as $ck) {
                    $val = isset($_POST[$ck]) ? '1' : '0';
                    $stmt->execute([$ck, $val]);
                }
            }

            // Update Admin Profile if submitted
            if ($activeTab === 'admin' || isset($_POST['submitted_admin'])) {
                $newAdminName = trim($_POST['admin_name'] ?? '');
                $newAdminEmail = trim($_POST['admin_email'] ?? '');
                $newPassword = trim($_POST['new_password'] ?? '');
                $confirmPassword = trim($_POST['confirm_password'] ?? '');

                if (!empty($newAdminName) && !empty($newAdminEmail)) {
                    if (!empty($newPassword)) {
                        if ($newPassword === $confirmPassword) {
                            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                            $updAdmin = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, password = ? WHERE id = ?");
                            $updAdmin->execute([$newAdminName, $newAdminEmail, $hash, $adminId]);
                            $_SESSION['full_name'] = $newAdminName;
                        } else {
                            $error_msg = 'Konfirmasi kata sandi baru tidak cocok!';
                        }
                    } else {
                        $updAdmin = $pdo->prepare("UPDATE users SET full_name = ?, email = ? WHERE id = ?");
                        $updAdmin->execute([$newAdminName, $newAdminEmail, $adminId]);
                        $_SESSION['full_name'] = $newAdminName;
                    }
                }
            }

            if (empty($error_msg)) {
                $success_msg = 'Pengaturan sistem berhasil disimpan!';
                // Refresh admin user
                $adminUserStmt->execute([$adminId]);
                $adminUser = $adminUserStmt->fetch(PDO::FETCH_ASSOC);
            }
        } catch (PDOException $e) {
            $error_msg = 'Gagal menyimpan pengaturan: ' . $e->getMessage();
        }
    }
}

// Fetch saved settings
$savedSettings = $pdo->query("SELECT setting_key, setting_value FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
$cfg = array_merge($defaultSettings, $savedSettings);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Toko &amp; Akun - Donat Oyan</title>
    <!-- Google Fonts: Plus Jakarta Sans & Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-canvas: #FAF7F2;         /* Warm Soft Off-White / Cream Canvas */
            --card-bg: #FFFFFF;
            --card-border: #F0EAE1;
            --brand-dark: #3B1E16;       /* Deep dark chocolate brown */
            --brand-orange: #D95328;     /* Warm terracotta / orange */
            --brand-orange-hover: #BF441D;
            --text-heading: #231815;
            --text-body: #4A3E3B;
            --text-muted: #8E7C77;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        body {
            background-color: var(--bg-canvas);
            color: var(--text-body);
            min-height: 100vh;
            display: flex;
            overflow-x: hidden;
        }



        .btn-view-shop {
            background: #FFFFFF;
            border: 1px solid var(--card-border);
            color: #554540;
            text-decoration: none;
            font-size: 0.85em;
            font-weight: 600;
            padding: 9px 18px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
            transition: all 0.2s;
            white-space: nowrap;
        }
        .btn-view-shop:hover {
            background: #F8FAFC;
            color: #1A202C;
        }

        /* --- MAIN CONTENT AREA --- */
        .main-content {
            flex: 1;
            padding: 32px 42px 48px 42px;
            max-width: 1400px;
            overflow-y: auto;
        }

        /* Alerts */
        .alert-banner {
            padding: 14px 20px;
            border-radius: 12px;
            font-size: 0.88em;
            font-weight: 600;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-success { background: #DEF7EC; color: #03543F; border: 1px solid #BCF0DA; }
        .alert-error { background: #FDE8E8; color: #9B1C1C; border: 1px solid #FBD5D5; }

        /* --- TABS NAVIGATION BAR --- */
        .settings-tabs-nav {
            display: flex;
            gap: 10px;
            margin-bottom: 28px;
            background: #FFFFFF;
            padding: 6px;
            border-radius: 16px;
            border: 1px solid var(--card-border);
            width: fit-content;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
        }

        .tab-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 22px;
            border-radius: 12px;
            border: none;
            background: transparent;
            color: #718096;
            font-size: 0.9em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.22s ease;
            font-family: inherit;
        }

        .tab-btn:hover {
            color: var(--brand-dark);
            background: #FAF7F2;
        }

        .tab-btn.active {
            background: var(--brand-dark);
            color: #FFFFFF;
            font-weight: 700;
            box-shadow: 0 4px 14px rgba(59, 30, 22, 0.2);
        }

        .tab-content-pane {
            display: none;
            animation: fadeInTab 0.25s ease-out;
        }

        .tab-content-pane.active {
            display: block;
        }

        @keyframes fadeInTab {
            from { opacity: 0; transform: translateY(6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Setting Card */
        .setting-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 18px;
            padding: 28px 32px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            margin-bottom: 26px;
        }

        .setting-header {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 22px;
            padding-bottom: 16px;
            border-bottom: 1px solid #EDF2F7;
        }

        .setting-header-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: #FFF5F2;
            color: var(--brand-orange);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .setting-title {
            font-size: 1.18em;
            font-weight: 800;
            color: var(--text-heading);
            font-family: 'Poppins', sans-serif;
        }

        .setting-desc {
            font-size: 0.82em;
            color: var(--text-muted);
            margin-top: 2px;
        }

        .form-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .form-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }

        .form-grid-4 {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 18px;
        }

        .form-label {
            font-size: 0.85em;
            font-weight: 700;
            color: #2D3748;
        }

        .form-input {
            width: 100%;
            padding: 11px 16px;
            background: #F8FAFC;
            border: 1.5px solid #E2E8F0;
            border-radius: 10px;
            font-size: 0.9em;
            color: #1A202C;
            outline: none;
            transition: all 0.2s ease;
            font-family: inherit;
        }

        .form-input:focus {
            background: #FFFFFF;
            border-color: var(--brand-orange);
            box-shadow: 0 0 0 3px rgba(217, 83, 40, 0.15);
        }

        /* Status Selection Radio Buttons */
        .status-choice-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 18px;
        }

        .status-choice-card {
            border: 2px solid #E2E8F0;
            border-radius: 12px;
            padding: 16px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
            cursor: pointer;
            transition: all 0.2s;
            background: #F8FAFC;
        }

        .status-choice-card:hover {
            border-color: #CBD5E0;
            background: #FFFFFF;
        }

        .status-choice-card.selected {
            border-color: var(--brand-orange);
            background: #FFF9F7;
        }

        .checkbox-pill-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 18px;
            background: #F8FAFC;
            border: 1.5px solid #E2E8F0;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .checkbox-pill-item:hover {
            background: #FFF9F7;
            border-color: var(--brand-orange);
        }

        .checkbox-pill-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--brand-orange);
            cursor: pointer;
        }

        .btn-submit-pill {
            background: var(--brand-orange);
            color: #FFFFFF;
            border: none;
            padding: 13px 30px;
            border-radius: 50px;
            font-size: 0.92em;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 16px rgba(217, 83, 40, 0.3);
            transition: all 0.25s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-family: inherit;
        }

        .btn-submit-pill:hover {
            background: var(--brand-orange-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(217, 83, 40, 0.4);
        }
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
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; gap:20px; flex-wrap:wrap;">
            <div>
                <h1 style="font-family:'Poppins',sans-serif; font-size:1.6em; font-weight:800; color:var(--text-heading);">Pengaturan Toko &amp; Sistem</h1>
                <p style="font-size:0.88em; color:var(--text-muted); margin-top:3px;">Profil toko, konfigurasi pembayaran, pengiriman, dan akun administrator sesuai fitur yang tersedia.</p>
            </div>
        </div>

        <?php if($success_msg): ?>
            <div class="alert-banner alert-success">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                <span><?php echo htmlspecialchars($success_msg); ?></span>
            </div>
        <?php endif; ?>

        <?php if($error_msg): ?>
            <div class="alert-banner alert-error">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                <span><?php echo htmlspecialchars($error_msg); ?></span>
            </div>
        <?php endif; ?>

        <!-- TABS NAVIGATION BAR -->
        <div class="settings-tabs-nav">
            <button type="button" class="tab-btn <?php echo $activeTab === 'store' ? 'active' : ''; ?>" data-target="pane-store" onclick="switchSettingsTab('pane-store', 'store')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                <span>Profil Toko</span>
            </button>
            <button type="button" class="tab-btn <?php echo $activeTab === 'payment' ? 'active' : ''; ?>" data-target="pane-payment" onclick="switchSettingsTab('pane-payment', 'payment')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                <span>Pembayaran &amp; Pengiriman</span>
            </button>
            <button type="button" class="tab-btn <?php echo $activeTab === 'admin' ? 'active' : ''; ?>" data-target="pane-admin" onclick="switchSettingsTab('pane-admin', 'admin')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                <span>Akun Admin</span>
            </button>
        </div>

        <form method="POST" action="pengaturan.php" id="settingsForm">
            <input type="hidden" name="action" value="save_settings">
            <input type="hidden" name="active_tab" id="active_tab_field" value="<?php echo htmlspecialchars($activeTab); ?>">

            <!-- ================================================================= -->
            <!-- TAB PANE 1: PROFIL TOKO                                           -->
            <!-- ================================================================= -->
            <div class="tab-content-pane <?php echo $activeTab === 'store' ? 'active' : ''; ?>" id="pane-store">
                
                <!-- Identitas Resmi Toko -->
                <div class="setting-card">
                    <div class="setting-header">
                        <div class="setting-header-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                        </div>
                        <div>
                            <h2 class="setting-title">Identitas &amp; Profil Gerai Toko</h2>
                            <p class="setting-desc">Informasi resmi toko donat yang ditampilkan pada website publik, nota pesanan, dan laporan.</p>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">Nama Gerai Toko</label>
                            <input type="text" name="store_name" value="<?php echo htmlspecialchars($cfg['store_name']); ?>" required class="form-input">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Slogan / Tagline Toko</label>
                            <input type="text" name="store_slogan" value="<?php echo htmlspecialchars($cfg['store_slogan']); ?>" class="form-input">
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">No. Telepon / WhatsApp Resmi Toko</label>
                            <input type="text" name="store_phone" value="<?php echo htmlspecialchars($cfg['store_phone']); ?>" class="form-input">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Alamat Email Layanan Pelanggan</label>
                            <input type="email" name="store_email" value="<?php echo htmlspecialchars($cfg['store_email']); ?>" class="form-input">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Alamat Fisik Gerai Toko</label>
                        <textarea name="store_address" rows="3" class="form-input" style="resize: vertical;"><?php echo htmlspecialchars($cfg['store_address']); ?></textarea>
                    </div>
                </div>

                <!-- Jam Operasional & Status Buka/Tutup -->
                <div class="setting-card">
                    <div class="setting-header">
                        <div class="setting-header-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        </div>
                        <div>
                            <h2 class="setting-title">Jam Operasional &amp; Status Gerai</h2>
                            <p class="setting-desc">Atur ketersediaan penerimaan pesanan pelanggan secara langsung.</p>
                        </div>
                    </div>

                    <div class="status-choice-grid">
                        <label class="status-choice-card <?php echo $cfg['store_status'] === 'open' ? 'selected' : ''; ?>" onclick="selectStatus(this, 'open')">
                            <input type="radio" name="store_status" value="open" <?php echo $cfg['store_status'] === 'open' ? 'checked' : ''; ?> style="margin-top: 3px;">
                            <div>
                                <div style="font-weight: 700; color: #047857; display: flex; align-items: center; gap: 6px;">
                                    <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background:#10B981;"></span>
                                    Buka (Menerima Pesanan Online)
                                </div>
                                <div style="font-size: 0.8em; color: var(--text-muted); margin-top: 3px;">Pelanggan dapat menjelajahi menu, menambahkan ke keranjang, dan melakukan checkout transaksi.</div>
                            </div>
                        </label>

                        <label class="status-choice-card <?php echo $cfg['store_status'] === 'closed' ? 'selected' : ''; ?>" onclick="selectStatus(this, 'closed')">
                            <input type="radio" name="store_status" value="closed" <?php echo $cfg['store_status'] === 'closed' ? 'checked' : ''; ?> style="margin-top: 3px;">
                            <div>
                                <div style="font-weight: 700; color: #B91C1C; display: flex; align-items: center; gap: 6px;">
                                    <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background:#EF4444;"></span>
                                    Tutup Sementara
                                </div>
                                <div style="font-size: 0.8em; color: var(--text-muted); margin-top: 3px;">Pelanggan tetap dapat melihat katalog produk tetapi tombol checkout akan dinonaktifkan sementara.</div>
                            </div>
                        </label>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">Jam Buka Gerai</label>
                            <input type="time" name="store_hours_open" value="<?php echo htmlspecialchars($cfg['store_hours_open']); ?>" class="form-input">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Jam Tutup Gerai</label>
                            <input type="time" name="store_hours_close" value="<?php echo htmlspecialchars($cfg['store_hours_close']); ?>" class="form-input">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Pesan Otomatis Saat Toko Tutup</label>
                        <textarea name="store_closed_message" rows="2" class="form-input" style="resize: vertical;"><?php echo htmlspecialchars($cfg['store_closed_message']); ?></textarea>
                    </div>
                </div>

                <div style="text-align: right; margin-bottom: 30px;">
                    <button type="submit" class="btn-submit-pill">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                        <span>Simpan Profil Toko</span>
                    </button>
                </div>

            </div>

            <!-- ================================================================= -->
            <!-- TAB PANE 2: PEMBAYARAN & PENGIRIMAN                               -->
            <!-- ================================================================= -->
            <div class="tab-content-pane <?php echo $activeTab === 'payment' ? 'active' : ''; ?>" id="pane-payment">
                <input type="hidden" name="submitted_payment" value="1">

                <!-- Gateway Midtrans -->
                <div class="setting-card">
                    <div class="setting-header">
                        <div class="setting-header-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                        </div>
                        <div>
                            <h2 class="setting-title">Payment Gateway Midtrans (Snap API)</h2>
                            <p class="setting-desc">Konfigurasi kredensial integrasi pembayaran online otomatis Midtrans Snap.</p>
                        </div>
                    </div>

                    <div class="form-grid-3">
                        <div class="form-group">
                            <label class="form-label">Mode Lingkungan (Environment)</label>
                            <select name="midtrans_environment" class="form-input">
                                <option value="sandbox" <?php echo $cfg['midtrans_environment'] === 'sandbox' ? 'selected' : ''; ?>>Sandbox (Pengujian/Development)</option>
                                <option value="production" <?php echo $cfg['midtrans_environment'] === 'production' ? 'selected' : ''; ?>>Production (Live Transaksi Riil)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Server Key</label>
                            <input type="text" name="midtrans_server_key" value="<?php echo htmlspecialchars($cfg['midtrans_server_key']); ?>" class="form-input" style="font-family: monospace; font-size: 0.85em;">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Client Key</label>
                            <input type="text" name="midtrans_client_key" value="<?php echo htmlspecialchars($cfg['midtrans_client_key']); ?>" class="form-input" style="font-family: monospace; font-size: 0.85em;">
                        </div>
                    </div>
                </div>

                <!-- Metode Pembayaran Aktif -->
                <div class="setting-card">
                    <div class="setting-header">
                        <div class="setting-header-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
                        </div>
                        <div>
                            <h2 class="setting-title">Pilihan Metode Pembayaran Aktif</h2>
                            <p class="setting-desc">Aktifkan atau nonaktifkan channel pembayaran yang dapat dipilih oleh pelanggan saat checkout.</p>
                        </div>
                    </div>

                    <div class="form-grid-3">
                        <label class="checkbox-pill-item">
                            <input type="checkbox" name="payment_qris_active" value="1" <?php echo $cfg['payment_qris_active'] === '1' ? 'checked' : ''; ?>>
                            <div>
                                <div style="font-weight: 700; color: #1A202C;">QRIS Otomatis (GoPay/ShopeePay)</div>
                                <div style="font-size: 0.78em; color: var(--text-muted);">Midtrans Snap QRIS dynamic</div>
                            </div>
                        </label>

                        <label class="checkbox-pill-item">
                            <input type="checkbox" name="payment_va_active" value="1" <?php echo $cfg['payment_va_active'] === '1' ? 'checked' : ''; ?>>
                            <div>
                                <div style="font-weight: 700; color: #1A202C;">Virtual Account (BCA/Mandiri/BRI)</div>
                                <div style="font-size: 0.78em; color: var(--text-muted);">Transfer bank real-time verifikasi</div>
                            </div>
                        </label>

                        <label class="checkbox-pill-item">
                            <input type="checkbox" name="payment_cash_active" value="1" <?php echo $cfg['payment_cash_active'] === '1' ? 'checked' : ''; ?>>
                            <div>
                                <div style="font-weight: 700; color: #1A202C;">Bayar di Tempat (Tunai / COD)</div>
                                <div style="font-size: 0.78em; color: var(--text-muted);">Pembayaran kasir saat pesanan sampai</div>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Aturan Logistik & Pengiriman -->
                <div class="setting-card">
                    <div class="setting-header">
                        <div class="setting-header-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                        </div>
                        <div>
                            <h2 class="setting-title">Aturan Tarif &amp; Jangkauan Pengiriman</h2>
                            <p class="setting-desc">Atur biaya pengantaran kurir toko serta syarat pemotongan gratis ongkir.</p>
                        </div>
                    </div>

                    <div class="form-grid-4">
                        <div class="form-group">
                            <label class="form-label">Tarif Ongkir Standar (Rp)</label>
                            <input type="number" name="shipping_flat_rate" value="<?php echo htmlspecialchars($cfg['shipping_flat_rate']); ?>" class="form-input" min="0" step="1000">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Minimal Belanja Gratis Ongkir (Rp)</label>
                            <input type="number" name="shipping_free_threshold" value="<?php echo htmlspecialchars($cfg['shipping_free_threshold']); ?>" class="form-input" min="0" step="5000">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Radius Maksimal (Km)</label>
                            <input type="number" name="shipping_max_radius" value="<?php echo htmlspecialchars($cfg['shipping_max_radius']); ?>" class="form-input" min="1" max="100">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Opsi Ambil Sendiri (Pickup)</label>
                            <label class="checkbox-pill-item" style="padding: 9px 14px;">
                                <input type="checkbox" name="pickup_option_active" value="1" <?php echo $cfg['pickup_option_active'] === '1' ? 'checked' : ''; ?>>
                                <span style="font-size: 0.85em; font-weight: 700;">Aktifkan Pickup</span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Notifikasi WhatsApp -->
                <div class="setting-card">
                    <div class="setting-header">
                        <div class="setting-header-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                        </div>
                        <div>
                            <h2 class="setting-title">Notifikasi Otomatis WhatsApp</h2>
                            <p class="setting-desc">Kirim template konfirmasi otomatis kepada pembeli ketika pesanan berhasil dibayar.</p>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">Status Notifikasi WhatsApp</label>
                            <label class="checkbox-pill-item">
                                <input type="checkbox" name="wa_notification_active" value="1" <?php echo $cfg['wa_notification_active'] === '1' ? 'checked' : ''; ?>>
                                <div>
                                    <div style="font-weight: 700; color: #1A202C;">Kirim Notifikasi Pesanan Otomatis</div>
                                    <div style="font-size: 0.78em; color: var(--text-muted);">Kirim pesan WhatsApp otomatis kepada pelanggan</div>
                                </div>
                            </label>
                        </div>
                        <div class="form-group">
                            <label class="form-label">No. WhatsApp Admin Penerima Notifikasi</label>
                            <input type="text" name="wa_admin_number" value="<?php echo htmlspecialchars($cfg['wa_admin_number']); ?>" class="form-input">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Template Pesan Konfirmasi Pesanan</label>
                        <textarea name="wa_template_order" rows="3" class="form-input" style="resize: vertical;"><?php echo htmlspecialchars($cfg['wa_template_order']); ?></textarea>
                        <span style="font-size: 0.75em; color: var(--text-muted); margin-top: 4px;">Gunakan variabel dinamis <code>{nama}</code>, <code>{order_id}</code>, dan <code>{total}</code>.</span>
                    </div>
                </div>

                <div style="text-align: right; margin-bottom: 30px;">
                    <button type="submit" class="btn-submit-pill">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                        <span>Simpan Pengaturan Pembayaran &amp; Pengiriman</span>
                    </button>
                </div>

            </div>

            <!-- ================================================================= -->
            <!-- TAB PANE 3: AKUN ADMINISTRATOR                                    -->
            <!-- ================================================================= -->
            <div class="tab-content-pane <?php echo $activeTab === 'admin' ? 'active' : ''; ?>" id="pane-admin">
                <input type="hidden" name="submitted_admin" value="1">

                <div class="setting-card">
                    <div class="setting-header">
                        <div class="setting-header-icon">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                        </div>
                        <div>
                            <h2 class="setting-title">Profil &amp; Keamanan Akun Administrator</h2>
                            <p class="setting-desc">Kelola nama administrator, email login utama, serta pembaruan kata sandi akun sistem.</p>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">Nama Lengkap Administrator</label>
                            <input type="text" name="admin_name" value="<?php echo htmlspecialchars($adminUser['full_name'] ?? ''); ?>" required class="form-input">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Alamat Email Login</label>
                            <input type="email" name="admin_email" value="<?php echo htmlspecialchars($adminUser['email'] ?? ''); ?>" required class="form-input">
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">Kata Sandi Baru</label>
                            <input type="password" name="new_password" placeholder="Biarkan kosong jika tidak ingin mengubah kata sandi" class="form-input">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Konfirmasi Kata Sandi Baru</label>
                            <input type="password" name="confirm_password" placeholder="Ulangi kata sandi baru" class="form-input">
                        </div>
                    </div>
                </div>

                <div style="text-align: right; margin-bottom: 30px;">
                    <button type="submit" class="btn-submit-pill">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                        <span>Simpan Akun Administrator</span>
                    </button>
                </div>

            </div>

        </form>

    </main>

    <script>
        function switchSettingsTab(paneId, tabKey) {
            // Update tab button classes
            const buttons = document.querySelectorAll('.tab-btn');
            buttons.forEach(btn => {
                if (btn.getAttribute('data-target') === paneId) {
                    btn.classList.add('active');
                } else {
                    btn.classList.remove('active');
                }
            });

            // Update tab panes
            const panes = document.querySelectorAll('.tab-content-pane');
            panes.forEach(pane => {
                if (pane.id === paneId) {
                    pane.classList.add('active');
                } else {
                    pane.classList.remove('active');
                }
            });

            // Update hidden active_tab field
            const activeField = document.getElementById('active_tab_field');
            if (activeField) {
                activeField.value = tabKey;
            }

            // Update URL without page reload
            const url = new URL(window.location);
            url.searchParams.set('tab', tabKey);
            window.history.replaceState({}, '', url);
        }

        function selectStatus(cardElem, statusVal) {
            document.querySelectorAll('.status-choice-card').forEach(c => c.classList.remove('selected'));
            cardElem.classList.add('selected');
            const radio = cardElem.querySelector('input[type="radio"]');
            if (radio) radio.checked = true;
        }
    </script>
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>
</body>
</html>
