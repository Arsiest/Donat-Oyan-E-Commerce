<?php 
require_once 'includes/header.php'; 

// Fetch all products from database
$stmt = $pdo->query("SELECT p.*, c.name as cat_name FROM products p JOIN categories c ON p.category_id = c.id");
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$wishlist_ids = [];
if (isset($_SESSION['user_id'])) {
    $w_stmt = $pdo->prepare("SELECT product_id FROM wishlist WHERE user_id = ?");
    $w_stmt->execute([$_SESSION['user_id']]);
    $wishlist_ids = $w_stmt->fetchAll(PDO::FETCH_COLUMN);
}
?>
    <!-- Catalog Header Banner -->
    <header class="catalog-header-banner fade-in-up">
        <div style="display: inline-flex; align-items: center; gap: 8px; background: rgba(255, 255, 255, 0.8); color: var(--login-bg-maroon); padding: 6px 18px; border-radius: 50px; font-size: 0.85em; font-weight: 700; margin-bottom: 14px; border: 1px solid rgba(109, 33, 79, 0.15);">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span>Selalu Hangat &amp; Tersedia Setiap Hari</span>
        </div>
        <h1 style="font-size: 2.6em; margin-bottom: 10px; color: var(--login-bg-maroon); letter-spacing: -0.5px; font-weight: 800;">Pilihan Menu Donat Oyan</h1>
        <p style="font-size: 1.1em; color: #5D5457; max-width: 620px; margin: 0 auto 30px; line-height: 1.6;">Donat empuk bertabur cinta, minuman segar berenergi, serta paket box istimewa untuk lengkapi setiap momen kebersamaan Anda.</p>
        
        <!-- Search Bar -->
        <div style="max-width: 580px; margin: 0 auto 25px; display: flex; gap: 10px;">
            <div style="position: relative; width: 100%;">
                <span style="position: absolute; left: 20px; top: 15px; color: #94A3B8; display: flex; align-items: center;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                </span>
                <input type="text" id="search-input" placeholder="Cari varian donat, minuman segar, atau paket box..." style="width: 100%; padding: 14px 20px 14px 50px; border: 1.5px solid rgba(109, 33, 79, 0.15); border-radius: 50px; font-size: 1em; outline: none; background: #FFFFFF; box-shadow: 0 6px 20px rgba(0,0,0,0.06); color: #333; font-family: inherit; transition: border-color 0.25s, box-shadow 0.25s;">
            </div>
        </div>

        <!-- Filter Category Pills -->
        <div style="display: flex; justify-content: center; gap: 12px; flex-wrap: wrap;" id="category-filters">
            <button class="filter-btn active" data-filter="all">Semua Menu</button>
            <button class="filter-btn" data-filter="Donuts">Donat</button>
            <button class="filter-btn" data-filter="Drinks">Minuman</button>
            <button class="filter-btn" data-filter="Boxes">Paket Box</button>
        </div>
    </header>

    <!-- UNIFIED PRODUCTS GRID -->
    <main class="catalog-grid" id="main-catalog-grid">
        <?php foreach($products as $index => $item): ?>
        <?php 
            $catLabel = $item['cat_name'];
            if ($catLabel === 'Donuts') $catLabel = 'Donat';
            elseif ($catLabel === 'Drinks') $catLabel = 'Minuman';
            elseif ($catLabel === 'Boxes') $catLabel = 'Paket Box';
            $isWish = in_array($item['id'], $wishlist_ids);
        ?>
        <div class="catalog-card fade-in-up product-item" data-category="<?php echo htmlspecialchars($item['cat_name']); ?>" data-name="<?php echo strtolower(htmlspecialchars($item['name'])); ?>" style="transition-delay: 0.<?php echo ($index%4)+1; ?>s;">
            <div class="card-default-view" style="position: relative;">
                
                <!-- Wishlist Button with SVG -->
                <button class="btn-wishlist" data-id="<?php echo $item['id']; ?>" style="position: absolute; top: 12px; right: 12px; background: #FFFFFF; border: 1px solid rgba(109, 33, 79, 0.1); border-radius: 50%; width: 38px; height: 38px; cursor: pointer; box-shadow: 0 4px 12px rgba(0,0,0,0.08); display: flex; align-items: center; justify-content: center; z-index: 10; transition: all 0.2s ease;" title="Simpan ke Favorit">
                    <?php if ($isWish): ?>
                        <svg class="heart-icon" width="18" height="18" viewBox="0 0 24 24" fill="#E11D48" stroke="#E11D48" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                    <?php else: ?>
                        <svg class="heart-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#94A3B8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                    <?php endif; ?>
                </button>

                <img src="<?php echo htmlspecialchars($item['image_url']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" style="<?php echo $item['cat_name'] == 'Boxes' ? 'border-radius: 16px;' : ''; ?>">
                <div class="card-footer">
                    <div>
                        <h3 style="font-size: 1.15em; font-weight: 700; color: var(--text-dark); margin-bottom: 6px;"><?php echo htmlspecialchars($item['name']); ?></h3>
                        <span style="font-size: 11px; background: #FFF0F5; color: var(--login-bg-maroon); padding: 4px 10px; border-radius: 50px; font-weight: 700; text-transform: uppercase;"><?php echo htmlspecialchars($catLabel); ?></span>
                    </div>
                    <div style="text-align: right;">
                        <div style="font-weight: 800; font-size: 1.25em; color: var(--login-bg-maroon); margin-bottom: 8px;">Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></div>
                        <button class="btn-add-plus" title="Pesan Donat Ini">+</button>
                    </div>
                </div>
            </div>
            
            <!-- Sliding Active View for Quantity & Add to Cart -->
            <div class="card-active-view">
                <button type="button" class="btn-close-card" onclick="this.closest('.catalog-card').classList.remove('active')" style="position: absolute; top: 14px; right: 14px; background: #FFFFFF; border: 1px solid #EDF2F7; border-radius: 50%; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; cursor: pointer; color: #64748B;" title="Tutup">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
                <h3 style="margin-bottom: 10px; font-size: 1.25em; color: var(--login-bg-maroon); font-weight: 800;"><?php echo htmlspecialchars($item['name']); ?></h3>
                <p style="font-size: 13.5px; color: #64748B; margin-bottom: 22px; line-height: 1.6; max-height: 90px; overflow-y: auto;"><?php echo htmlspecialchars($item['description']); ?></p>
                
                <form action="cart_action.php" method="POST" class="cart-form" style="width: 100%;">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="is_ajax" value="1">
                    <input type="hidden" name="product_id" value="<?php echo $item['id']; ?>">
                    
                    <div style="background: #FFFFFF; border: 1.5px solid #F3E5EB; border-radius: 16px; padding: 12px; box-shadow: 0 4px 15px rgba(109, 33, 79, 0.08);">
                        <div style="display: flex; align-items: center; justify-content: center; gap: 12px; margin-bottom: 12px;">
                            <button type="button" onclick="const input = this.parentNode.querySelector('input'); if(input.value > 1) input.value--;" style="width: 34px; height: 34px; border-radius: 50%; border: 1px solid #E2E8F0; background: #FAF6F0; font-weight: 800; cursor: pointer; font-size: 18px; color: #4A5568;">-</button>
                            <input type="number" name="qty" value="1" min="1" style="width: 50px; padding: 6px; border: none; text-align: center; font-weight: 800; font-size: 1.15em; outline: none; color: #2D3748; background: transparent;">
                            <button type="button" onclick="const input = this.parentNode.querySelector('input'); input.value++;" style="width: 34px; height: 34px; border-radius: 50%; border: 1px solid #E2E8F0; background: #FAF6F0; font-weight: 800; cursor: pointer; font-size: 18px; color: #4A5568;">+</button>
                        </div>
                        <button type="submit" class="btn btn-capsule" style="width: 100%; padding: 11px; font-size: 0.95em; display: flex; align-items: center; justify-content: center; gap: 8px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                            <span>+ Masuk Keranjang</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
        
        <!-- Empty state message -->
        <div id="no-results" style="display: none; grid-column: 1 / -1; text-align: center; padding: 60px 20px; background: white; border-radius: 20px; margin-top: 20px; box-shadow: var(--shadow-sm); border: 1px solid rgba(109, 33, 79, 0.08);">
            <div style="width: 68px; height: 68px; border-radius: 50%; background: #FFF0F5; color: var(--login-bg-maroon); display: flex; align-items: center; justify-content: center; margin: 0 auto 18px;">
                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    <line x1="8" y1="11" x2="14" y2="11"></line>
                </svg>
            </div>
            <h3 style="font-size: 1.3em; color: var(--login-bg-maroon); margin-bottom: 8px;">Menu Tidak Ditemukan</h3>
            <p style="color: #64748B; font-size: 0.98em; max-width: 480px; margin: 0 auto 20px;">Maaf, varian donat atau minuman yang Anda cari tidak ditemukan. Silakan coba kata kunci lain.</p>
            <button type="button" class="btn btn-outline-pink" onclick="document.getElementById('search-input').value=''; document.querySelectorAll('.filter-btn')[0].click();">Tampilkan Semua Menu</button>
        </div>
    </main>

    <!-- Modal Popup Login Required -->
    <div id="authRequiredModal" class="auth-modal-overlay" onclick="handleAuthModalBackdrop(event)">
        <div class="auth-modal-card">
            <!-- Close Button -->
            <button type="button" class="auth-modal-close" onclick="closeAuthModal()" title="Tutup">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>

            <!-- Outline Icon Circle -->
            <div class="auth-modal-badge">
                <svg id="authModalIcon" width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                </svg>
            </div>

            <!-- Title & Message -->
            <h3 id="authModalTitle" class="auth-modal-title">Yuk, Masuk ke Akun!</h3>
            <p id="authModalMessage" class="auth-modal-text">
                Silakan masuk ke akun Anda terlebih dahulu untuk menyimpan menu favorit.
            </p>

            <!-- Buttons -->
            <div class="auth-modal-actions">
                <a href="login.php?redirect=catalog.php" class="btn-auth-primary">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                        <polyline points="10 17 15 12 10 7"></polyline>
                        <line x1="15" y1="12" x2="3" y2="12"></line>
                    </svg>
                    <span>Masuk Sekarang</span>
                </a>
                <button type="button" class="btn-auth-secondary" onclick="closeAuthModal()">
                    Nanti Saja
                </button>
            </div>

            <div class="auth-modal-footer">
                Belum punya akun? <a href="login.php?mode=customer&tab=signup&redirect=catalog.php">Daftar sekarang</a>
            </div>
        </div>
    </div>

    <style>
        .auth-modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(45, 10, 30, 0.55);
            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
            z-index: 10000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            opacity: 0;
            transition: opacity 0.25s ease;
        }

        .auth-modal-overlay.active {
            display: flex;
            opacity: 1;
        }

        .auth-modal-card {
            background: #ffffff;
            border-radius: 24px;
            max-width: 400px;
            width: 100%;
            padding: 36px 30px 28px;
            text-align: center;
            position: relative;
            box-shadow: 0 25px 50px rgba(109, 33, 79, 0.25), 0 0 0 1px rgba(109, 33, 79, 0.05);
            transform: scale(0.9) translateY(15px);
            transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .auth-modal-overlay.active .auth-modal-card {
            transform: scale(1) translateY(0);
        }

        .auth-modal-close {
            position: absolute;
            top: 18px;
            right: 18px;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: none;
            background: #f8f6f7;
            color: #8c828a;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .auth-modal-close:hover {
            background: #ffeef2;
            color: var(--login-bg-maroon, #6d214f);
            transform: rotate(90deg);
        }

        .auth-modal-badge {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            background: linear-gradient(135deg, #fff0f5 0%, #fde2ec 100%);
            border: 2px solid #f9cbd7;
            color: var(--login-bg-maroon, #6d214f);
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 10px 25px rgba(231, 127, 152, 0.25);
            animation: authBadgePulse 2.5s infinite ease-in-out;
        }

        @keyframes authBadgePulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.06); }
        }

        .auth-modal-title {
            font-size: 22px;
            font-weight: 800;
            color: var(--login-bg-maroon, #6d214f);
            margin: 0 0 10px;
            font-family: 'Poppins', sans-serif;
            letter-spacing: -0.3px;
        }

        .auth-modal-text {
            font-size: 14.5px;
            line-height: 1.6;
            color: #636e72;
            margin: 0 0 25px;
            padding: 0 5px;
        }

        .auth-modal-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .btn-auth-primary {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: var(--login-bg-maroon, #6d214f);
            color: #ffffff !important;
            text-decoration: none;
            padding: 13px 24px;
            border-radius: 50px;
            font-weight: 700;
            font-size: 15px;
            transition: all 0.25s ease;
            box-shadow: 0 6px 18px rgba(109, 33, 79, 0.3);
        }

        .btn-auth-primary:hover {
            background: #55163c;
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(109, 33, 79, 0.4);
        }

        .btn-auth-secondary {
            background: #f8f6f7;
            color: #636e72;
            border: 1px solid #ebdce4;
            padding: 11px 24px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .btn-auth-secondary:hover {
            background: #efe9ed;
            color: #2d3436;
        }

        .auth-modal-footer {
            margin-top: 20px;
            font-size: 13px;
            color: #8c828a;
        }

        .auth-modal-footer a {
            color: var(--login-bg-maroon, #6d214f);
            font-weight: 700;
            text-decoration: underline;
        }

        .auth-modal-footer a:hover {
            color: #55163c;
        }
    </style>

    <script>
        function openAuthModal(message, title, type = 'heart') {
            const modal = document.getElementById('authRequiredModal');
            if (!modal) return;
            
            if (message) document.getElementById('authModalMessage').textContent = message;
            if (title) document.getElementById('authModalTitle').textContent = title;
            
            const iconEl = document.getElementById('authModalIcon');
            if (iconEl) {
                if (type === 'cart') {
                    iconEl.innerHTML = '<circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>';
                } else {
                    iconEl.innerHTML = '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>';
                }
            }

            modal.style.display = 'flex';
            requestAnimationFrame(() => {
                modal.classList.add('active');
            });
            document.body.style.overflow = 'hidden';
        }

        function closeAuthModal() {
            const modal = document.getElementById('authRequiredModal');
            if (!modal) return;
            modal.classList.remove('active');
            setTimeout(() => {
                modal.style.display = 'none';
                document.body.style.overflow = '';
            }, 250);
        }

        function handleAuthModalBackdrop(e) {
            if (e.target && e.target.id === 'authRequiredModal') {
                closeAuthModal();
            }
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeAuthModal();
            }
        });

        document.addEventListener('DOMContentLoaded', () => {
            const isUserLoggedIn = <?php echo isset($_SESSION['user_id']) ? 'true' : 'false'; ?>;

            // Handle Wishlist clicks
            const wishlistBtns = document.querySelectorAll('.btn-wishlist');
            wishlistBtns.forEach(btn => {
                btn.addEventListener('click', function(e) {
                    // Prevent triggering the product card view
                    e.stopPropagation(); 

                    if (!isUserLoggedIn) {
                        openAuthModal(
                            'Silakan masuk ke akun Anda terlebih dahulu untuk menyimpan menu favorit.',
                            'Simpan Menu Favorit',
                            'heart'
                        );
                        return;
                    }
                    
                    const productId = this.getAttribute('data-id');
                    const btnElement = this;
                    
                    // Simple animation
                    btnElement.style.transform = 'scale(1.2)';
                    setTimeout(() => btnElement.style.transform = 'scale(1)', 200);

                    const formData = new FormData();
                    formData.append('product_id', productId);

                    fetch('wishlist_action.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.status === 'success') {
                            if (data.action === 'added') {
                                btnElement.innerHTML = '<svg class="heart-icon" width="18" height="18" viewBox="0 0 24 24" fill="#E11D48" stroke="#E11D48" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>';
                            } else {
                                btnElement.innerHTML = '<svg class="heart-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#94A3B8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>';
                            }
                        } else {
                            openAuthModal(data.message, 'Simpan Menu Favorit', 'heart');
                        }
                    })
                    .catch(err => console.error(err));
                });
            });

            // Intercept cart submission for unauthenticated guests
            if (!isUserLoggedIn) {
                const cartForms = document.querySelectorAll('.cart-form');
                cartForms.forEach(form => {
                    form.addEventListener('submit', function(e) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        openAuthModal(
                            'Silakan masuk ke akun Anda terlebih dahulu untuk memasukkan pesanan ke keranjang belanja.',
                            'Yuk, Masuk ke Akun!',
                            'cart'
                        );
                    }, true);
                });
            }
        });
    </script>

<?php require_once 'includes/footer.php'; ?>
