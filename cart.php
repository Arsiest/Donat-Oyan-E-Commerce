<?php 
require_once 'includes/header.php'; 

if(!isset($_SESSION['user_id'])) {
    // If not logged in, force login to view cart
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("
    SELECT c.id as cart_id, c.quantity, p.name, p.price, p.image_url 
    FROM cart c 
    JOIN products p ON c.product_id = p.id 
    WHERE c.user_id = ?
");
$stmt->execute([$user_id]);
$cart_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$subtotal = 0;
?>
    <section style="padding: 50px 8%; min-height: 65vh;" class="fade-in-up">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px;">
            <div>
                <h1 style="font-size: 2.2em; color: var(--login-bg-maroon); font-weight: 800; letter-spacing: -0.5px;">Keranjang Belanja</h1>
                <p style="color: #64748B; font-size: 0.95em; margin-top: 4px;">Periksa kembali pesanan donat dan minuman favorit Anda sebelum melanjutkan pembayaran.</p>
            </div>
            <a href="catalog.php" class="btn btn-outline-pink" style="padding: 10px 22px; font-size: 0.9em;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                <span>Tambah Menu Lain</span>
            </a>
        </div>
        
        <?php if(empty($cart_items)): ?>
            <div style="background: #FFFFFF; padding: 70px 30px; text-align: center; border-radius: 24px; box-shadow: var(--shadow-sm); border: 1px solid rgba(109, 33, 79, 0.08); max-width: 580px; margin: 40px auto;">
                <div style="width: 80px; height: 80px; border-radius: 50%; background: #FFF0F5; color: var(--login-bg-maroon); display: flex; align-items: center; justify-content: center; margin: 0 auto 20px;">
                    <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="9" cy="21" r="1"></circle>
                        <circle cx="20" cy="21" r="1"></circle>
                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                    </svg>
                </div>
                <h3 style="color: var(--login-bg-maroon); font-size: 1.5em; font-weight: 800; margin-bottom: 8px;">Keranjang Anda Masih Kosong</h3>
                <p style="color: #64748B; margin-bottom: 28px; font-size: 1em; line-height: 1.6;">Yuk, temukan varian donat empuk, aneka minuman segar, atau paket box lezat sekarang juga!</p>
                <a href="catalog.php" class="btn btn-capsule" style="padding: 14px 36px; font-size: 1.05em;">
                    <span>Pilih Menu Sekarang</span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                </a>
            </div>
        <?php else: ?>
        
        <?php 
            foreach($cart_items as $item) {
                $subtotal += ($item['price'] * $item['quantity']);
            }
            $freeThreshold = 50000;
            $percent = min(100, round(($subtotal / $freeThreshold) * 100));
        ?>

        <!-- Free Shipping Progress Tracker -->
        <div style="background: #FFFFFF; padding: 20px 24px; border-radius: 18px; border: 1px solid rgba(109, 33, 79, 0.08); box-shadow: var(--shadow-sm); margin-bottom: 25px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; font-size: 0.95em;">
                <div style="display: flex; align-items: center; gap: 8px; font-weight: 700; color: <?php echo $subtotal >= $freeThreshold ? '#059669' : 'var(--login-bg-maroon)'; ?>;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                    <span>
                        <?php if ($subtotal >= $freeThreshold): ?>
                            Selamat! Anda memenuhi syarat <strong>Gratis Ongkir</strong> untuk pesanan ini.
                        <?php else: ?>
                            Tambah belanja <strong>Rp <?php echo number_format($freeThreshold - $subtotal, 0, ',', '.'); ?></strong> lagi untuk dapat <strong>Gratis Ongkir</strong>!
                        <?php endif; ?>
                    </span>
                </div>
                <span style="font-weight: 800; color: <?php echo $subtotal >= $freeThreshold ? '#059669' : 'var(--login-bg-maroon)'; ?>;"><?php echo $percent; ?>%</span>
            </div>
            <div style="width: 100%; height: 8px; background: #F1F5F9; border-radius: 10px; overflow: hidden;">
                <div style="width: <?php echo $percent; ?>%; height: 100%; background: <?php echo $subtotal >= $freeThreshold ? 'linear-gradient(90deg, #10B981, #059669)' : 'linear-gradient(90deg, var(--login-shape-pink), var(--login-bg-maroon))'; ?>; border-radius: 10px; transition: width 0.5s ease;"></div>
            </div>
        </div>

        <!-- Cart Items Table Container -->
        <div style="background: #FFFFFF; border-radius: 20px; box-shadow: var(--shadow-sm); border: 1px solid rgba(109, 33, 79, 0.08); overflow: hidden;">
            <table style="width: 100%; border-collapse: collapse; text-align: left;">
                <thead style="background: #FFF0F5; color: var(--login-bg-maroon); font-size: 0.9em; text-transform: uppercase; letter-spacing: 0.5px;">
                    <tr>
                        <th style="padding: 18px 24px;">Menu Donat</th>
                        <th style="padding: 18px 20px; text-align: center;">Harga Satuan</th>
                        <th style="padding: 18px 20px; text-align: center;">Jumlah</th>
                        <th style="padding: 18px 20px; text-align: right;">Subtotal</th>
                        <th style="padding: 18px 24px; text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($cart_items as $item): 
                        $itemTotal = $item['price'] * $item['quantity'];
                    ?>
                    <tr style="border-bottom: 1px solid #F1F5F9; transition: background 0.2s;" onmouseover="this.style.background='#FDFBF9'" onmouseout="this.style.background='transparent'">
                        <td style="padding: 18px 24px; display: flex; align-items: center; gap: 16px;">
                            <img src="<?php echo htmlspecialchars($item['image_url']); ?>" style="width: 65px; height: 65px; object-fit: cover; border-radius: 12px; box-shadow: 0 4px 10px rgba(0,0,0,0.06);">
                            <div>
                                <span style="font-weight: 700; font-size: 1.05em; color: var(--text-dark); display: block;"><?php echo htmlspecialchars($item['name']); ?></span>
                                <span style="font-size: 0.85em; color: #94A3B8;">Freshly Baked</span>
                            </div>
                        </td>
                        <td style="padding: 18px 20px; text-align: center; font-size: 1em; color: #4A5568; font-weight: 600;">
                            Rp <?php echo number_format($item['price'], 0, ',', '.'); ?>
                        </td>
                        <td style="padding: 18px 20px; text-align: center;">
                            <form action="cart_action.php" method="POST" style="display: inline-flex; align-items: center; gap: 6px; background: #FAF6F0; border: 1px solid #E2E8F0; border-radius: 50px; padding: 4px 8px;">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="cart_id" value="<?php echo $item['cart_id']; ?>">
                                <button type="button" onclick="const input = this.parentNode.querySelector('input[type=number]'); if(input.value > 1) { input.value--; this.parentNode.submit(); }" style="width: 26px; height: 26px; border-radius: 50%; border: none; background: #FFFFFF; font-weight: 800; cursor: pointer; color: #4A5568;">-</button>
                                <input type="number" name="qty" value="<?php echo $item['quantity']; ?>" min="1" onchange="this.form.submit()" style="width: 40px; padding: 2px; text-align: center; border: none; background: transparent; font-weight: 800; font-size: 1em; outline: none; color: #2D3748;">
                                <button type="button" onclick="const input = this.parentNode.querySelector('input[type=number]'); input.value++; this.parentNode.submit();" style="width: 26px; height: 26px; border-radius: 50%; border: none; background: #FFFFFF; font-weight: 800; cursor: pointer; color: #4A5568;">+</button>
                            </form>
                        </td>
                        <td style="padding: 18px 20px; text-align: right; font-weight: 800; font-size: 1.1em; color: var(--login-bg-maroon);">
                            Rp <?php echo number_format($itemTotal, 0, ',', '.'); ?>
                        </td>
                        <td style="padding: 18px 24px; text-align: center;">
                            <form action="cart_action.php" method="POST" onsubmit="return confirm('Hapus donat ini dari keranjang?');">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="cart_id" value="<?php echo $item['cart_id']; ?>">
                                <button type="submit" style="background: #FFF1F2; color: #E11D48; border: 1px solid #FECDD3; padding: 8px 12px; border-radius: 10px; cursor: pointer; font-weight: 600; font-size: 0.85em; display: inline-flex; align-items: center; gap: 4px; transition: all 0.2s;" onmouseover="this.style.background='#FFE4E6'" onmouseout="this.style.background='#FFF1F2'" title="Hapus item">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                    <span>Hapus</span>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Summary Box -->
        <div style="margin-top: 35px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 30px;">
            <a href="catalog.php" class="btn btn-outline-pink" style="padding: 12px 26px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"></polyline></svg>
                <span>Lanjut Pilih Menu</span>
            </a>
            
            <div style="background: #FFFFFF; padding: 30px; border-radius: 20px; box-shadow: var(--shadow-sm); border: 1px solid rgba(109, 33, 79, 0.08); width: 100%; max-width: 420px;">
                <h3 style="font-size: 1.25em; color: var(--login-bg-maroon); font-weight: 800; margin-bottom: 20px; border-bottom: 1px solid #F1F5F9; padding-bottom: 12px;">Ringkasan Belanja</h3>
                
                <div style="display: flex; justify-content: space-between; color: #64748B; margin-bottom: 12px; font-size: 0.98em;">
                    <span>Total Belanja Menu</span>
                    <span style="font-weight: 700; color: #2D3748;">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                </div>
                
                <div style="display: flex; justify-content: space-between; color: #64748B; margin-bottom: 16px; font-size: 0.98em;">
                    <span>Status Pengiriman</span>
                    <span style="font-weight: 700; color: <?php echo $subtotal >= $freeThreshold ? '#059669' : '#D97706'; ?>;">
                        <?php echo $subtotal >= $freeThreshold ? 'Gratis Ongkir' : 'Dihitung saat checkout'; ?>
                    </span>
                </div>
                
                <div style="display: flex; justify-content: space-between; border-top: 1.5px dashed #CBD5E1; padding-top: 18px; margin-top: 10px; font-size: 1.35em; font-weight: 900; color: var(--login-bg-maroon);">
                    <span>Total</span>
                    <span>Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                </div>
                
                <a href="checkout.php" class="btn btn-capsule" style="width: 100%; margin-top: 24px; padding: 15px; font-size: 1.05em; display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                    <span>Lanjut ke Pembayaran</span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                </a>
            </div>
        </div>
        <?php endif; ?>
    </section>
<?php require_once 'includes/footer.php'; ?>
