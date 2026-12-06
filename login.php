<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config/db.php';
require_once 'includes/logger.php';

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        header("Location: admin/index.php");
    } else {
        header("Location: index.php");
    }
    exit;
}

$error = '';
$success = '';
$current_mode = $_GET['mode'] ?? ($_GET['role'] ?? 'customer');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $current_mode = $_POST['login_mode'] ?? 'customer';
    
    if ($action == 'login') {
        $email = trim($_POST['email'] ?? '');
        $password = trim($_POST['password'] ?? '');
        
        $stmt = $pdo->prepare("SELECT id, password, full_name, role FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            if ($current_mode === 'admin') {
                // Strictly enforce admin role
                if ($user['role'] !== 'admin') {
                    $error = 'Akses ditolak! Akun ini terdaftar sebagai Customer, bukan Administrator.';
                    logActivity('unauthorized_admin_access', 'auth', "Percobaan login admin ditolak untuk akun non-admin '{$user['full_name']}' ({$email}).", 'danger', $user['id'], $user['full_name'], $user['role']);
                } else {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['full_name'];
                    $_SESSION['role'] = 'admin';
                    logActivity('login_admin_success', 'auth', "Super Admin '{$user['full_name']}' berhasil login ke portal admin.", 'info', $user['id'], $user['full_name'], 'admin');
                    header("Location: admin/index.php");
                    exit;
                }
            } else {
                // Customer Login
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                logActivity('login_customer_success', 'auth', "Pelanggan '{$user['full_name']}' ({$email}) berhasil login.", 'info', $user['id'], $user['full_name'], $user['role']);
                if ($user['role'] === 'admin') {
                    header("Location: admin/index.php");
                } else {
                    $redirect = $_POST['redirect'] ?? ($_GET['redirect'] ?? 'index.php');
                    if (!empty($redirect) && !preg_match('#^(https?:)?//#i', $redirect)) {
                        header("Location: " . $redirect);
                    } else {
                        header("Location: index.php");
                    }
                }
                exit;
            }
        } else {
            $error = 'Email atau password salah!';
            logActivity('login_failed', 'auth', "Percobaan login gagal dengan email '{$email}' (mode: {$current_mode}).", 'warning');
        }
    } 
    elseif ($action == 'register') {
        $fullname = trim($_POST['fullname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = trim($_POST['password'] ?? '');
        
        if (!empty($fullname) && !empty($email) && !empty($password)) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            try {
                $stmt = $pdo->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'customer')");
                $stmt->execute([$fullname, $email, $hashed_password]);
                $newUserId = (int)$pdo->lastInsertId();
                $success = 'Pendaftaran berhasil! Silakan masuk menggunakan akun Anda.';
                logActivity('register_customer', 'auth', "Pelanggan baru terdaftar: '{$fullname}' ({$email}).", 'info', $newUserId, $fullname, 'customer');
            } catch(PDOException $e) {
                $error = 'Email sudah terdaftar di sistem!';
                logActivity('register_failed', 'auth', "Pendaftaran gagal, email '{$email}' sudah terdaftar.", 'warning');
            }
        } else {
            $error = 'Mohon isi semua data pendaftaran.';
        }
    }
}

$isAdminDefault = ($current_mode === 'admin');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Donat Oyan</title>
    <!-- Google Fonts: Poppins -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <!-- Inline styles to eliminate any browser caching issues -->
    <style>
        :root {
            --bg-cream: #FDF9F1;
            --login-bg-maroon: #6D214F;
            --login-shape-pink: #D189A3;
            --hero-text-pink: #FF69B4;
            --text-dark: #333;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Poppins', 'Segoe UI', sans-serif;
        }

        body.login-page {
            background: linear-gradient(135deg, #F3E8DE 0%, #E9DACD 50%, #DFC9BC 100%);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
            padding: 20px;
        }

        /* Ambient decorative background glows for eye comfort and visual depth */
        body.login-page::before {
            content: '';
            position: fixed;
            top: -120px;
            left: -120px;
            width: 480px;
            height: 480px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(209, 137, 163, 0.4) 0%, rgba(209, 137, 163, 0) 70%);
            filter: blur(60px);
            z-index: 0;
            pointer-events: none;
        }

        body.login-page::after {
            content: '';
            position: fixed;
            bottom: -120px;
            right: -100px;
            width: 520px;
            height: 520px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(242, 92, 34, 0.2) 0%, rgba(242, 92, 34, 0) 70%);
            filter: blur(70px);
            z-index: 0;
            pointer-events: none;
        }

        /* Top Left: Back to Home */
        .back-btn {
            position: fixed;
            top: 35px;
            left: 45px;
            text-decoration: none;
            color: var(--login-bg-maroon);
            font-weight: 700;
            font-size: 0.95em;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 22px;
            border-radius: 50px;
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(10px);
            border: 1.5px solid rgba(109, 33, 79, 0.12);
            box-shadow: 0 4px 15px rgba(109, 33, 79, 0.08);
            transition: all 0.3s ease;
            z-index: 50;
        }
        .back-btn:hover {
            background: #ffffff;
            transform: translateX(-4px);
            box-shadow: 0 6px 20px rgba(109, 33, 79, 0.16);
        }

        /* Top Right: Dual-State Toggle Button */
        .dual-toggle-btn {
            position: fixed;
            top: 35px;
            right: 45px;
            text-decoration: none;
            font-weight: 700;
            font-size: 0.95em;
            padding: 11px 26px;
            border-radius: 50px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            z-index: 50;
            border: 2px solid var(--login-bg-maroon);
            backdrop-filter: blur(10px);
        }

        .dual-toggle-btn.customer-state {
            background: rgba(255, 255, 255, 0.9);
            color: var(--login-bg-maroon);
            box-shadow: 0 4px 15px rgba(109, 33, 79, 0.15);
        }
        .dual-toggle-btn.customer-state:hover {
            background: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(109, 33, 79, 0.25);
        }

        .dual-toggle-btn.admin-state {
            background: var(--login-bg-maroon);
            color: #ffffff;
            border-color: var(--login-bg-maroon);
            box-shadow: 0 6px 20px rgba(109, 33, 79, 0.35);
        }
        .dual-toggle-btn.admin-state:hover {
            background: #56193E;
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(109, 33, 79, 0.45);
        }

        /* Central Login Card Container */
        .login-container {
            display: flex;
            width: 920px;
            height: 560px;
            background: #ffffff;
            border-radius: 26px;
            overflow: hidden;
            box-shadow: 0 30px 70px -10px rgba(85, 25, 60, 0.24), 0 12px 28px -5px rgba(0, 0, 0, 0.08), 0 0 0 1px rgba(109, 33, 79, 0.06);
            position: relative;
            z-index: 10;
        }

        /* Panel 1: Left Decorative Panel */
        .login-left {
            width: 50% !important;
            flex: 0 0 50% !important;
            background-color: var(--login-shape-pink);
            background-image: linear-gradient(135deg, var(--login-shape-pink) 0%, #E8B9CE 100%);
            position: relative;
            border-top-right-radius: 50px;
            border-bottom-right-radius: 50px;
            border-top-left-radius: 0;
            border-bottom-left-radius: 0;
            display: flex;
            align-items: center;
            transform: translateX(0);
            transition: transform 0.65s cubic-bezier(0.65, 0, 0.35, 1), 
                        background 0.5s ease, 
                        border-radius 0.5s ease;
            z-index: 2;
        }

        /* Panel 2: Right White Form Panel */
        .login-right {
            width: 50% !important;
            flex: 0 0 50% !important;
            padding: 45px 55px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #ffffff;
            transform: translateX(0);
            transition: transform 0.65s cubic-bezier(0.65, 0, 0.35, 1);
            z-index: 1;
        }

        /* Tabs on the Decorative Panel */
        .login-tabs {
            position: absolute;
            right: -25px; /* Protrudes into right-side form */
            left: auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
            transition: all 0.5s ease;
        }

        .login-tabs button {
            padding: 16px 36px;
            border: none;
            background: transparent;
            font-weight: 700;
            cursor: pointer;
            border-radius: 30px 0 0 30px;
            font-size: 1.05em;
            color: white;
            font-family: inherit;
            transition: all 0.3s ease;
        }

        .login-tabs button.active {
            background: #ffffff;
            color: var(--login-bg-maroon);
            box-shadow: -5px 0 15px rgba(0, 0, 0, 0.08);
        }

        /* === DUAL-STATE SLIDING TRANSITION (ADMIN MODE TOGGLED) === */
        .login-container.admin-mode .login-left {
            transform: translateX(100%) !important; /* Panel slides from Left to Right */
            background: var(--login-bg-maroon) !important;
            background-image: linear-gradient(135deg, #6D214F 0%, #4A1535 100%) !important;
            border-top-right-radius: 0 !important;
            border-bottom-right-radius: 0 !important;
            border-top-left-radius: 50px !important;
            border-bottom-left-radius: 50px !important;
        }

        .login-container.admin-mode .login-tabs {
            right: auto !important;
            left: -25px !important; /* Protrudes into left-side form */
        }

        .login-container.admin-mode .login-tabs button {
            border-radius: 0 30px 30px 0 !important;
        }

        .login-container.admin-mode .login-tabs button.active {
            box-shadow: 5px 0 15px rgba(0, 0, 0, 0.08) !important;
        }

        .login-container.admin-mode .login-right {
            transform: translateX(-100%) !important; /* Form slides from Right to Left */
        }

        /* Form Header & Fields */
        .form-header {
            text-align: center;
            margin-bottom: 35px;
        }

        .input-group {
            margin-bottom: 25px;
            position: relative;
        }

        .input-group input {
            width: 100%;
            border: none;
            border-bottom: 2px solid #ddd;
            padding: 12px 0;
            outline: none;
            font-size: 15px;
            background: transparent;
            font-family: inherit;
            color: #333;
            transition: border-color 0.3s;
        }

        .input-group input:focus {
            border-bottom-color: var(--login-bg-maroon);
        }

        .input-group input:-webkit-autofill,
        .input-group input:-webkit-autofill:hover, 
        .input-group input:-webkit-autofill:focus {
            -webkit-box-shadow: 0 0 0 30px white inset !important;
        }

        .form-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 30px;
        }

        .form-actions a {
            color: var(--hero-text-pink);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }

        .btn-capsule {
            border-radius: 50px;
            border: none;
            outline: none;
            font-family: inherit;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-capsule:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(109, 33, 79, 0.3);
        }

        .social-login {
            margin-top: 40px;
            text-align: center;
            border-top: 1px solid #eee;
            padding-top: 22px;
        }

        .social-login span {
            font-size: 13px;
            color: #777;
            margin-right: 15px;
        }

        .alert {
            padding: 12px 18px;
            margin-bottom: 20px;
            border-radius: 10px;
            text-align: center;
            font-weight: 600;
            font-size: 0.88em;
        }
        .alert-error {
            background: #ffebee;
            color: #c62828;
            border: 1px solid #ef9a9a;
        }
        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #a5d6a7;
        }
    </style>
</head>
<body class="login-page">

    <!-- Top Left: Back to Home -->
    <a href="index.php" class="back-btn">&larr; Kembali ke Beranda</a>

    <!-- Top Right: Dual-State Toggle Button -->
    <button type="button" id="role-toggle-btn" class="dual-toggle-btn <?php echo $isAdminDefault ? 'admin-state' : 'customer-state'; ?>">
        <span id="toggle-icon"><?php echo $isAdminDefault ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>' : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>'; ?></span>
        <span id="toggle-text"><?php echo $isAdminDefault ? 'MASUK PELANGGAN' : 'MASUK ADMIN'; ?></span>
    </button>

    <!-- Central Login Card with Smooth Sliding Transition -->
    <div class="login-container <?php echo $isAdminDefault ? 'admin-mode' : ''; ?>" id="login-container">
        
        <!-- Decorative Panel (Slides Left <-> Right, Swaps Pink <-> Maroon) -->
        <div class="login-left" id="decorative-panel">
            <div class="login-tabs" id="panel-tabs">
                <button type="button" id="btn-tab-primary" class="active">
                    <?php echo $isAdminDefault ? 'AKSES ADMIN' : 'MASUK'; ?>
                </button>
                <button type="button" id="btn-tab-secondary">
                    <?php echo $isAdminDefault ? 'MASUK ADMIN' : 'DAFTAR'; ?>
                </button>
            </div>
        </div>

        <!-- Form Panel (Slides Right <-> Left) -->
        <div class="login-right" id="form-panel">
            
            <?php if($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>
            
            <!-- FORM 1: LOGIN (CUSTOMER / ADMIN) -->
            <div id="form-login" class="form-section">
                
                <div class="form-header">
                    <!-- Customer Avatar -->
                    <div id="avatar-customer" style="<?php echo $isAdminDefault ? 'display: none;' : 'display: flex;'; ?> width: 72px; height: 72px; border-radius: 50%; background: var(--login-bg-maroon); margin: 0 auto 14px; justify-content:center; align-items:center; color:white; box-shadow: 0 8px 20px rgba(109, 33, 79, 0.25);">
                        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </div>

                    <!-- Admin Avatar: Crown with Gear Icon -->
                    <div id="avatar-admin" style="<?php echo $isAdminDefault ? 'display: flex;' : 'display: none;'; ?> width: 72px; height: 72px; border-radius: 50%; background: var(--login-bg-maroon); margin: 0 auto 14px; justify-content:center; align-items:center; color:white; box-shadow: 0 8px 20px rgba(109, 33, 79, 0.35);">
                        <svg width="36" height="36" viewBox="0 0 24 24" fill="white">
                            <!-- Crown Shape -->
                            <path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/>
                        </svg>
                    </div>

                    <h2 id="login-title" style="color: var(--login-bg-maroon); letter-spacing: 1.5px; font-weight: 800; font-size: 1.7em;">
                        <?php echo $isAdminDefault ? 'MASUK ADMIN' : 'MASUK KE AKUN'; ?>
                    </h2>
                </div>
                
                <form action="login.php" method="POST" id="main-login-form">
                    <input type="hidden" name="action" value="login">
                    <input type="hidden" name="login_mode" id="login-mode-input" value="<?php echo $isAdminDefault ? 'admin' : 'customer'; ?>">
                    <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($_GET['redirect'] ?? ($_POST['redirect'] ?? '')); ?>">
                    
                    <div class="input-group">
                        <input type="email" id="login-email" name="email" placeholder="Alamat Email" required autocomplete="off" value="<?php echo $isAdminDefault ? 'admin@donutoyan.com' : ''; ?>">
                    </div>
                    <div class="input-group">
                        <input type="password" id="login-password" name="password" placeholder="Kata Sandi" required autocomplete="off">
                    </div>
                    
                    <div class="form-actions">
                        <a href="#">Lupa Kata Sandi?</a>
                        <button type="submit" class="btn btn-capsule" style="background-color: var(--login-bg-maroon); color: white; padding: 12px 42px; cursor: pointer; font-weight: 700;">MASUK</button>
                    </div>
                </form>
                
                <div class="social-login" id="social-login-block">
                    <span>Atau masuk dengan</span>
                    <span style="font-weight: 700; color: #4285F4; cursor: pointer;">G Google</span>
                    <span style="font-weight: 700; color: #3b5998; cursor: pointer; margin-left: 15px;">f Facebook</span>
                </div>
            </div>

            <!-- FORM 2: SIGN UP (CUSTOMER REGISTRATION) -->
            <div id="form-signin" class="form-section" style="display: none;">
                <div class="form-header">
                    <div style="width: 72px; height: 72px; border-radius: 50%; background: var(--login-bg-maroon); margin: 0 auto 14px; display:flex; justify-content:center; align-items:center; color:white; box-shadow: 0 8px 20px rgba(109, 33, 79, 0.25);">
                        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <line x1="19" y1="8" x2="19" y2="14"></line>
                            <line x1="22" y1="11" x2="16" y2="11"></line>
                        </svg>
                    </div>
                    <h2 style="color: var(--login-bg-maroon); letter-spacing: 1.5px; font-weight: 800; font-size: 1.7em;">DAFTAR AKUN BARU</h2>
                </div>
                
                <form action="login.php" method="POST">
                    <input type="hidden" name="action" value="register">
                    <input type="hidden" name="login_mode" value="customer">
                    <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($_GET['redirect'] ?? ($_POST['redirect'] ?? '')); ?>">
                    
                    <div class="input-group">
                        <input type="text" id="reg-name" name="fullname" placeholder="Nama Lengkap" required autocomplete="off">
                    </div>
                    <div class="input-group">
                        <input type="email" id="reg-email" name="email" placeholder="Alamat Email" required autocomplete="off">
                    </div>
                    <div class="input-group">
                        <input type="password" id="reg-password" name="password" placeholder="Buat Kata Sandi" required autocomplete="off">
                    </div>
                    
                    <div class="form-actions" style="justify-content: center; margin-top: 25px;">
                        <button type="submit" class="btn btn-capsule" style="background-color: var(--login-bg-maroon); color: white; padding: 12px 50px; cursor: pointer; font-weight: 700;">DAFTAR SEKARANG</button>
                    </div>
                </form>

                <div class="social-login">
                    <span>Atau daftar dengan</span>
                    <span style="font-weight: 700; color: #4285F4; cursor: pointer;">G Google</span>
                    <span style="font-weight: 700; color: #3b5998; cursor: pointer; margin-left: 15px;">f Facebook</span>
                </div>
            </div>

        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const container = document.getElementById('login-container');
            const roleToggleBtn = document.getElementById('role-toggle-btn');
            const toggleText = document.getElementById('toggle-text');
            const toggleIcon = document.getElementById('toggle-icon');
            
            const avatarCustomer = document.getElementById('avatar-customer');
            const avatarAdmin = document.getElementById('avatar-admin');
            const loginTitle = document.getElementById('login-title');
            const loginModeInput = document.getElementById('login-mode-input');
            const loginEmail = document.getElementById('login-email');
            
            const btnTabPrimary = document.getElementById('btn-tab-primary');
            const btnTabSecondary = document.getElementById('btn-tab-secondary');
            
            const formLogin = document.getElementById('form-login');
            const formSignin = document.getElementById('form-signin');

            let isAdmin = <?php echo $isAdminDefault ? 'true' : 'false'; ?>;

            function applyState(adminState) {
                isAdmin = adminState;
                if (isAdmin) {
                    // Turn on Admin Mode (Sliding Swap)
                    container.classList.add('admin-mode');
                    roleToggleBtn.classList.remove('customer-state');
                    roleToggleBtn.classList.add('admin-state');
                    toggleIcon.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>';
                    toggleText.textContent = 'MASUK PELANGGAN';
                    
                    avatarCustomer.style.display = 'none';
                    avatarAdmin.style.display = 'flex';
                    loginTitle.textContent = 'MASUK ADMIN';
                    loginModeInput.value = 'admin';
                    
                    btnTabPrimary.textContent = 'AKSES ADMIN';
                    btnTabSecondary.textContent = 'MASUK ADMIN';
                    btnTabPrimary.classList.add('active');
                    btnTabSecondary.classList.remove('active');
                    
                    formLogin.style.display = 'block';
                    formSignin.style.display = 'none';

                    if (!loginEmail.value) {
                        loginEmail.value = 'admin@donutoyan.com';
                    }
                } else {
                    // Turn on Customer Mode (Sliding Swap)
                    container.classList.remove('admin-mode');
                    roleToggleBtn.classList.remove('admin-state');
                    roleToggleBtn.classList.add('customer-state');
                    toggleIcon.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>';
                    toggleText.textContent = 'MASUK ADMIN';
                    
                    avatarCustomer.style.display = 'flex';
                    avatarAdmin.style.display = 'none';
                    loginTitle.textContent = 'MASUK KE AKUN';
                    loginModeInput.value = 'customer';
                    
                    btnTabPrimary.textContent = 'MASUK';
                    btnTabSecondary.textContent = 'DAFTAR';
                    btnTabPrimary.classList.add('active');
                    btnTabSecondary.classList.remove('active');

                    if (loginEmail.value === 'admin@donutoyan.com') {
                        loginEmail.value = '';
                    }
                }
            }

            // Click Top-Right Button to Trigger Sliding Swap
            roleToggleBtn.addEventListener('click', () => {
                applyState(!isAdmin);
            });

            // Tab switching for Customer Mode (Login vs Sign In)
            btnTabPrimary.addEventListener('click', () => {
                btnTabPrimary.classList.add('active');
                btnTabSecondary.classList.remove('active');
                formLogin.style.display = 'block';
                formSignin.style.display = 'none';
            });

            btnTabSecondary.addEventListener('click', () => {
                if (!isAdmin) {
                    // In Customer mode, secondary tab is SIGN IN (Register)
                    btnTabSecondary.classList.add('active');
                    btnTabPrimary.classList.remove('active');
                    formLogin.style.display = 'none';
                    formSignin.style.display = 'block';
                } else {
                    // In Admin mode, keep active on admin login
                    btnTabPrimary.classList.remove('active');
                    btnTabSecondary.classList.add('active');
                    formLogin.style.display = 'block';
                    formSignin.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>
