<?php 
require_once 'includes/header.php'; 

// Fetch top featured products from database
$featured_products = [];
try {
    $featStmt = $pdo->query("SELECT p.*, c.name as cat_name FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.id ASC LIMIT 4");
    $featured_products = $featStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $featured_products = [];
}
?>

    <!-- Hero Section -->
    <header class="hero-section">
        <div class="hero-content fade-in-left visible">
            <div class="hero-badge-pill">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 16 14"></polyline>
                </svg>
                <span>Dipanggang &amp; Digoreng Segar Setiap Subuh</span>
            </div>
            <h1 class="hero-title">Hari Lebih Manis<br>Bersama Donat Oyan</h1>
            <p style="font-size: 1.18em; color: #5D5457; margin-bottom: 35px; max-width: 540px; line-height: 1.8;">
                Tekstur super empuk, topping artisan melimpah, dan aroma mentega istimewa yang siap menghadirkan senyuman di setiap gigitan hangat Anda.
            </p>
            <div style="display: flex; gap: 15px; flex-wrap: wrap; align-items: center;">
                <a href="catalog.php" class="btn btn-yellow" style="padding: 14px 34px; font-size: 1.05em;">
                    <span>Lihat Menu Donat</span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                </a>
                <a href="about.php" class="btn btn-outline-pink" style="padding: 13px 28px;">
                    <span>Kisah Kami</span>
                </a>
            </div>
        </div>

        <div class="hero-image-area float-animation">
            <div class="hero-image-wrapper">
                <img src="https://images.unsplash.com/photo-1551024601-bec78aea704b?q=80&w=800&auto=format&fit=crop" alt="Aneka Donat Spesial Donat Oyan">
                
                <!-- Social Proof Floating Pill -->
                <div class="hero-floating-card">
                    <div style="width: 44px; height: 44px; border-radius: 50%; background: #FFF0F5; display: flex; align-items: center; justify-content: center; color: var(--login-bg-maroon);">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor">
                            <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                        </svg>
                    </div>
                    <div>
                        <div style="font-weight: 800; font-size: 0.98em; color: var(--text-dark);">Rating 4.9 / 5.0</div>
                        <div style="font-size: 0.82em; color: #718096;">Lebih dari 2.500+ pelanggan puas</div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- Value Propositions / Trust Pillars -->
    <section style="padding: 40px 8%; background: #FFFFFF; border-top: 1px solid rgba(109, 33, 79, 0.06); border-bottom: 1px solid rgba(109, 33, 79, 0.06);">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 30px;">
            <div style="display: flex; align-items: center; gap: 16px;">
                <div style="width: 52px; height: 52px; border-radius: 14px; background: #FFF0F5; display: flex; align-items: center; justify-content: center; color: var(--login-bg-maroon); flex-shrink: 0;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                </div>
                <div>
                    <h4 style="font-size: 1em; color: var(--login-bg-maroon); margin-bottom: 3px;">100% Halal &amp; Alami</h4>
                    <p style="font-size: 0.85em; color: #64748B;">Bahan bermutu tinggi tanpa zat kimia berbahaya.</p>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 16px;">
                <div style="width: 52px; height: 52px; border-radius: 14px; background: #FEF3C7; display: flex; align-items: center; justify-content: center; color: #B45309; flex-shrink: 0;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                </div>
                <div>
                    <h4 style="font-size: 1em; color: var(--login-bg-maroon); margin-bottom: 3px;">Dipanggang Subuh</h4>
                    <p style="font-size: 0.85em; color: #64748B;">Selalu segar setiap hari langsung dari oven &amp; wajan.</p>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 16px;">
                <div style="width: 52px; height: 52px; border-radius: 14px; background: #DEF7EC; display: flex; align-items: center; justify-content: center; color: #03543F; flex-shrink: 0;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                </div>
                <div>
                    <h4 style="font-size: 1em; color: var(--login-bg-maroon); margin-bottom: 3px;">Gratis Ongkir &ge; 50k</h4>
                    <p style="font-size: 0.85em; color: #64748B;">Pengiriman kilat &amp; higienis sampai ke tangan Anda.</p>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 16px;">
                <div style="width: 52px; height: 52px; border-radius: 14px; background: #E0E7FF; display: flex; align-items: center; justify-content: center; color: #3730A3; flex-shrink: 0;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                </div>
                <div>
                    <h4 style="font-size: 1em; color: var(--login-bg-maroon); margin-bottom: 3px;">Dibuat Sepenuh Cinta</h4>
                    <p style="font-size: 0.85em; color: #64748B;">Resep istimewa dengan tekstur empuk yang tahan lama.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Best Sellers Section -->
    <section class="best-sellers">
        <div class="fade-in-up">
            <h2>Menu Paling Laris &amp; Favorit</h2>
            <p class="section-subtitle">Varian pilihan pelanggan setia Donat Oyan yang paling sering dipesan setiap harinya.</p>
        </div>

        <div class="product-grid">
            <?php if (!empty($featured_products)): ?>
                <?php foreach($featured_products as $index => $item): ?>
                <?php 
                    $catLabel = $item['cat_name'] ?? 'Donat';
                    if ($catLabel === 'Donuts') $catLabel = 'Donat';
                    elseif ($catLabel === 'Drinks') $catLabel = 'Minuman';
                    elseif ($catLabel === 'Boxes') $catLabel = 'Paket Box';
                ?>
                <div class="product-card fade-in-up" style="transition-delay: 0.<?php echo ($index+1)*2; ?>s;">
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                            <span style="font-size: 11px; font-weight: 700; color: var(--login-bg-maroon); background: #FFF0F5; padding: 4px 10px; border-radius: 50px; text-transform: uppercase;">
                                <?php echo htmlspecialchars($catLabel); ?>
                            </span>
                            <span style="font-size: 12px; color: #D97706; font-weight: 700; display: inline-flex; align-items: center; gap: 3px;">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="#D97706"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                                4.9
                            </span>
                        </div>
                        <img src="<?php echo htmlspecialchars($item['image_url']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" style="border-radius: 50%; width: 160px; height: 160px; object-fit: cover; display:block; margin: 0 auto 16px; box-shadow: 0 8px 20px rgba(0,0,0,0.06);">
                        <h3 style="font-size: 1.15em; color: var(--text-dark); margin-bottom: 6px;"><?php echo htmlspecialchars($item['name']); ?></h3>
                        <div style="font-weight: 800; font-size: 1.25em; color: var(--login-bg-maroon); margin-bottom: 18px;">
                            Rp <?php echo number_format($item['price'], 0, ',', '.'); ?>
                        </div>
                    </div>
                    <a href="catalog.php" class="btn btn-yellow" style="width: 100%; border-radius: 12px; font-size: 0.95em;">
                        <span>Pesan Donat</span>
                    </a>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <!-- Fallback Cards if DB empty -->
                <div class="product-card fade-in-up">
                    <div>
                        <img src="https://plus.unsplash.com/premium_photo-1672846027103-a50797886f99?q=80&w=500&auto=format&fit=crop" alt="Chocolate Hazelnut" style="border-radius:50%; width: 160px; height: 160px; object-fit: cover; display:block; margin: 0 auto 15px;">
                        <h3>Chocolate Hazelnut</h3>
                        <div style="color: #D97706; font-weight: 700; margin-bottom: 6px;">★ 4.9</div>
                        <div style="font-weight: 800; font-size: 1.25em; color: var(--login-bg-maroon); margin-bottom: 15px;">Rp 5.000</div>
                    </div>
                    <a href="catalog.php" class="btn btn-yellow" style="width: 100%; border-radius: 12px;">Pesan Donat</a>
                </div>
            <?php endif; ?>
        </div>

        <div style="margin-top: 50px;">
            <a href="catalog.php" class="btn btn-capsule" style="padding: 14px 38px; font-size: 1.05em;">
                <span>Lihat Seluruh Menu (<?php echo count($featured_products); ?>+)</span>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
            </a>
        </div>
    </section>

    <!-- Custom Box Highlight Banner -->
    <section style="padding: 70px 8%; background: #FFFFFF;">
        <div style="background: linear-gradient(135deg, #FFF0F5 0%, #FDE2EC 100%); border-radius: 28px; padding: 50px 60px; display: flex; align-items: center; justify-content: space-between; gap: 40px; flex-wrap: wrap; border: 1px solid rgba(109, 33, 79, 0.1); box-shadow: 0 20px 45px rgba(109, 33, 79, 0.08);">
            <div style="flex: 1.2; min-width: 300px;">
                <span style="background: var(--login-bg-maroon); color: white; padding: 5px 14px; border-radius: 50px; font-size: 0.85em; font-weight: 700; text-transform: uppercase;">Paket Spesial Box</span>
                <h3 style="font-size: 2.3em; font-weight: 800; color: var(--login-bg-maroon); margin: 16px 0 14px; letter-spacing: -0.5px;">Bebas Pilih Rasa, Cocok untuk Hadiah &amp; Acara</h3>
                <p style="font-size: 1.05em; color: #5D5457; line-height: 1.7; margin-bottom: 25px;">
                    Dapatkan harga lebih hemat dengan kemasan gift box premium berpita elegan. Sangat pas untuk kado ulang tahun, arisan keluarga, maupun meeting kantor.
                </p>
                <div style="display: flex; gap: 20px; margin-bottom: 30px; flex-wrap: wrap;">
                    <div style="display: flex; align-items: center; gap: 8px; font-weight: 600; color: #374151; font-size: 0.95em;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Box Eksklusif Donat Oyan</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px; font-weight: 600; color: #374151; font-size: 0.95em;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <span>Gratis Kartu Ucapan Cantik</span>
                    </div>
                </div>
                <a href="catalog.php" class="btn btn-capsule" style="padding: 13px 32px;">Pesan Paket Box Sekarang</a>
            </div>
            <div style="flex: 0.8; min-width: 260px; text-align: center;">
                <img src="https://images.unsplash.com/photo-1514517521153-1be72277b32f?q=80&w=500&auto=format&fit=crop" alt="Paket Box Donat Oyan" style="width: 100%; max-width: 320px; border-radius: 20px; box-shadow: 0 15px 35px rgba(109, 33, 79, 0.15); border: 4px solid #FFFFFF;">
            </div>
        </div>
    </section>

    <!-- Social Showcase Gallery -->
    <section class="social-media">
        <h2>Keseruan di Instagram</h2>
        <p style="color: #64748B; font-size: 1.05em;">Tagar <strong>#HariManisDonatOyan</strong> untuk kesempatan di-repost!</p>
        <div class="social-gallery">
            <img src="https://images.unsplash.com/photo-1551024601-bec78aea704b?q=80&w=400&auto=format&fit=crop" alt="Donat Oyan Moment 1">
            <img src="https://images.unsplash.com/photo-1609873539763-7392929b4c9f?q=80&w=400&auto=format&fit=crop" alt="Donat Oyan Moment 2">
            <img src="https://images.unsplash.com/photo-1741615312645-6111cdab142e?q=80&w=400&auto=format&fit=crop" alt="Donat Oyan Moment 3">
            <img src="https://plus.unsplash.com/premium_photo-1672846027103-a50797886f99?q=80&w=400&auto=format&fit=crop" alt="Donat Oyan Moment 4">
        </div>
    </section>

<?php require_once 'includes/footer.php'; ?>
