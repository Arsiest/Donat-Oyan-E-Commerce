<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Restrict to admin only
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login-admin.php");
    exit;
}
require_once __DIR__ . '/../config/db.php';

// Ensure promo table or settings storage
$pdo->exec("
    CREATE TABLE IF NOT EXISTS coupons (
        id INT AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(50) UNIQUE NOT NULL,
        discount_type ENUM('percentage', 'fixed') NOT NULL DEFAULT 'percentage',
        discount_value DECIMAL(10,2) NOT NULL,
        min_spend DECIMAL(10,2) DEFAULT 0,
        quota INT DEFAULT 100,
        used_count INT DEFAULT 0,
        valid_until DATE NULL,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

// Seed default sample promos if empty
$couponCount = (int)$pdo->query("SELECT COUNT(*) FROM coupons")->fetchColumn();
if ($couponCount === 0) {
    $pdo->exec("
        INSERT INTO coupons (code, discount_type, discount_value, min_spend, quota, used_count, valid_until, is_active) VALUES
        ('OYANHEMAT10', 'percentage', 10, 30000, 100, 14, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 1),
        ('GRATISONGKIR50', 'fixed', 10000, 50000, 50, 22, DATE_ADD(CURDATE(), INTERVAL 14 DAY), 1),
        ('WEEKENDMANIS', 'percentage', 15, 45000, 80, 5, DATE_ADD(CURDATE(), INTERVAL 7 DAY), 1);
    ");
}

$success_msg = '';
$error_msg = '';

// Handle Add / Delete Coupon
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_coupon') {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $type = $_POST['discount_type'] ?? 'percentage';
        $val = (float)($_POST['discount_value'] ?? 0);
        $min = (float)($_POST['min_spend'] ?? 0);
        $quota = (int)($_POST['quota'] ?? 100);
        $valid = !empty($_POST['valid_until']) ? $_POST['valid_until'] : null;
        
        if (empty($code)) {
            $error_msg = "Kode kupon promo tidak boleh kosong!";
        } elseif ($val <= 0) {
            $error_msg = "Nilai diskon harus lebih besar dari 0!";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO coupons (code, discount_type, discount_value, min_spend, quota, valid_until, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
                $stmt->execute([$code, $type, $val, $min, $quota, $valid]);
                $success_msg = "Kupon promo \"$code\" berhasil diterbitkan!";
            } catch (PDOException $e) {
                $error_msg = "Gagal membuat kupon (mungkin kode sudah digunakan): " . $e->getMessage();
            }
        }
    } elseif ($action === 'delete_coupon') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM coupons WHERE id = ?");
            $stmt->execute([$id]);
            $success_msg = "Kupon promo berhasil dihapus!";
        }
    } elseif ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        $current = (int)($_POST['current_status'] ?? 0);
        $new = $current === 1 ? 0 : 1;
        $stmt = $pdo->prepare("UPDATE coupons SET is_active = ? WHERE id = ?");
        $stmt->execute([$new, $id]);
        $success_msg = "Status kupon berhasil diperbarui!";
    }
}

// Fetch coupons
$coupons = $pdo->query("SELECT * FROM coupons ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$activeCouponsCount = (int)$pdo->query("SELECT COUNT(*) FROM coupons WHERE is_active = 1")->fetchColumn();
$totalUsedCount = (int)$pdo->query("SELECT COALESCE(SUM(used_count), 0) FROM coupons")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Promosi - Donat Oyan</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-bg: #3B1E16;
            --sidebar-active: #542F24;
            --sidebar-hover: rgba(255, 255, 255, 0.08);
            --sidebar-text: #D7C4BA;
            --sidebar-text-active: #FFFFFF;
            --bg-canvas: #FAF7F2;
            --card-bg: #FFFFFF;
            --card-border: #F0EAE1;
            --text-heading: #231815;
            --text-body: #4A3E3B;
            --text-muted: #8E7C77;
            --accent-terracotta: #D95328;
            --accent-green: #10B981;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', sans-serif; }
        body { background: var(--bg-canvas); color: var(--text-body); min-height: 100vh; display: flex; }

        /* SIDEBAR (CHOCOLATE BROWN, 8 ITEMS, ZERO EMOTES) */
        .sidebar {
            width: 260px;
            min-width: 260px;
            background: var(--sidebar-bg);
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
        }
        .brand-name { font-family: 'Poppins', sans-serif; font-size: 1.18em; font-weight: 800; color: #FFFFFF; }
        .brand-tagline { font-size: 0.65em; font-weight: 700; color: #BFA598; letter-spacing: 1.5px; text-transform: uppercase; }

        .sidebar-nav { display: flex; flex-direction: column; gap: 6px; flex: 1; }
        .sidebar-link {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 16px;
            color: var(--sidebar-text);
            text-decoration: none;
            font-size: 0.9em;
            font-weight: 600;
            border-radius: 12px;
            transition: all 0.2s;
        }
        .sidebar-link:hover { background: var(--sidebar-hover); color: #FFFFFF; }
        .sidebar-link.active { background: var(--sidebar-active); color: #FFFFFF; font-weight: 700; }

        .sidebar-footer { margin-top: 24px; display: flex; flex-direction: column; gap: 14px; }
                .profile-avatar-circle { width: 34px; height: 34px; border-radius: 50%; background: #734232; color: #FFF; display: flex; align-items: center; justify-content: center; font-size: 0.8em; font-weight: 800; }
        .profile-user-name { font-size: 0.82em; font-weight: 700; color: #FFF; }
        .profile-user-role { font-size: 0.7em; color: #BFA598; }

        /* MAIN CONTENT */
        .main-wrapper { flex: 1; padding: 32px 42px; max-width: 1400px; }
        .page-header-row { margin-bottom: 26px; }
        .page-title { font-family: 'Poppins', sans-serif; font-size: 1.6em; font-weight: 800; color: var(--text-heading); }
        .page-subtitle { font-size: 0.9em; color: var(--text-muted); margin-top: 4px; }

        .alert-banner { padding: 12px 18px; border-radius: 12px; font-size: 0.88em; font-weight: 600; margin-bottom: 22px; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #DCFCE7; color: #166534; border: 1px solid #BBF7D0; }
        .alert-error { background: #FEE2E2; color: #991B1B; border: 1px solid #FECACA; }

        .promo-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 24px; }
        .form-card, .table-card { background: var(--card-bg); border: 1px solid var(--card-border); border-radius: 18px; padding: 26px; box-shadow: 0 4px 20px rgba(59,30,22,0.03); }
        .card-header-title { font-family: 'Poppins', sans-serif; font-size: 1.1em; font-weight: 800; color: var(--text-heading); margin-bottom: 18px; }

        .form-group { display: flex; flex-direction: column; gap: 6px; margin-bottom: 16px; }
        .form-label { font-size: 0.8em; font-weight: 700; color: #554540; text-transform: uppercase; letter-spacing: 0.5px; }
        .form-input, .form-select {
            padding: 10px 14px;
            border: 1.5px solid #E5DCD2;
            border-radius: 10px;
            font-size: 0.88em;
            outline: none;
            background: #FAFAF8;
            color: var(--text-heading);
            font-family: inherit;
        }
        .form-input:focus, .form-select:focus { border-color: var(--accent-terracotta); background: #FFF; }

        .btn-submit {
            width: 100%;
            background: #3B1E16;
            color: #FFF;
            border: none;
            padding: 12px;
            border-radius: 50px;
            font-size: 0.9em;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-submit:hover { background: #522D22; transform: translateY(-1px); }

        .promo-table { width: 100%; border-collapse: collapse; font-size: 0.88em; }
        .promo-table th { text-align: left; padding: 12px 14px; font-size: 0.76em; color: var(--text-muted); font-weight: 700; text-transform: uppercase; border-bottom: 1px solid var(--card-border); background: #FAF7F2; }
        .promo-table td { padding: 14px; border-bottom: 1px solid #F5EFE8; vertical-align: middle; }

        .coupon-badge {
            background: #FEF3C7;
            color: #92400E;
            font-weight: 800;
            font-family: monospace;
            padding: 5px 10px;
            border-radius: 6px;
            border: 1px dashed #F59E0B;
            display: inline-block;
        }

        .status-pill-active { background: #DCFCE7; color: #166534; padding: 4px 10px; border-radius: 50px; font-size: 0.76em; font-weight: 700; }
        .status-pill-inactive { background: #F1F5F9; color: #64748B; padding: 4px 10px; border-radius: 50px; font-size: 0.76em; font-weight: 700; }

        .btn-action-icon { background: transparent; border: none; cursor: pointer; color: #94A3B8; padding: 6px; border-radius: 6px; transition: color 0.2s; }
        .btn-action-icon:hover { color: #DC2626; }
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

    <!-- SIDEBAR (CHOCOLATE BROWN, 8 ITEMS, ZERO EMOTES) -->
        <!-- ========================================================================= -->
    <!-- 1. LEFT SIDEBAR: DARK CHOCOLATE BROWN (GEMINI AI COLLAPSIBLE)             -->
    <!-- ========================================================================= -->
        <?php require_once __DIR__ . '/sidebar-nav.php'; ?>

    <!-- MAIN CONTENT -->
    <main class="main-wrapper">
        <div class="page-header-row" style="margin-bottom: 24px;">
            <div>
                <h1 class="page-title">Manajemen Promosi &amp; Kupon Diskon</h1>
                <p class="page-subtitle">Kelola kode kupon, voucher potongan belanja, dan diskon gratis ongkir untuk pelanggan toko.</p>
            </div>
        </div>

        <?php if($success_msg): ?>
            <div class="alert-banner alert-success"><?php echo htmlspecialchars($success_msg); ?></div>
        <?php endif; ?>
        <?php if($error_msg): ?>
            <div class="alert-banner alert-error"><?php echo htmlspecialchars($error_msg); ?></div>
        <?php endif; ?>

        <div class="promo-grid">
            <!-- Left: Add Promo Form -->
            <div class="form-card">
                <h2 class="card-header-title">Terbitkan Kupon Baru</h2>
                <form method="POST" action="promosi.php">
                    <input type="hidden" name="action" value="create_coupon">

                    <div class="form-group">
                        <label class="form-label">Kode Kupon Diskon</label>
                        <input type="text" name="code" class="form-input" placeholder="Contoh: HEMAT10, JUMATBERKAH" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Tipe Diskon</label>
                        <select name="discount_type" class="form-select">
                            <option value="percentage">Persentase (%)</option>
                            <option value="fixed">Nominal Tetap (Rp)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Besar Diskon</label>
                        <input type="number" step="any" name="discount_value" class="form-input" placeholder="Contoh: 10 untuk 10% atau 10000" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Minimal Belanja (Rp)</label>
                        <input type="number" name="min_spend" class="form-input" placeholder="0 jika tanpa batas belanja" value="0">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Kuota Penggunaan</label>
                        <input type="number" name="quota" class="form-input" value="100">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Berlaku Sampai</label>
                        <input type="date" name="valid_until" class="form-input">
                    </div>

                    <button type="submit" class="btn-submit">+ Terbitkan Kupon</button>
                </form>
            </div>

            <!-- Right: Coupons Table -->
            <div class="table-card">
                <h2 class="card-header-title">Daftar Kupon &amp; Voucher Aktif</h2>
                <div style="overflow-x: auto;">
                    <table class="promo-table">
                        <thead>
                            <tr>
                                <th>Kode Kupon</th>
                                <th>Diskon</th>
                                <th>Min. Belanja</th>
                                <th>Terpakai / Kuota</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($coupons)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #8E7C77; padding: 25px;">Belum ada kupon promo yang aktif.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($coupons as $c): ?>
                                    <tr>
                                        <td>
                                            <span class="coupon-badge"><?php echo htmlspecialchars($c['code']); ?></span>
                                        </td>
                                        <td style="font-weight: 700;">
                                            <?php echo $c['discount_type'] === 'percentage' ? (int)$c['discount_value'] . '%' : 'Rp ' . number_format($c['discount_value'], 0, ',', '.'); ?>
                                        </td>
                                        <td>Rp <?php echo number_format($c['min_spend'], 0, ',', '.'); ?></td>
                                        <td><?php echo $c['used_count']; ?> / <?php echo $c['quota']; ?></td>
                                        <td>
                                            <form method="POST" action="promosi.php" style="display:inline;">
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                                <input type="hidden" name="current_status" value="<?php echo $c['is_active']; ?>">
                                                <button type="submit" style="background:none; border:none; cursor:pointer;">
                                                    <span class="<?php echo $c['is_active'] ? 'status-pill-active' : 'status-pill-inactive'; ?>">
                                                        <?php echo $c['is_active'] ? 'Aktif' : 'Non-aktif'; ?>
                                                    </span>
                                                </button>
                                            </form>
                                        </td>
                                        <td>
                                            <form method="POST" action="promosi.php" style="display:inline;" onsubmit="return confirm('Hapus kupon ini?');">
                                                <input type="hidden" name="action" value="delete_coupon">
                                                <input type="hidden" name="id" value="<?php echo $c['id']; ?>">
                                                <button type="submit" class="btn-action-icon" title="Hapus">
                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleAdminSidebar()"></div>
    <script src="../assets/js/admin-sidebar.js?v=2.2"></script>
</body>
</html>
