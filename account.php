<?php 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'includes/header.php'; 
?>
<!-- Midtrans SNAP JS -->
<script src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="Mid-client-pDcnfKIjDCBqRo7L"></script>
<?php 

$profile_success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        
        if (!empty($fullName)) {
            $upStmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, address = ? WHERE id = ?");
            $upStmt->execute([$fullName, $phone, $address, $_SESSION['user_id']]);
            $_SESSION['user_name'] = $fullName;
            $profile_success = 'Pembaruan data profil berhasil disimpan!';
        }
    } elseif ($action === 'customer_confirm_received') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        if ($orderId > 0) {
            $checkStmt = $pdo->prepare("SELECT id, shipping_address FROM orders WHERE id = ? AND user_id = ?");
            $checkStmt->execute([$orderId, $_SESSION['user_id']]);
            $ordCheck = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if ($ordCheck) {
                $recipientName = $_SESSION['user_name'] ?? 'Pelanggan Langsung';
                $upd = $pdo->prepare("
                    UPDATE orders 
                    SET delivery_status = 'delivered', 
                        status = 'delivered', 
                        payment_status = 'paid', 
                        received_by = ?, 
                        delivered_at = NOW() 
                    WHERE id = ?
                ");
                $upd->execute([$recipientName, $orderId]);

                // Integrasi Jurnal Akuntansi Otomatis saat Pelanggan Mengonfirmasi Pesanan Diterima
                require_once __DIR__ . '/includes/accounting.php';
                ensureSaleJournalRecorded($pdo, $orderId, 'Konfirmasi Diterima Pelanggan');

                require_once 'includes/logger.php';
                logActivity(
                    'CUSTOMER_CONFIRM_DELIVERY',
                    'Pesanan',
                    "Pelanggan {$recipientName} telah mengonfirmasi bahwa pesanan #ORD-" . sprintf('%03d', $orderId) . " sudah diterima dengan baik.",
                    'info'
                );

                $profile_success = "Konfirmasi berhasil! Terima kasih telah mengonfirmasi penerimaan Pesanan #ORD-" . sprintf('%03d', $orderId) . ". Selamat menikmati Donat Oyan!";
            }
        }
    }
}

// Fetch User Data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

// Fetch Orders with item summary
$stmt = $pdo->prepare("
    SELECT o.*,
           GROUP_CONCAT(CONCAT(oi.quantity, 'x ', p.name) SEPARATOR ', ') as items_summary
    FROM orders o
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN products p ON oi.product_id = p.id
    WHERE o.user_id = ?
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch Wishlist
$stmt = $pdo->prepare("SELECT w.id as wish_id, p.* FROM wishlist w JOIN products p ON w.product_id = p.id WHERE w.user_id = ? ORDER BY w.created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$wishlist = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
    <section style="padding: 50px 8%; min-height: 65vh; display: flex; gap: 40px; flex-wrap: wrap;" class="fade-in-up">
        
        <!-- Sidebar Navigation -->
        <div style="flex: 1; background: #fff; padding: 30px; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); height: fit-content; min-width: 250px;">
            <div style="text-align: center; margin-bottom: 30px; border-bottom: 1px solid #eee; padding-bottom: 20px;">
                <div style="width: 90px; height: 90px; border-radius: 50%; background: var(--login-bg-maroon); margin: 0 auto 15px; display:flex; justify-content:center; align-items:center; color:white; box-shadow: 0 5px 15px rgba(109, 33, 79, 0.4);">
                    <svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                        <circle cx="12" cy="7" r="4"></circle>
                    </svg>
                </div>
                <h3 style="font-size: 1.3em;"><?php echo htmlspecialchars($user['full_name']); ?></h3>
                <p style="color: #666; font-size: 14px; margin-top: 5px;"><?php echo htmlspecialchars($user['email']); ?></p>
            </div>
            
            <ul style="list-style: none; padding: 0;" id="account-tabs">
                <li style="margin-bottom: 15px;">
                    <a href="#" data-target="tab-profile" class="tab-link active" style="text-decoration: none; color: var(--login-bg-maroon); font-weight: bold; display: flex; align-items: center; gap: 10px; padding: 12px 20px; background: rgba(109, 33, 79, 0.1); border-radius: 8px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                        <span>Pengaturan Profil</span>
                    </a>
                </li>
                <li style="margin-bottom: 15px;">
                    <a href="#" data-target="tab-orders" class="tab-link" style="text-decoration: none; color: #555; display: flex; align-items: center; gap: 10px; padding: 12px 20px; border-radius: 8px; transition: background 0.2s;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                        <span>Riwayat Pesanan</span>
                    </a>
                </li>
                <li style="margin-bottom: 15px;">
                    <a href="#" data-target="tab-wishlist" class="tab-link" style="text-decoration: none; color: #555; display: flex; align-items: center; gap: 10px; padding: 12px 20px; border-radius: 8px; transition: background 0.2s;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                        <span>Daftar Favorit (<?php echo count($wishlist); ?>)</span>
                    </a>
                </li>
                <li style="margin-top: 30px; border-top: 1px solid #eee; padding-top: 20px;">
                    <a href="logout.php" style="text-decoration: none; color: #ff4444; font-weight: bold; display: flex; align-items: center; gap: 10px; padding: 12px 20px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                        <span>Keluar</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- Main Content Area -->
        <div style="flex: 3; background: #fff; padding: 40px; border-radius: 15px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); min-width: 300px;">
            
            <!-- PROFILE TAB -->
            <div id="tab-profile" class="tab-content">
                <h2 style="margin-bottom: 25px; font-size: 1.8em; color: var(--login-bg-maroon); font-weight: 800; border-bottom: 1px solid #EDF2F7; padding-bottom: 15px;">Pengaturan Profil</h2>
                
                <?php if (!empty($profile_success)): ?>
                    <div style="background: #DEF7EC; border: 1px solid #BCF0DA; color: #03543F; padding: 14px 20px; border-radius: 12px; margin-bottom: 25px; font-weight: 600; display: flex; align-items: center; gap: 10px;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span><?php echo htmlspecialchars($profile_success); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="account.php">
                    <input type="hidden" name="action" value="update_profile">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 35px;">
                        <div>
                            <label style="display: block; margin-bottom: 8px; font-weight: 700; color: #4A5568; font-size: 0.92em;">Nama Lengkap</label>
                            <input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required style="width: 100%; padding: 13px 16px; border: 1.5px solid #E2E8F0; border-radius: 12px; font-size: 0.98em; outline: none; transition: border-color 0.2s;" onfocus="this.style.borderColor='var(--login-bg-maroon)'" onblur="this.style.borderColor='#E2E8F0'">
                        </div>
                        <div>
                            <label style="display: block; margin-bottom: 8px; font-weight: 700; color: #4A5568; font-size: 0.92em;">Alamat Email</label>
                            <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" readonly style="width: 100%; padding: 13px 16px; border: 1.5px solid #EDF2F7; background: #F8FAFC; border-radius: 12px; font-size: 0.98em; outline: none; color: #94A3B8; cursor: not-allowed;">
                        </div>
                        <div>
                            <label style="display: block; margin-bottom: 8px; font-weight: 700; color: #4A5568; font-size: 0.92em;">Nomor Telepon / WhatsApp</label>
                            <input type="text" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="Contoh: 081234567890" style="width: 100%; padding: 13px 16px; border: 1.5px solid #E2E8F0; border-radius: 12px; font-size: 0.98em; outline: none; transition: border-color 0.2s;" onfocus="this.style.borderColor='var(--login-bg-maroon)'" onblur="this.style.borderColor='#E2E8F0'">
                        </div>
                        <div style="grid-column: span 2;">
                            <label style="display: block; margin-bottom: 8px; font-weight: 700; color: #4A5568; font-size: 0.92em;">Alamat Lengkap Pengiriman</label>
                            <textarea name="address" rows="3" placeholder="Masukkan nama jalan, nomor rumah, RT/RW, dan patokan..." style="width: 100%; padding: 13px 16px; border: 1.5px solid #E2E8F0; border-radius: 12px; font-size: 0.98em; outline: none; font-family: inherit; resize: vertical; transition: border-color 0.2s;" onfocus="this.style.borderColor='var(--login-bg-maroon)'" onblur="this.style.borderColor='#E2E8F0'"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-capsule" style="padding: 13px 36px; font-size: 1em;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                        <span>Simpan Perubahan</span>
                    </button>
                </form>
            </div>

            <!-- ORDER HISTORY TAB -->
            <div id="tab-orders" class="tab-content" style="display: none;">
                <h2 style="margin-bottom: 25px; font-size: 2em; border-bottom: 2px solid #eee; padding-bottom: 15px;">Riwayat Pesanan</h2>
                
                <?php if (isset($_GET['paid'])): ?>
                    <div style="background: #DEF7EC; border: 1.5px solid #31C48D; color: #03543F; padding: 14px 20px; border-radius: 12px; margin-bottom: 25px; font-weight: 700; display: flex; align-items: center; gap: 10px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.15);">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Pembayaran Berhasil! Pesanan Anda telah lunas dan kini sedang disiapkan segar oleh baker Donat Oyan.</span>
                    </div>
                <?php endif; ?>

                <?php if(empty($orders)): ?>
                    <div style="text-align: center; padding: 50px; color: #888;">
                        <div style="margin-bottom: 12px; display: flex; justify-content: center; color: #9CA3AF;">
                            <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                                <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                                <line x1="12" y1="22.08" x2="12" y2="12"></line>
                            </svg>
                        </div>
                        <p style="font-size: 1.2em;">Belum ada riwayat pesanan.</p>
                        <a href="catalog.php" class="btn btn-capsule" style="margin-top: 20px; display: inline-block;">Mulai Belanja</a>
                    </div>
                <?php else: ?>
                    <?php foreach($orders as $order): 
                        $isDelivery = ($order['shipping_method'] === 'delivery' || (!empty($order['shipping_address']) && $order['shipping_address'] !== 'Ambil di Toko'));
                        $delStatus = $order['delivery_status'] ?? ($order['status'] === 'delivered' ? 'delivered' : 'pending_courier');
                        $isUnpaidPending = ($order['status'] === 'pending' && $order['payment_status'] !== 'paid');
                    ?>
                    <div style="border: 1px solid rgba(109, 33, 79, 0.1); border-radius: 16px; padding: 24px; margin-bottom: 24px; background: #FFFFFF; box-shadow: 0 4px 18px rgba(109, 33, 79, 0.04);">
                        
                        <!-- Order Card Top Bar -->
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 14px; padding-bottom: 16px; border-bottom: 1px solid #F1ECE6;">
                            <div>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div style="font-weight: 800; font-size: 1.15em; color: var(--login-bg-maroon); font-family: 'Consolas', monospace;">
                                        #ORD-<?php echo sprintf('%03d', $order['id']); ?>
                                    </div>
                                    <span style="font-size: 0.82em; color: #64748B;">
                                        <?php echo date('d M Y, H:i', strtotime($order['created_at'])); ?>
                                    </span>
                                </div>
                                <div style="margin-top: 8px; font-size: 0.85em; display: flex; gap: 8px; flex-wrap: wrap;">
                                    <span style="background: <?php echo ($order['status'] === 'processing' ? '#fef3c7' : ($order['status'] === 'delivered' ? '#def7ec' : ($order['status'] === 'cancelled' ? '#fde8e8' : '#e0f7fa'))); ?>; color: <?php echo ($order['status'] === 'processing' ? '#92400e' : ($order['status'] === 'delivered' ? '#03543f' : ($order['status'] === 'cancelled' ? '#9b1c1c' : '#006064'))); ?>; padding: 4px 12px; border-radius: 20px; font-weight: 700; text-transform: uppercase;">
                                        <?php echo htmlspecialchars($order['status'] === 'processing' ? 'Diproses' : ($order['status'] === 'delivered' ? 'Selesai' : ($order['status'] === 'cancelled' ? 'Dibatalkan' : 'Pending'))); ?>
                                    </span>
                                    <span style="background: <?php echo ($order['payment_status'] === 'paid' ? '#e6f4ea' : ($order['payment_status'] === 'failed' ? '#fce8e6' : '#fff3e0')); ?>; color: <?php echo ($order['payment_status'] === 'paid' ? '#137333' : ($order['payment_status'] === 'failed' ? '#c5221f' : '#e65100')); ?>; padding: 4px 12px; border-radius: 20px; font-weight: 700;">
                                        <?php echo ($order['payment_status'] === 'paid' ? 'LUNAS' : ($order['payment_status'] === 'failed' ? 'GAGAL' : 'MENUNGGU ' . strtoupper(htmlspecialchars($order['payment_method'])))); ?>
                                    </span>
                                </div>
                            </div>

                            <div style="text-align: right; display: flex; flex-direction: column; align-items: flex-end; gap: 6px;">
                                <div style="font-size: 1.45em; font-weight: 900; color: #221A1C;">
                                    Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?>
                                </div>
                                <?php if (!empty($order['discount_amount']) && (float)$order['discount_amount'] > 0): ?>
                                    <span style="font-size: 0.78em; color: #047857; font-weight: 700; background: #ECFDF5; border: 1px solid #A7F3D0; padding: 3px 9px; border-radius: 6px; display: inline-flex; align-items: center; gap: 5px;">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                                        <span>Diskon Kupon (<?php echo htmlspecialchars($order['coupon_code']); ?>): -Rp <?php echo number_format($order['discount_amount'], 0, ',', '.'); ?></span>
                                    </span>
                                <?php endif; ?>
                                <a href="cetak_struk.php?order_id=<?php echo $order['id']; ?>" target="_blank" class="btn-print-receipt" style="display: inline-flex; align-items: center; gap: 7px; padding: 7px 15px; border: 1.5px solid var(--login-bg-maroon); color: var(--login-bg-maroon); border-radius: 8px; font-size: 0.85em; font-weight: 700; text-decoration: none; background: #fff; transition: all 0.2s;" onmouseover="this.style.background='var(--login-bg-maroon)'; this.style.color='#fff';" onmouseout="this.style.background='#fff'; this.style.color='var(--login-bg-maroon)';">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="6 9 6 2 18 2 18 9"></polyline>
                                        <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                                        <rect x="6" y="14" width="12" height="8"></rect>
                                    </svg>
                                    <span>Cetak Struk</span>
                                </a>
                            </div>
                        </div>

                        <!-- Item Summary -->
                        <?php if (!empty($order['items_summary'])): ?>
                            <div style="margin-top: 12px; font-size: 0.88em; color: #475569; display: flex; align-items: center; gap: 8px; background: #F8FAFC; border: 1px solid #E2E8F0; padding: 8px 14px; border-radius: 10px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--login-bg-maroon)" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                                <span><strong style="color: var(--login-bg-maroon);">Rincian Pesanan:</strong> <?php echo htmlspecialchars($order['items_summary']); ?></span>
                            </div>
                        <?php endif; ?>

                        <!-- ACTION BANNER: PENDING PAYMENT (BAYAR SEKARANG / BATALKAN) -->
                        <?php if ($isUnpaidPending): ?>
                            <div class="unpaid-action-banner" style="margin-top: 16px; padding: 16px 20px; background: #FFFBEB; border: 1.5px solid #FCD34D; border-radius: 14px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; box-shadow: 0 2px 8px rgba(245, 158, 11, 0.08);">
                                <div style="display: flex; align-items: center; gap: 12px; max-width: 540px;">
                                    <div style="width: 40px; height: 40px; border-radius: 50%; background: #FDE68A; color: #92400E; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                    </div>
                                    <div>
                                        <strong style="color: #92400E; font-size: 0.96em; display: block; margin-bottom: 2px;">
                                            Menunggu Pembayaran (<?php echo strtoupper(htmlspecialchars($order['payment_method'])); ?>)
                                        </strong>
                                        <span style="font-size: 0.83em; color: #78350F; line-height: 1.4; display: block;">
                                            Pesanan telah tercatat di sistem. Silakan selesaikan pembayaran untuk memunculkan kode pembayaran Anda.
                                        </span>
                                    </div>
                                </div>
                                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                    <button type="button" class="btn-resume-pay" data-order-id="<?php echo $order['id']; ?>" data-order-no="#ORD-<?php echo sprintf('%03d', $order['id']); ?>" style="display: inline-flex; align-items: center; gap: 8px; padding: 11px 20px; background: linear-gradient(135deg, #10B981, #059669); color: white; border: none; border-radius: 10px; font-weight: 700; font-size: 0.9em; cursor: pointer; box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35); transition: all 0.2s;" onmouseover="this.style.transform='translateY(-2px)';" onmouseout="this.style.transform='translateY(0)';">
                                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                                        <span>Bayar Sekarang</span>
                                    </button>
                                    <button type="button" class="btn-cancel-pending" data-order-id="<?php echo $order['id']; ?>" data-order-no="#ORD-<?php echo sprintf('%03d', $order['id']); ?>" style="display: inline-flex; align-items: center; gap: 5px; padding: 11px 16px; background: #FEF2F2; color: #DC2626; border: 1.5px solid #FECDD3; border-radius: 10px; font-weight: 700; font-size: 0.86em; cursor: pointer; transition: all 0.2s;" onmouseover="this.style.background='#FEE2E2'" onmouseout="this.style.background='#FEF2F2'">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                        <span>Batalkan</span>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- LIVE DELIVERY TRACKER / PICKUP DETAILS -->
                        <?php if ($isDelivery): ?>
                            <div style="margin-top: 18px; background: #FAF7F2; border: 1px solid #EDE4DE; border-radius: 14px; padding: 20px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <div style="width: 32px; height: 32px; border-radius: 50%; background: #FAF0E8; color: #D95328; display: flex; align-items: center; justify-content: center;">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                                        </div>
                                        <div>
                                            <div style="font-weight: 800; color: var(--login-bg-maroon); font-size: 0.95em;">Status Pengantaran Pesanan</div>
                                            <div style="font-size: 0.8em; color: #64748B;">Alamat Tujuan: <?php echo htmlspecialchars($order['shipping_address']); ?></div>
                                        </div>
                                    </div>
                                    
                                    <?php if (!empty($order['courier_name'])): ?>
                                        <div style="font-size: 0.82em; background: #FFFFFF; padding: 6px 12px; border-radius: 20px; border: 1px solid #EDE4DE; font-weight: 600; color: #334155; display: inline-flex; align-items: center; gap: 6px;">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#D95328" stroke-width="2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                                            <span>Kurir: <strong style="color: var(--login-bg-maroon);"><?php echo htmlspecialchars($order['courier_name']); ?></strong></span>
                                            <?php if (!empty($order['courier_phone'])): ?>
                                                <span style="color: #64748B;">(<?php echo htmlspecialchars($order['courier_phone']); ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Customer Courier Notes if present -->
                                <?php if (!empty($order['delivery_notes'])): ?>
                                    <div style="margin-bottom: 16px; font-size: 0.82em; color: #334155; background: #FFFFFF; border: 1px dashed #CBD5E1; padding: 8px 14px; border-radius: 8px; display: flex; align-items: center; gap: 8px;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="var(--login-bg-maroon)" stroke-width="2" style="flex-shrink:0;"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                                        <span><strong>Catatan untuk Kurir:</strong> <?php echo htmlspecialchars($order['delivery_notes']); ?></span>
                                    </div>
                                <?php endif; ?>

                                <!-- 4-Step Tracker Visual Progress -->
                                <?php
                                $step1Done = true;
                                $step2Done = ($order['status'] === 'processing' || $order['status'] === 'delivered' || $delStatus === 'on_the_way' || $delStatus === 'delivered');
                                $step3Done = ($delStatus === 'on_the_way' || $delStatus === 'delivered');
                                $step4Done = ($delStatus === 'delivered');
                                ?>
                                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; text-align: center; margin: 18px 0 10px; position: relative;">
                                    
                                    <!-- Step 1 -->
                                    <div>
                                        <div style="width: 30px; height: 30px; border-radius: 50%; background: #10B981; color: white; display: flex; align-items: center; justify-content: center; margin: 0 auto 6px; font-size: 0.85em; font-weight: 800;">✓</div>
                                        <div style="font-size: 0.8em; font-weight: 700; color: #166534;">Pesanan Masuk</div>
                                        <div style="font-size: 0.72em; color: #64748B;"><?php echo date('H:i', strtotime($order['created_at'])); ?></div>
                                    </div>

                                    <!-- Step 2 -->
                                    <div>
                                        <div style="width: 30px; height: 30px; border-radius: 50%; background: <?php echo $step2Done ? '#10B981' : '#E2E8F0'; ?>; color: <?php echo $step2Done ? 'white' : '#64748B'; ?>; display: flex; align-items: center; justify-content: center; margin: 0 auto 6px; font-size: 0.85em; font-weight: 800;">
                                            <?php echo $step2Done ? '✓' : '2'; ?>
                                        </div>
                                        <div style="font-size: 0.8em; font-weight: 700; color: <?php echo $step2Done ? '#166534' : '#64748B'; ?>;">Proses Produksi</div>
                                        <div style="font-size: 0.72em; color: #64748B;">Dapur Toko</div>
                                    </div>

                                    <!-- Step 3 -->
                                    <div>
                                        <div style="width: 30px; height: 30px; border-radius: 50%; background: <?php echo ($delStatus === 'on_the_way') ? '#0284C7' : ($step3Done ? '#10B981' : '#E2E8F0'); ?>; color: <?php echo $step3Done ? 'white' : '#64748B'; ?>; display: flex; align-items: center; justify-content: center; margin: 0 auto 6px; font-size: 0.85em; font-weight: 800; box-shadow: <?php echo ($delStatus === 'on_the_way') ? '0 0 0 4px rgba(2, 132, 199, 0.2)' : 'none'; ?>;">
                                            <?php echo $step3Done ? '✓' : '3'; ?>
                                        </div>
                                        <div style="font-size: 0.8em; font-weight: 700; color: <?php echo ($delStatus === 'on_the_way') ? '#0284C7' : ($step3Done ? '#166534' : '#64748B'); ?>;">Pengantaran</div>
                                        <div style="font-size: 0.72em; color: #64748B;"><?php echo !empty($order['dispatched_at']) ? date('H:i', strtotime($order['dispatched_at'])) : 'Menunggu Kurir'; ?></div>
                                    </div>

                                    <!-- Step 4 -->
                                    <div>
                                        <div style="width: 30px; height: 30px; border-radius: 50%; background: <?php echo $step4Done ? '#10B981' : '#E2E8F0'; ?>; color: <?php echo $step4Done ? 'white' : '#64748B'; ?>; display: flex; align-items: center; justify-content: center; margin: 0 auto 6px; font-size: 0.85em; font-weight: 800;">
                                            <?php echo $step4Done ? '✓' : '4'; ?>
                                        </div>
                                        <div style="font-size: 0.8em; font-weight: 700; color: <?php echo $step4Done ? '#166534' : '#64748B'; ?>;">Pesanan Tiba</div>
                                        <div style="font-size: 0.72em; color: #64748B;"><?php echo !empty($order['delivered_at']) ? date('H:i', strtotime($order['delivered_at'])) : 'Tujuan'; ?></div>
                                    </div>
                                </div>

                                <!-- Real-time Status Callout & Confirmation Action -->
                                <?php if ($delStatus === 'on_the_way'): ?>
                                    <div style="background: #ECFDF5; border: 1.5px solid #A7F3D0; border-radius: 12px; padding: 14px 18px; margin-top: 14px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                                        <div>
                                            <strong style="color: #065F46; font-size: 0.95em;">Kurir dalam perjalanan menuju alamat Anda</strong>
                                            <div style="font-size: 0.85em; color: #047857; margin-top: 2px;">
                                                Apakah pesanan sudah sampai di tangan Anda? Silakan klik tombol di bawah untuk menyelesaikan konfirmasi penerimaan:
                                            </div>
                                        </div>
                                        <form method="POST" action="account.php" onsubmit="return confirm('Konfirmasi bahwa pesanan donat sudah Anda terima dengan baik?');">
                                            <input type="hidden" name="action" value="customer_confirm_received">
                                            <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                            <button type="submit" class="btn btn-capsule" style="background: #10B981; color: white; padding: 10px 22px; font-size: 0.9em; box-shadow: 0 4px 14px rgba(16, 185, 129, 0.35);">
                                                Konfirmasi Sudah Diterima
                                            </button>
                                        </form>
                                    </div>
                                <?php elseif ($delStatus === 'delivered'): ?>
                                    <div style="background: #F0FDF4; border: 1px solid #BBF7D0; border-radius: 12px; padding: 12px 18px; margin-top: 14px; color: #166534; font-size: 0.88em; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                        <span>Pesanan telah berhasil diterima<?php echo !empty($order['received_by']) ? ' oleh <strong>' . htmlspecialchars($order['received_by']) . '</strong>' : ''; ?><?php echo !empty($order['delivered_at']) ? ' pada ' . date('d M Y, H:i', strtotime($order['delivered_at'])) : ''; ?>. Terima kasih atas pesanan Anda.</span>
                                    </div>
                                <?php else: ?>
                                    <div style="background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 12px; padding: 12px 18px; margin-top: 14px; color: #92400E; font-size: 0.88em; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                        <span>Pesanan sedang disiapkan di dapur toko &amp; menunggu kurir ditugaskan.</span>
                                    </div>
                                <?php endif; ?>

                            </div>
                        <?php else: ?>
                            <!-- PICKUP IN STORE -->
                            <div style="margin-top: 16px; background: #FAF7F2; border: 1px solid #EDE4DE; border-radius: 12px; padding: 12px 18px; color: var(--brand-dark); font-size: 0.88em; display: flex; align-items: center; gap: 10px;">
                                <div style="width: 32px; height: 32px; border-radius: 50%; background: #FAF0E8; color: var(--login-bg-maroon); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                                </div>
                                <div>
                                    <strong>Metode: Pengambilan di Toko (Pickup)</strong>
                                    <div style="font-size: 0.82em; color: #64748B; margin-top: 2px;">Jl. Kebahagiaan Manis No. 88, Jakarta Selatan. Tunjukkan nomor pesanan atau struk ke kasir saat mengambil donat.</div>
                                </div>
                            </div>
                        <?php endif; ?>

                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- WISHLIST TAB -->
            <div id="tab-wishlist" class="tab-content" style="display: none;">
                <h2 style="margin-bottom: 30px; font-size: 2em; border-bottom: 2px solid #eee; padding-bottom: 15px;">Daftar Favorit Saya</h2>
                
                <?php if(empty($wishlist)): ?>
                    <div style="text-align: center; padding: 50px; color: #888;">
                        <div style="margin-bottom: 12px; display: flex; justify-content: center; color: #9CA3AF;">
                            <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                            </svg>
                        </div>
                        <p style="font-size: 1.2em; color: var(--login-bg-maroon); font-weight: 700;">Daftar favorit Anda masih kosong.</p>
                        <p style="font-size: 0.9em; color: #64748B;">Tekan ikon hati pada menu donat untuk menyimpannya di sini!</p>
                        <a href="catalog.php" class="btn btn-capsule" style="margin-top: 20px; display: inline-flex;">Lihat Menu</a>
                    </div>
                <?php else: ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 20px;">
                        <?php foreach($wishlist as $item): ?>
                        <div style="border: 1px solid rgba(109, 33, 79, 0.08); border-radius: 16px; padding: 18px; text-align: center; position: relative; background: #FFFFFF; box-shadow: var(--shadow-sm); transition: transform 0.25s;" onmouseover="this.style.transform='translateY(-4px)'" onmouseout="this.style.transform='translateY(0)'">
                            
                            <!-- Remove Wishlist Btn -->
                            <form action="wishlist_action.php" method="POST" style="position: absolute; top: 12px; right: 12px;" class="remove-wish-form">
                                <input type="hidden" name="product_id" value="<?php echo $item['id']; ?>">
                                <button type="submit" style="background: white; border: 1px solid #FFE4E6; border-radius: 50%; width: 34px; height: 34px; cursor: pointer; box-shadow: 0 4px 10px rgba(0,0,0,0.06); color: #E11D48; display: flex; align-items: center; justify-content: center; transition: all 0.2s;" onmouseover="this.style.background='#FFF1F2'" onmouseout="this.style.background='white'" title="Hapus dari Favorit">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="#E11D48" stroke="#E11D48" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                </button>
                            </form>
                            
                            <img src="<?php echo htmlspecialchars($item['image_url']); ?>" style="width: 100%; height: 145px; object-fit: cover; border-radius: 12px; margin-bottom: 14px;">
                            <h3 style="font-size: 1.05em; font-weight: 700; margin-bottom: 6px; color: var(--text-dark);"><?php echo htmlspecialchars($item['name']); ?></h3>
                            <div style="font-weight: 800; color: var(--login-bg-maroon); margin-bottom: 15px; font-size: 1.15em;">Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></div>
                            
                            <!-- Add to Cart directly from Wishlist -->
                            <form action="cart_action.php" method="POST">
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="product_id" value="<?php echo $item['id']; ?>">
                                <input type="hidden" name="qty" value="1">
                                <button type="submit" class="btn btn-capsule" style="width: 100%; padding: 10px; font-size: 0.9em; display: flex; align-items: center; justify-content: center; gap: 6px;">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                                    <span>+ Keranjang</span>
                                </button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        </div>

    </section>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const tabLinks = document.querySelectorAll('.tab-link');
            const tabContents = document.querySelectorAll('.tab-content');

            function switchTab(targetId) {
                tabLinks.forEach(l => {
                    l.classList.remove('active');
                    l.style.background = 'transparent';
                    l.style.color = '#555';
                    l.style.fontWeight = 'normal';
                });
                
                const activeLink = document.querySelector(`.tab-link[data-target="${targetId}"]`);
                if (activeLink) {
                    activeLink.classList.add('active');
                    activeLink.style.background = 'rgba(109, 33, 79, 0.1)';
                    activeLink.style.color = 'var(--login-bg-maroon)';
                    activeLink.style.fontWeight = 'bold';
                }
                
                tabContents.forEach(c => c.style.display = 'none');
                const targetContent = document.getElementById(targetId);
                if (targetContent) {
                    targetContent.style.display = 'block';
                }
            }

            tabLinks.forEach(link => {
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    const targetId = link.getAttribute('data-target');
                    switchTab(targetId);
                });
            });

            // Auto-switch to tab based on URL parameter or hash
            const urlParams = new URLSearchParams(window.location.search);
            const targetTab = urlParams.get('tab');
            const hasPaid = urlParams.has('paid');

            if (targetTab === 'orders' || hasPaid || window.location.hash === '#orders') {
                switchTab('tab-orders');
            } else if (targetTab === 'wishlist' || window.location.hash === '#wishlist') {
                switchTab('tab-wishlist');
            }
            
            // Wishlist removal without reload (soft update)
            const removeWishForms = document.querySelectorAll('.remove-wish-form');
            removeWishForms.forEach(form => {
                form.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const formData = new FormData(this);
                    fetch('wishlist_action.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(res => res.json())
                    .then(data => {
                        if(data.status === 'success') {
                            this.closest('div').style.display = 'none';
                        }
                    });
                });
            });

            // ==========================================
            // RESUME PAYMENT: MIDTRANS SNAP (QRIS / VA)
            // ==========================================
            document.querySelectorAll('.btn-resume-pay').forEach(btn => {
                btn.addEventListener('click', function() {
                    const orderId = this.getAttribute('data-order-id');
                    const orderNo = this.getAttribute('data-order-no');
                    const originalHtml = this.innerHTML;

                    this.disabled = true;
                    this.innerHTML = `<span>Memuat Pembayaran...</span>`;

                    fetch('process_resume_payment.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'get_snap_token', order_id: orderId })
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.status === 'success' && data.token) {
                            if (typeof snap === 'undefined') {
                                alert('Sistem Midtrans Snap sedang dimuat, silakan coba beberapa detik lagi.');
                                btn.disabled = false;
                                btn.innerHTML = originalHtml;
                                return;
                            }

                            snap.pay(data.token, {
                                onSuccess: function(result) {
                                    syncPaymentStatus(result.order_id || data.midtrans_order_id, 'settlement', orderNo);
                                },
                                onPending: function(result) {
                                    syncPaymentStatus(result.order_id || data.midtrans_order_id, 'pending', orderNo);
                                },
                                onError: function(result) {
                                    alert('Pembayaran gagal atau dibatalkan sistem.');
                                    btn.disabled = false;
                                    btn.innerHTML = originalHtml;
                                },
                                onClose: function() {
                                    btn.disabled = false;
                                    btn.innerHTML = originalHtml;
                                }
                            });
                        } else {
                            alert('Gagal memproses pembayaran: ' + (data.message || 'Terjadi kesalahan'));
                            btn.disabled = false;
                            btn.innerHTML = originalHtml;
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        alert('Terjadi kendala jaringan saat menghubungi server.');
                        btn.disabled = false;
                        btn.innerHTML = originalHtml;
                    });
                });
            });

            function syncPaymentStatus(midtransOrderId, transactionStatus, orderNo) {
                fetch('update_midtrans_status.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        order_id: midtransOrderId,
                        transaction_status: transactionStatus
                    })
                })
                .finally(() => {
                    if (transactionStatus === 'settlement' || transactionStatus === 'capture') {
                        window.location.href = 'account.php?tab=orders&paid=1';
                    } else {
                        window.location.href = 'account.php?tab=orders';
                    }
                });
            }

            // ==========================================
            // CANCEL PENDING ORDER BY CUSTOMER
            // ==========================================
            document.querySelectorAll('.btn-cancel-pending').forEach(btn => {
                btn.addEventListener('click', function() {
                    const orderId = this.getAttribute('data-order-id');
                    const orderNo = this.getAttribute('data-order-no');

                    if (!confirm(`Apakah Anda yakin ingin membatalkan pesanan ${orderNo}? Stok donat yang Anda pesan akan dikembalikan ke etalase toko.`)) {
                        return;
                    }

                    const originalText = this.innerHTML;
                    this.disabled = true;
                    this.innerHTML = '<span>Membatalkan...</span>';

                    fetch('process_resume_payment.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'cancel_order', order_id: orderId })
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.status === 'success') {
                            alert(data.message);
                            window.location.href = 'account.php?tab=orders';
                        } else {
                            alert('Gagal membatalkan: ' + (data.message || 'Terjadi kesalahan'));
                            btn.disabled = false;
                            btn.innerHTML = originalText;
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        alert('Terjadi kesalahan jaringan.');
                        btn.disabled = false;
                        btn.innerHTML = originalText;
                    });
                });
            });
        });
    </script>
<?php require_once 'includes/footer.php'; ?>
