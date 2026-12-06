<?php 
session_start();
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require_once 'includes/header.php'; 

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT c.quantity, p.name, p.price, p.image_url FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?");
$stmt->execute([$user_id]);
$cart_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

if(empty($cart_items)) {
    echo "<div style='padding: 100px; text-align:center;'><h2>Keranjang Anda kosong!</h2><a href='catalog.php' class='btn btn-capsule'>Belanja Sekarang</a></div>";
    require_once 'includes/footer.php';
    exit;
}

$subtotal = 0;
foreach($cart_items as $item) {
    $subtotal += $item['price'] * $item['quantity'];
}

$stmt = $pdo->prepare("SELECT full_name, email, phone, address FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
?>
    <!-- Midtrans SNAP JS -->
    <script src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="Mid-client-pDcnfKIjDCBqRo7L"></script>

    <style>
        .checkout-container {
            max-width: 1100px;
            margin: 40px auto 80px;
            display: flex;
            gap: 40px;
            padding: 0 20px;
        }
        
        /* Progress Steps */
        .progress-steps {
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 30px auto 40px;
            gap: 15px;
            font-weight: 600;
            color: #94A3B8;
            font-size: 0.95em;
        }
        .step-circle {
            width: 32px; height: 32px;
            border-radius: 50%;
            background: #E2E8F0;
            display: flex; justify-content: center; align-items: center;
            color: #64748B;
            font-size: 13px;
            font-weight: 700;
        }
        .step.active { color: var(--login-bg-maroon); font-weight: 700; }
        .step.active .step-circle { background: var(--login-bg-maroon); color: white; box-shadow: 0 4px 12px rgba(109, 33, 79, 0.25); }
        .step.completed .step-circle { background: #10B981; color: white; }
        .step-line { width: 45px; height: 2px; background: #E2E8F0; }
        
        /* Left Column Styles */
        .left-col { flex: 1.5; }
        .section-title { font-size: 1.2em; font-weight: 800; margin-bottom: 16px; color: var(--login-bg-maroon); letter-spacing: -0.3px; }
        
        .form-card {
            background: #fff;
            padding: 28px;
            border-radius: 20px;
            border: 1px solid rgba(109, 33, 79, 0.08);
            box-shadow: var(--shadow-sm);
            margin-bottom: 25px;
        }
        
        /* Payment Options Custom Styling */
        .payment-card {
            display: flex;
            align-items: center;
            padding: 16px 20px;
            border: 1.5px solid #E2E8F0;
            border-radius: 14px;
            margin-bottom: 14px;
            cursor: pointer;
            transition: all 0.22s ease;
            background: #fff;
            gap: 12px;
        }
        .payment-card:hover { border-color: rgba(109, 33, 79, 0.35); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(0,0,0,0.03); }
        .payment-card.active {
            border: 2px solid var(--login-bg-maroon);
            background: #FFFDFE;
            box-shadow: 0 4px 16px rgba(109, 33, 79, 0.08);
        }
        .payment-card input[type="radio"] {
            accent-color: var(--login-bg-maroon);
            transform: scale(1.15);
            cursor: pointer;
            flex-shrink: 0;
        }
        .payment-info { flex: 1; min-width: 140px; }
        .payment-title { font-weight: 700; font-size: 1em; color: var(--text-dark); }
        .payment-desc { font-size: 0.83em; color: #64748B; margin-top: 3px; }

        /* Professional Payment Gateway Brand Badges */
        .payment-brand-logos {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            justify-content: flex-end;
            flex-shrink: 0;
        }
        .payment-logo-badge {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 6px;
            padding: 3px 6px;
            height: 28px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
            transition: border-color 0.2s;
        }
        .payment-card:hover .payment-logo-badge {
            border-color: #CBD5E1;
        }
        .payment-logo-badge img {
            height: 18px;
            width: auto;
            max-width: 58px;
            object-fit: contain;
            display: block;
        }
        
        /* Right Column (Summary) */
        .right-col { flex: 1; }
        .summary-card {
            background: #FFFFFF;
            border: 1px solid rgba(109, 33, 79, 0.08);
            border-radius: 24px;
            padding: 30px;
            box-shadow: var(--shadow-sm);
            position: sticky;
            top: 90px;
        }
        
        .pay-btn {
            width: 100%;
            background: linear-gradient(135deg, var(--login-bg-maroon) 0%, var(--login-bg-maroon-dark) 100%);
            color: white;
            border: none;
            padding: 16px 24px;
            border-radius: 50px;
            font-size: 1.1em;
            font-weight: 800;
            cursor: pointer;
            transition: all 0.25s ease;
            box-shadow: 0 8px 24px rgba(109, 33, 79, 0.32);
            font-family: inherit;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .pay-btn:hover { 
            background: linear-gradient(135deg, #7D265B 0%, #54163C 100%); 
            transform: translateY(-2px); 
            box-shadow: 0 12px 28px rgba(109, 33, 79, 0.42); 
        }
        .pay-btn:active { transform: translateY(0); }
    </style>

    <div class="progress-steps fade-in-up">
        <div class="step completed" style="display:flex; align-items:center; gap:8px;"><div class="step-circle">&#10003;</div> Keranjang</div>
        <div class="step-line"></div>
        <div class="step active" style="display:flex; align-items:center; gap:8px;"><div class="step-circle">2</div> Metode Pembayaran</div>
        <div class="step-line"></div>
        <div class="step" style="display:flex; align-items:center; gap:8px;"><div class="step-circle">3</div> Selesai</div>
    </div>

    <section class="checkout-container fade-in-up">
        
        <!-- LEFT COLUMN -->
        <div class="left-col">
            <form id="checkout-form">
                <!-- Hidden Promo Code input -->
                <input type="hidden" name="promo_code" id="hidden-promo-code" value="">
                
                <!-- Order Type Toggle (Like a pill switch) -->
                <div style="display: flex; background: #f5f5f5; border-radius: 50px; padding: 5px; margin-bottom: 25px; width: fit-content;">
                    <label id="btn-pickup" style="padding: 10px 25px; border-radius: 50px; cursor: pointer; font-weight: 600; background: white; box-shadow: 0 2px 5px rgba(0,0,0,0.1); color: var(--login-bg-maroon);">
                        <input type="radio" name="order_type" value="pickup" checked style="display:none;"> Ambil di Toko
                    </label>
                    <label id="btn-delivery" style="padding: 10px 25px; border-radius: 50px; cursor: pointer; font-weight: 600; color: #666; transition: 0.3s;">
                        <input type="radio" name="order_type" value="delivery" style="display:none;"> Kirim ke Alamat
                    </label>
                </div>

                <!-- Personal / Delivery Details -->
                <div class="form-card" id="delivery-details" style="display: none;">
                    <div class="section-title">Alamat &amp; Informasi Pengiriman</div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <div style="grid-column: span 2;">
                            <label style="display: block; font-size: 0.84em; font-weight: 700; color: #334155; margin-bottom: 6px;">Nama Penerima *</label>
                            <input type="text" name="shipping_name" value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>" placeholder="Nama Lengkap Penerima" style="width: 100%; padding: 12px; border: 1px solid #CBD5E1; border-radius: 8px; outline: none; font-family: inherit;">
                        </div>
                        <div style="grid-column: span 2;">
                            <label style="display: block; font-size: 0.84em; font-weight: 700; color: #334155; margin-bottom: 6px;">Nomor Telepon / WhatsApp *</label>
                            <input type="text" name="shipping_phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="Contoh: 081234567890" style="width: 100%; padding: 12px; border: 1px solid #CBD5E1; border-radius: 8px; outline: none; font-family: inherit;">
                        </div>
                        <div style="grid-column: span 2;">
                            <label style="display: block; font-size: 0.84em; font-weight: 700; color: #334155; margin-bottom: 6px;">Alamat Lengkap Pengiriman *</label>
                            <textarea name="shipping_address" placeholder="Nama Jalan, Nomor Rumah, RT/RW, Kelurahan, Kecamatan" rows="3" style="width: 100%; padding: 12px; border: 1px solid #CBD5E1; border-radius: 8px; outline: none; font-family: inherit; resize: none;"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                        </div>
                        <div style="grid-column: span 2;">
                            <label style="display: block; font-size: 0.84em; font-weight: 700; color: #334155; margin-bottom: 6px;">Catatan untuk Kurir (Petunjuk Patokan Alamat)</label>
                            <input type="text" name="delivery_notes" placeholder="Contoh: Pagar hitam samping pos satpam, titip di sekuriti jika tidak ada orang" style="width: 100%; padding: 12px; border: 1px solid #CBD5E1; border-radius: 8px; outline: none; font-family: inherit; font-size: 0.9em;">
                            <span style="font-size: 0.78em; color: #64748B; margin-top: 4px; display: block;">Petunjuk khusus instruksi pengantaran bagi kurir Donat Oyan.</span>
                        </div>
                    </div>
                </div>

                <!-- Payment Options -->
                <div class="form-card">
                    <div class="section-title">Pilih Metode Pembayaran</div>
                    <p style="color: #64748B; font-size: 0.85em; margin-bottom: 20px;">Transaksi terenkripsi dan terverifikasi otomatis secara aman.</p>
                    
                    <!-- QRIS / E-Wallet -->
                    <label class="payment-card active">
                        <input type="radio" name="payment" value="qris" checked>
                        <div class="payment-info">
                            <div class="payment-title">E-Wallet / QRIS</div>
                            <div class="payment-desc">GoPay, ShopeePay, DANA, OVO, LinkAja &amp; BCA QRIS</div>
                        </div>
                        <div class="payment-brand-logos">
                            <div class="payment-logo-badge" title="QRIS Standar Nasional">
                                <img src="assets/images/payments/qris.svg" alt="QRIS">
                            </div>
                            <div class="payment-logo-badge" title="GoPay">
                                <img src="assets/images/payments/gopay.svg" alt="GoPay">
                            </div>
                            <div class="payment-logo-badge" title="ShopeePay">
                                <img src="assets/images/payments/shopeepay.svg" alt="ShopeePay">
                            </div>
                            <div class="payment-logo-badge" title="DANA">
                                <img src="assets/images/payments/dana.svg" alt="DANA">
                            </div>
                        </div>
                    </label>
                    
                    <!-- Virtual Account -->
                    <label class="payment-card">
                        <input type="radio" name="payment" value="va">
                        <div class="payment-info">
                            <div class="payment-title">Virtual Account (Transfer Bank)</div>
                            <div class="payment-desc">BCA, Mandiri, BNI, BRI (Verifikasi otomatis 24 jam)</div>
                        </div>
                        <div class="payment-brand-logos">
                            <div class="payment-logo-badge" title="BCA Virtual Account">
                                <img src="assets/images/payments/bca.svg" alt="BCA">
                            </div>
                            <div class="payment-logo-badge" title="Mandiri Virtual Account">
                                <img src="assets/images/payments/mandiri.svg" alt="Mandiri">
                            </div>
                            <div class="payment-logo-badge" title="BNI Virtual Account">
                                <img src="assets/images/payments/bni.svg" alt="BNI">
                            </div>
                            <div class="payment-logo-badge" title="BRI Virtual Account">
                                <img src="assets/images/payments/bri.svg" alt="BRI">
                            </div>
                        </div>
                    </label>
                    
                    <!-- Cash / COD -->
                    <label class="payment-card">
                        <input type="radio" name="payment" value="cash">
                        <div class="payment-info">
                            <div class="payment-title" id="cash-title">Bayar di Kasir (Tunai)</div>
                            <div class="payment-desc" id="cash-desc">Bayar langsung di kasir saat mengambil pesanan donat</div>
                        </div>
                        <div class="payment-brand-logos">
                            <div class="payment-logo-badge" title="Bayar Tunai">
                                <img src="assets/images/payments/cash.svg" alt="Tunai">
                            </div>
                        </div>
                    </label>
                </div>
                
                <button type="submit" class="pay-btn" id="btn-pay">Bayar | Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></button>
                <p style="text-align: center; font-size: 12px; color: #888; margin-top: 15px;">
                    Dengan melanjutkan, Anda menyetujui <a href="terms.php" style="color: var(--hero-text-pink);">Syarat &amp; Ketentuan</a> Donat Oyan
                </p>
            </form>
        </div>

        <!-- RIGHT COLUMN -->
        <div class="right-col">
            <div class="summary-card">
                <div class="section-title" style="margin-bottom: 25px;">Keranjang Anda (<?php echo count($cart_items); ?>)</div>
                
                <div style="max-height: 250px; overflow-y: auto; margin-bottom: 20px; padding-right: 10px;">
                    <?php foreach($cart_items as $item): ?>
                    <div style="display: flex; gap: 15px; margin-bottom: 15px; background: #fff; padding: 10px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.02);">
                        <img src="<?php echo htmlspecialchars($item['image_url']); ?>" style="width: 60px; height: 60px; object-fit: cover; border-radius: 10px;">
                        <div style="flex: 1;">
                            <div style="font-weight: 600; font-size: 0.9em;"><?php echo htmlspecialchars($item['name']); ?></div>
                            <div style="color: #888; font-size: 12px; margin-top: 2px;">Qty: <?php echo $item['quantity']; ?></div>
                        </div>
                        <div style="font-weight: 700; font-size: 0.95em;">Rp <?php echo number_format($item['price'] * $item['quantity'], 0, ',', '.'); ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div style="border-top: 1px solid #ffe6f0; padding-top: 20px; margin-top: 10px;">
                    <?php if ($subtotal >= 50000): ?>
                    <div id="promo-shipping-notice" style="background: #DEF7EC; border: 1px solid #BCF0DA; color: #03543F; padding: 10px 14px; border-radius: 12px; font-size: 0.86em; font-weight: 700; margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="flex-shrink:0;"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Selamat! Pesanan Anda mendapatkan <strong>Gratis Ongkir</strong>!</span>
                    </div>
                    <?php else: ?>
                    <div style="background: #FFFBEB; border: 1px solid #FDE68A; color: #92400E; padding: 10px 14px; border-radius: 12px; font-size: 0.86em; font-weight: 600; margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                        <span>Tambah belanja <strong>Rp <?php echo number_format(50000 - $subtotal, 0, ',', '.'); ?></strong> lagi untuk <strong>Gratis Ongkir</strong>!</span>
                    </div>
                    <?php endif; ?>

                    <!-- VOUCHER / PROMO CODE INPUT -->
                    <div style="margin-bottom: 22px; background: #FAF7F2; border: 1.5px dashed #D1C2BA; border-radius: 16px; padding: 16px;">
                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 10px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--login-bg-maroon)" stroke-width="2.2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                            <span style="font-weight: 800; font-size: 0.95em; color: var(--login-bg-maroon);">Punya Kode Promo / Kupon?</span>
                        </div>
                        
                        <!-- Input and Apply Button -->
                        <div id="promo-input-container" style="display: flex; gap: 8px;">
                            <input type="text" id="input-promo-code" placeholder="Contoh: OYANHEMAT10" style="flex: 1; padding: 10px 14px; border: 1.5px solid #E2E8F0; border-radius: 10px; font-size: 0.9em; font-weight: 700; text-transform: uppercase; outline: none; background: #fff; transition: border-color 0.2s;" onfocus="this.style.borderColor='var(--login-bg-maroon)'" onblur="this.style.borderColor='#E2E8F0'">
                            <button type="button" id="btn-apply-promo" style="padding: 10px 18px; background: var(--login-bg-maroon); color: white; border: none; border-radius: 10px; font-weight: 700; font-size: 0.88em; cursor: pointer; white-space: nowrap; transition: all 0.2s;" onmouseover="this.style.opacity='0.9'" onmouseout="this.style.opacity='1'">
                                Terapkan
                            </button>
                        </div>

                        <!-- Applied Promo Badge -->
                        <div id="applied-promo-box" style="display: none; justify-content: space-between; align-items: center; background: #ECFDF5; border: 1.5px solid #A7F3D0; padding: 10px 14px; border-radius: 10px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span style="color: #059669; font-weight: 800; font-size: 1.1em;">✓</span>
                                <div>
                                    <strong id="applied-promo-code" style="color: #065F46; font-size: 0.92em; font-family: monospace;"></strong>
                                    <div id="applied-promo-desc" style="color: #047857; font-size: 0.78em; font-weight: 600;"></div>
                                </div>
                            </div>
                            <button type="button" id="btn-remove-promo" style="background: none; border: none; color: #DC2626; font-size: 0.82em; font-weight: 700; cursor: pointer; padding: 4px 8px; border-radius: 6px;" title="Batalkan Kupon">
                                ✕ Hapus
                            </button>
                        </div>

                        <!-- Promo Feedback Message -->
                        <div id="promo-message" style="display: none; font-size: 0.8em; margin-top: 8px; font-weight: 600;"></div>

                        <!-- Quick Suggest Available Promos from Admin -->
                        <?php
                        $availablePromos = $pdo->query("
                            SELECT code, discount_type, discount_value, min_spend 
                            FROM coupons 
                            WHERE is_active = 1 
                              AND (valid_until IS NULL OR valid_until >= CURDATE()) 
                              AND (quota = 0 OR used_count < quota)
                            ORDER BY min_spend ASC 
                            LIMIT 3
                        ")->fetchAll(PDO::FETCH_ASSOC);
                        if (!empty($availablePromos)):
                        ?>
                            <div style="margin-top: 12px; font-size: 0.78em; color: #786C68;">
                                <span style="font-weight: 700;">Promo Toko Hari Ini:</span>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px;">
                                    <?php foreach ($availablePromos as $ap): 
                                        $discLabel = ($ap['discount_type'] === 'percentage') ? (int)$ap['discount_value'] . '%' : 'Rp ' . number_format($ap['discount_value']/1000, 0) . 'rb';
                                    ?>
                                        <button type="button" class="btn-quick-promo" data-code="<?php echo htmlspecialchars($ap['code']); ?>" style="background: #FFFFFF; border: 1px solid #D7C4BA; border-radius: 20px; padding: 4px 10px; font-size: 0.92em; color: var(--login-bg-maroon); font-weight: 700; cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 5px;" onmouseover="this.style.background='var(--login-bg-maroon)'; this.style.color='#fff';" onmouseout="this.style.background='#fff'; this.style.color='var(--login-bg-maroon)';">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                                            <span><?php echo htmlspecialchars($ap['code']); ?> (<?php echo $discLabel; ?>)</span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="section-title" style="font-size: 1.05em;">Ringkasan Pesanan</div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 12px; color: #555; font-size: 0.95em;">
                        <span>Subtotal</span>
                        <span style="font-weight: 600;">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 15px; color: #555; font-size: 0.95em;">
                        <span>Biaya Pengiriman</span>
                        <span style="font-weight: 600;" id="summary-shipping">Gratis (Ambil di Toko)</span>
                    </div>

                    <!-- Diskon Kupon Promo Row -->
                    <div id="summary-discount-row" style="display: none; justify-content: space-between; margin-bottom: 12px; color: #059669; font-size: 0.95em; font-weight: 700;">
                        <span style="display: flex; align-items: center; gap: 6px;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                            <span>Diskon Promo (<span id="summary-promo-code"></span>)</span>
                        </span>
                        <span id="summary-discount-amount">- Rp 0</span>
                    </div>
                    
                    <div style="display: flex; justify-content: space-between; font-size: 1.3em; font-weight: 800; border-top: 1px dashed #ccc; padding-top: 15px; color: var(--login-bg-maroon);">
                        <span>Total</span>
                        <span id="summary-total">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const radioPickup = document.querySelector('input[value="pickup"]');
            const radioDelivery = document.querySelector('input[value="delivery"]');
            const btnPickup = document.getElementById('btn-pickup');
            const btnDelivery = document.getElementById('btn-delivery');
            const deliveryDetails = document.getElementById('delivery-details');
            
            const cashTitle = document.getElementById('cash-title');
            const cashDesc = document.getElementById('cash-desc');
            const summaryShipping = document.getElementById('summary-shipping');
            const summaryTotal = document.getElementById('summary-total');
            const btnPay = document.getElementById('btn-pay');
            
            const baseTotal = <?php echo (int)$subtotal; ?>;
            const isFreeShipping = (baseTotal >= 50000);
            const standardShippingFee = 10000;
            const deliveryFee = isFreeShipping ? 0 : standardShippingFee;
            
            let currentDiscount = 0;
            let currentPromoCode = '';

            const hiddenPromoCode = document.getElementById('hidden-promo-code');
            const inputPromoCode = document.getElementById('input-promo-code');
            const btnApplyPromo = document.getElementById('btn-apply-promo');
            const promoMessage = document.getElementById('promo-message');
            const appliedPromoBox = document.getElementById('applied-promo-box');
            const appliedPromoCode = document.getElementById('applied-promo-code');
            const appliedPromoDesc = document.getElementById('applied-promo-desc');
            const btnRemovePromo = document.getElementById('btn-remove-promo');
            const promoInputContainer = document.getElementById('promo-input-container');
            const summaryDiscountRow = document.getElementById('summary-discount-row');
            const summaryPromoCode = document.getElementById('summary-promo-code');
            const summaryDiscountAmount = document.getElementById('summary-discount-amount');

            function formatRupiah(num) {
                return 'Rp ' + Math.max(0, num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
            }

            function calculateGrandTotal() {
                let shipCost = 0;
                if (radioDelivery.checked) {
                    shipCost = isFreeShipping ? 0 : standardShippingFee;
                }
                const grandTotal = Math.max(0, baseTotal + shipCost - currentDiscount);
                
                summaryTotal.innerText = formatRupiah(grandTotal);
                btnPay.innerText = 'Bayar | ' + formatRupiah(grandTotal);

                if (currentDiscount > 0) {
                    summaryDiscountRow.style.display = 'flex';
                    summaryPromoCode.innerText = currentPromoCode;
                    summaryDiscountAmount.innerText = '- ' + formatRupiah(currentDiscount);
                } else {
                    summaryDiscountRow.style.display = 'none';
                }
            }

            function updateOrderType() {
                if (radioDelivery.checked) {
                    btnDelivery.style.background = 'white';
                    btnDelivery.style.boxShadow = '0 2px 5px rgba(0,0,0,0.1)';
                    btnDelivery.style.color = 'var(--login-bg-maroon)';
                    
                    btnPickup.style.background = 'transparent';
                    btnPickup.style.boxShadow = 'none';
                    btnPickup.style.color = '#666';
                    
                    deliveryDetails.style.display = 'block';
                    cashTitle.innerText = 'Bayar di Tempat (COD)';
                    cashDesc.innerText = 'Bayar tunai kepada kurir saat pesanan tiba di alamat tujuan';
                    
                    if (isFreeShipping) {
                        summaryShipping.innerHTML = '<span style="text-decoration: line-through; color: #999; font-size: 0.9em; margin-right: 6px;">Rp 10.000</span><span style="color: #10B981; font-weight: 700;">Gratis</span>';
                    } else {
                        summaryShipping.innerText = formatRupiah(deliveryFee);
                    }
                } else {
                    btnPickup.style.background = 'white';
                    btnPickup.style.boxShadow = '0 2px 5px rgba(0,0,0,0.1)';
                    btnPickup.style.color = 'var(--login-bg-maroon)';
                    
                    btnDelivery.style.background = 'transparent';
                    btnDelivery.style.boxShadow = 'none';
                    btnDelivery.style.color = '#666';
                    
                    deliveryDetails.style.display = 'none';
                    cashTitle.innerText = 'Bayar di Kasir (Tunai)';
                    cashDesc.innerText = 'Bayar langsung di kasir saat mengambil pesanan di gerai toko';
                    
                    summaryShipping.innerText = 'Gratis (Ambil di Toko)';
                }
                calculateGrandTotal();
            }

            function showPromoMsg(msg, type) {
                promoMessage.style.display = 'block';
                promoMessage.innerText = msg;
                if (type === 'success') {
                    promoMessage.style.color = '#059669';
                } else {
                    promoMessage.style.color = '#DC2626';
                }
            }

            function applyPromo(code) {
                if (!code) {
                    showPromoMsg('Silakan ketikkan kode kupon promo.', 'error');
                    return;
                }

                btnApplyPromo.disabled = true;
                btnApplyPromo.innerText = 'Memeriksa...';

                fetch('api-check-promo.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'check_coupon',
                        code: code,
                        subtotal: baseTotal
                    })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        currentDiscount = parseFloat(data.discount_amount);
                        currentPromoCode = data.code;
                        hiddenPromoCode.value = data.code;

                        appliedPromoCode.innerText = data.code;
                        appliedPromoDesc.innerText = data.discount_label + ' (Hemat ' + data.formatted_discount + ')';
                        appliedPromoBox.style.display = 'flex';
                        promoInputContainer.style.display = 'none';

                        showPromoMsg(data.message, 'success');
                        calculateGrandTotal();
                    } else {
                        showPromoMsg(data.message, 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    showPromoMsg('Terjadi gangguan jaringan saat memvalidasi promo.', 'error');
                })
                .finally(() => {
                    btnApplyPromo.disabled = false;
                    btnApplyPromo.innerText = 'Terapkan';
                });
            }

            function removePromo() {
                currentDiscount = 0;
                currentPromoCode = '';
                hiddenPromoCode.value = '';
                inputPromoCode.value = '';

                appliedPromoBox.style.display = 'none';
                promoInputContainer.style.display = 'flex';
                promoMessage.style.display = 'none';

                calculateGrandTotal();
            }

            if (btnApplyPromo) {
                btnApplyPromo.addEventListener('click', () => {
                    applyPromo(inputPromoCode.value.trim());
                });
            }

            if (inputPromoCode) {
                inputPromoCode.addEventListener('keypress', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        applyPromo(inputPromoCode.value.trim());
                    }
                });
            }

            if (btnRemovePromo) {
                btnRemovePromo.addEventListener('click', removePromo);
            }

            document.querySelectorAll('.btn-quick-promo').forEach(btn => {
                btn.addEventListener('click', function() {
                    const code = this.getAttribute('data-code');
                    if (inputPromoCode) inputPromoCode.value = code;
                    applyPromo(code);
                });
            });
            
            radioPickup.addEventListener('change', updateOrderType);
            radioDelivery.addEventListener('change', updateOrderType);
            
            // Payment method styling
            const paymentRadios = document.querySelectorAll('input[name="payment"]');
            paymentRadios.forEach(radio => {
                radio.addEventListener('change', (e) => {
                    document.querySelectorAll('.payment-card').forEach(card => {
                        card.classList.remove('active');
                    });
                    e.target.closest('.payment-card').classList.add('active');
                });
            });
            
            updateOrderType();
            
            // Form Submission & Midtrans Integration
            const checkoutForm = document.getElementById('checkout-form');
            checkoutForm.addEventListener('submit', function(e) {
                e.preventDefault();
                
                // Show loading state on button
                const originalText = btnPay.innerText;
                btnPay.innerText = 'Memproses Pesanan...';
                btnPay.disabled = true;
                
                const formData = new FormData(this);
                
                fetch('process_checkout.php', {
                    method: 'POST',
                    body: formData
                })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        if (data.payment_type === 'cash') {
                            // Langsung alihkan tanpa alert
                            window.location.href = 'account.php';
                        } else if (data.token) {
                            // Function to sync payment status to backend before redirecting
                            function syncPaymentStatusAndRedirect(result, fallbackStatus) {
                                const payload = {
                                    order_id: (result && result.order_id) ? result.order_id : (data.midtrans_order_id || ('ORD-' + data.order_id)),
                                    transaction_status: (result && result.transaction_status) ? result.transaction_status : fallbackStatus
                                };
                                fetch('update_midtrans_status.php', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify(payload)
                                })
                                .finally(() => {
                                    window.location.href = 'account.php';
                                });
                            }

                            // Launch Midtrans SNAP Popup
                            snap.pay(data.token, {
                                onSuccess: function(result){
                                    syncPaymentStatusAndRedirect(result, 'settlement');
                                },
                                onPending: function(result){
                                    syncPaymentStatusAndRedirect(result, 'pending');
                                },
                                onError: function(result){
                                    if (result && (result.order_id || data.midtrans_order_id)) {
                                        fetch('update_midtrans_status.php', {
                                            method: 'POST',
                                            headers: { 'Content-Type': 'application/json' },
                                            body: JSON.stringify({
                                                order_id: (result && result.order_id) ? result.order_id : data.midtrans_order_id,
                                                transaction_status: (result && result.transaction_status) ? result.transaction_status : 'cancel'
                                            })
                                        }).finally(() => {
                                            btnPay.innerText = originalText;
                                            btnPay.disabled = false;
                                        });
                                    } else {
                                        btnPay.innerText = originalText;
                                        btnPay.disabled = false;
                                    }
                                },
                                onClose: function(){
                                    btnPay.innerText = originalText;
                                    btnPay.disabled = false;
                                }
                            });
                        }
                    } else {
                        showDoyanToast(data.message || 'Gagal memproses pesanan', 'error');
                        btnPay.innerText = originalText;
                        btnPay.disabled = false;
                    }
                })
                .catch(err => {
                    console.error(err);
                    showDoyanToast('Terjadi gangguan jaringan saat memproses pesanan.', 'error');
                    btnPay.innerText = originalText;
                    btnPay.disabled = false;
                });
            });
        });
    </script>
<?php require_once 'includes/footer.php'; ?>
