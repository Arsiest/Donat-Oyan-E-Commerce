<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/header.php';
?>

<style>
    .faq-header {
        background: linear-gradient(135deg, #6D214F 0%, #4D1436 100%);
        color: white;
        text-align: center;
        padding: 85px 20px 65px;
        position: relative;
    }
    .faq-header h1 {
        font-size: 3.2em;
        color: #FFFFFF;
        margin-bottom: 16px;
        font-weight: 800;
        letter-spacing: -0.5px;
    }
    .faq-header p {
        font-size: 1.15em;
        color: rgba(255, 255, 255, 0.9);
        max-width: 680px;
        margin: 0 auto;
        line-height: 1.6;
    }
    .wave-divider {
        position: absolute;
        bottom: 0;
        left: 0;
        width: 100%;
        overflow: hidden;
        line-height: 0;
    }
    .wave-divider svg {
        position: relative;
        display: block;
        width: calc(100% + 1.3px);
        height: 45px;
    }
    .wave-divider .shape-fill {
        fill: var(--bg-cream);
    }

    .faq-container {
        max-width: 900px;
        margin: 40px auto 80px;
        padding: 0 25px;
    }

    /* Live Search Box */
    .faq-search-wrapper {
        background: #FFFFFF;
        border: 2px solid rgba(109, 33, 79, 0.15);
        border-radius: 50px;
        padding: 8px 24px;
        display: flex;
        align-items: center;
        gap: 12px;
        box-shadow: 0 8px 20px rgba(109, 33, 79, 0.05);
        margin-bottom: 40px;
        transition: all 0.3s ease;
    }
    .faq-search-wrapper:focus-within {
        border-color: var(--login-bg-maroon);
        box-shadow: 0 10px 25px rgba(109, 33, 79, 0.12);
    }
    .faq-search-input {
        width: 100%;
        border: none;
        outline: none;
        font-size: 1em;
        font-family: inherit;
        color: #2D3748;
        background: transparent;
    }

    /* FAQ Category Group */
    .faq-category {
        margin-bottom: 35px;
    }
    .faq-category-title {
        font-size: 1.35em;
        color: var(--login-bg-maroon);
        font-weight: 800;
        margin-bottom: 18px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    /* Accordion Item */
    .faq-item {
        background: #FFFFFF;
        border: 1.5px solid #EDF2F7;
        border-radius: 14px;
        margin-bottom: 12px;
        overflow: hidden;
        transition: all 0.25s ease;
        box-shadow: 0 2px 8px rgba(0,0,0,0.02);
    }
    .faq-item:hover {
        border-color: var(--login-shape-pink);
    }
    .faq-item.active {
        border-color: var(--login-bg-maroon);
        box-shadow: 0 8px 20px rgba(109, 33, 79, 0.08);
    }

    .faq-question {
        padding: 18px 24px;
        font-weight: 700;
        font-size: 1.02em;
        color: #2D3748;
        cursor: pointer;
        display: flex;
        justify-content: space-between;
        align-items: center;
        user-select: none;
        background: #FFFFFF;
        transition: color 0.2s ease;
    }
    .faq-item.active .faq-question {
        color: var(--login-bg-maroon);
    }
    .faq-toggle-icon {
        font-size: 18px;
        color: #A0AEC0;
        transition: transform 0.3s ease;
        font-weight: 800;
    }
    .faq-item.active .faq-toggle-icon {
        transform: rotate(45deg);
        color: var(--login-bg-maroon);
    }

    .faq-answer {
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.35s cubic-bezier(0.4, 0, 0.2, 1);
        background: #FAF8F5;
        font-size: 0.95em;
        line-height: 1.8;
        color: #4A5568;
    }
    .faq-answer-inner {
        padding: 16px 24px 22px;
        border-top: 1px dashed #E2E8F0;
    }

    /* Support Callout Box */
    .faq-help-box {
        background: linear-gradient(135deg, #FFF5F7 0%, #FED7E2 100%);
        border: 2px dashed var(--login-bg-maroon);
        border-radius: 18px;
        padding: 35px 30px;
        text-align: center;
        margin-top: 50px;
    }
    .faq-help-box h3 {
        color: var(--login-bg-maroon);
        font-size: 1.45em;
        font-weight: 800;
        margin-bottom: 8px;
    }
    .faq-help-box p {
        color: #4A5568;
        margin-bottom: 20px;
        font-size: 0.98em;
    }
    .btn-help-wa {
        background: #25D366;
        color: #FFFFFF;
        text-decoration: none;
        padding: 12px 28px;
        border-radius: 50px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: transform 0.2s, box-shadow 0.2s;
        box-shadow: 0 4px 14px rgba(37, 211, 102, 0.3);
    }
    .btn-help-wa:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(37, 211, 102, 0.4);
    }
</style>

<div class="faq-header">
    <h1>Pertanyaan yang Sering Diajukan (FAQ)</h1>
    <p>Punya pertanyaan seputar donat lezat kami, pengiriman, atau cara pemesanan? Temukan jawaban lengkapnya di sini.</p>
    
    <div class="wave-divider">
        <svg data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 120" preserveAspectRatio="none">
            <path d="M321.39,56.44c58-10.79,114.16-30.13,172-41.86,82.39-16.72,168.19-17.73,250.45-.39C823.78,31,906.67,72,985.66,92.83c70.05,18.48,146.53,26.09,214.34,3V120H0V0C73.23,28.66,146.46,57.33,219.68,76.01,253.22,84.58,287.31,89.22,321.39,56.44Z" class="shape-fill"></path>
        </svg>
    </div>
</div>

<main class="faq-container">
    
    <!-- Search Box -->
    <div class="faq-search-wrapper">
        <span style="display: flex; align-items: center; color: #A0AEC0;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
        </span>
        <input type="text" class="faq-search-input" id="faq-search" placeholder="Cari pertanyaan, rasa, ongkir, pembayaran..." oninput="searchFaq(this.value)">
    </div>

    <!-- Kategori 1: Produk & Rasa Donat -->
    <div class="faq-category">
        <div class="faq-category-title" style="display: flex; align-items: center; gap: 10px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle><circle cx="12" cy="12" r="3"></circle></svg>
            <span>Produk &amp; Kualitas Donat</span>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Berapa lama donat Donat Oyan tahan disimpan?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Donat kami paling nikmat dikonsumsi pada hari yang sama saat pembelian. Pada suhu ruangan yang sejuk dan dalam kotak tertutup, donat tahan hingga <strong>2 - 3 hari</strong>. Jika disimpan di kulkas, dapat bertahan hingga <strong>5 hari</strong> (cukup hangatkan sebentar di microwave 10 detik sebelum disantap).
                </div>
            </div>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Apakah donat dibuat segar (freshly made) setiap hari?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Ya, tentu saja! Seluruh varian donat kami dipanggang dan diberi topping segar setiap pagi oleh pastry chef kami menggunakan bahan-bahan berkualitas tinggi tanpa pengawet buatan.
                </div>
            </div>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Apakah semua menu Donat Oyan bersertifikat Halal?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Seluruh bahan baku yang kami gunakan 100% bebas dari alkohol, gelatin hewani non-halal, dan minyak nabati berkualitas, sehingga aman dan halal untuk dikonsumsi seluruh keluarga.
                </div>
            </div>
        </div>
    </div>

    <!-- Kategori 2: Pemesanan & Pembayaran -->
    <div class="faq-category">
        <div class="faq-category-title" style="display: flex; align-items: center; gap: 10px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
            <span>Pemesanan &amp; Pembayaran</span>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Bagaimana cara memesan donat di website Donat Oyan?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Cukup buka halaman <a href="catalog.php" style="color: var(--login-bg-maroon); font-weight: bold;">Menu Donat</a>, pilih donat atau paket box favorit Anda, klik tombol <strong>+</strong> untuk memasukkan ke keranjang, lalu lanjutkan ke halaman Checkout untuk mengisi alamat dan metode pembayaran.
                </div>
            </div>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Metode pembayaran apa saja yang diterima?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Kami mendukung dua jenis pembayaran:
                    <ul style="margin-left: 20px; margin-top: 8px;">
                        <li><strong>Online (Midtrans):</strong> QRIS (GoPay, OVO, Dana, ShopeePay), Transfer Bank / Virtual Account (BCA, Mandiri, BNI, BRI).</li>
                        <li><strong>Tunai (Cash):</strong> Bayar langsung saat donat diantar ke rumah (COD) atau saat Anda mengambil sendiri di gerai kami.</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Apakah harus mendaftar akun terlebih dahulu untuk berbelanja?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Ya, membuat akun mempermudah Anda untuk menyimpan alamat pengiriman, mengumpulkan wishlist, serta memantau riwayat dan status pesanan secara real-time.
                </div>
            </div>
        </div>
    </div>

    <!-- Kategori 3: Pengiriman & Pickup -->
    <div class="faq-category">
        <div class="faq-category-title" style="display: flex; align-items: center; gap: 10px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
            <span>Pengiriman &amp; Ambil di Toko</span>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Berapa biaya pengiriman dan bagaimana syarat Gratis Ongkir?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Biaya pengiriman standar adalah <strong>flat Rp 10.000</strong>. Anda otomatis mendapatkan promo <strong>GRATIS ONGKIR</strong> jika total pesanan Anda mencapai minimal <strong>Rp 50.000</strong>!
                </div>
            </div>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Bisakah saya mengambil pesanan langsung di toko (Self Pickup)?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Bisa! Saat checkout, pilih opsi pengiriman <strong>Pickup (Ambil Sendiri)</strong>. Pesanan Anda akan kami siapkan tanpa biaya ongkir, dan Anda dapat mengambilnya langsung di outlet Donat Oyan dengan menunjukkan ID Pesanan Anda.
                </div>
            </div>
        </div>

        <div class="faq-item">
            <div class="faq-question" onclick="toggleFaq(this)">
                <span>Bagaimana cara melacak pesanan saya?</span>
                <span class="faq-toggle-icon">&#10010;</span>
            </div>
            <div class="faq-answer">
                <div class="faq-answer-inner">
                    Anda dapat masuk ke menu <a href="account.php" style="color: var(--login-bg-maroon); font-weight: bold;">Akun Saya</a>. Di sana tertera seluruh daftar pesanan Anda beserta statusnya (Pending &rarr; Diproses &rarr; Selesai).
                </div>
            </div>
        </div>
    </div>

    <!-- Bantuan Lebih Lanjut -->
    <div class="faq-help-box">
        <h3>Masih Ada Pertanyaan Lain?</h3>
        <p>Tim layanan pelanggan Donat Oyan siap membantu Anda setiap hari pukul 08:00 - 20:00 WIB.</p>
        <a href="https://wa.me/6281234567890?text=Halo%20Donat%20Oyan,%20saya%20ingin%20bertanya%20seputar%20pesanan" target="_blank" class="btn-help-wa">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle;"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
            <span>Hubungi WhatsApp Kami</span>
        </a>
    </div>

</main>

<script>
    function toggleFaq(questionElem) {
        const item = questionElem.parentElement;
        const answer = item.querySelector('.faq-answer');
        const isActive = item.classList.contains('active');

        // Close other open items
        document.querySelectorAll('.faq-item.active').forEach(other => {
            if (other !== item) {
                other.classList.remove('active');
                other.querySelector('.faq-answer').style.maxHeight = null;
            }
        });

        if (isActive) {
            item.classList.remove('active');
            answer.style.maxHeight = null;
        } else {
            item.classList.add('active');
            answer.style.maxHeight = answer.scrollHeight + 'px';
        }
    }

    // Live Search Filter FAQ
    function searchFaq(query) {
        query = query.toLowerCase().trim();
        const items = document.querySelectorAll('.faq-item');
        
        items.forEach(item => {
            const text = item.innerText.toLowerCase();
            if (text.includes(query)) {
                item.style.display = 'block';
            } else {
                item.style.display = 'none';
            }
        });

        // Hide empty categories
        document.querySelectorAll('.faq-category').forEach(cat => {
            const visibleItems = cat.querySelectorAll('.faq-item[style="display: block;"], .faq-item:not([style*="display: none"])');
            const hasVisible = Array.from(cat.querySelectorAll('.faq-item')).some(i => i.style.display !== 'none');
            cat.style.display = hasVisible ? 'block' : 'none';
        });
    }
</script>

<?php require_once 'includes/footer.php'; ?>
