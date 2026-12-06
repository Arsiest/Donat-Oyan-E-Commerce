<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'includes/header.php';
?>

<style>
    .info-page-header {
        background: linear-gradient(135deg, #6D214F 0%, #4D1436 100%);
        color: white;
        text-align: center;
        padding: 85px 20px 65px;
        position: relative;
    }
    .info-page-header h1 {
        font-size: 3.2em;
        color: #FFFFFF;
        margin-bottom: 16px;
        font-weight: 800;
        letter-spacing: -0.5px;
    }
    .info-page-header p {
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

    .info-container {
        max-width: 950px;
        margin: 40px auto 80px;
        padding: 0 25px;
    }
    .info-card {
        background: #FFFFFF;
        border-radius: 18px;
        border: 2px solid rgba(109, 33, 79, 0.12);
        box-shadow: 0 10px 30px rgba(109, 33, 79, 0.05);
        padding: 45px 50px;
        line-height: 1.8;
        color: #4A5568;
    }
    @media (max-width: 768px) {
        .info-card { padding: 30px 22px; }
        .info-page-header h1 { font-size: 2.2em; }
    }

    .info-meta {
        display: flex;
        align-items: center;
        gap: 15px;
        font-size: 0.88em;
        color: #718096;
        margin-bottom: 30px;
        padding-bottom: 20px;
        border-bottom: 1px solid #EDF2F7;
    }
    .info-badge {
        background: #FFF5F7;
        color: var(--login-bg-maroon);
        padding: 4px 14px;
        border-radius: 50px;
        font-weight: 700;
        font-size: 0.85em;
    }

    .terms-section {
        margin-bottom: 35px;
    }
    .terms-section h2 {
        font-size: 1.35em;
        color: var(--login-bg-maroon);
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 10px;
        font-weight: 700;
    }
    .terms-section p {
        font-size: 0.98em;
        margin-bottom: 12px;
        color: #4A5568;
    }
    .terms-section ul {
        margin-left: 20px;
        margin-bottom: 12px;
    }
    .terms-section li {
        margin-bottom: 8px;
        font-size: 0.96em;
    }

    .notice-box {
        background: #FFFDF5;
        border-left: 4px solid #F59E0B;
        padding: 16px 20px;
        border-radius: 8px;
        margin: 25px 0;
        font-size: 0.92em;
        color: #78350F;
    }
</style>

<div class="info-page-header">
    <h1>Syarat &amp; Ketentuan</h1>
    <p>Syarat dan ketentuan umum penggunaan layanan pemesanan kue donat online di Donat Oyan.</p>
    
    <div class="wave-divider">
        <svg data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 120" preserveAspectRatio="none">
            <path d="M321.39,56.44c58-10.79,114.16-30.13,172-41.86,82.39-16.72,168.19-17.73,250.45-.39C823.78,31,906.67,72,985.66,92.83c70.05,18.48,146.53,26.09,214.34,3V120H0V0C73.23,28.66,146.46,57.33,219.68,76.01,253.22,84.58,287.31,89.22,321.39,56.44Z" class="shape-fill"></path>
        </svg>
    </div>
</div>

<main class="info-container">
    <div class="info-card">
        <div class="info-meta">
            <span class="info-badge" style="display: inline-flex; align-items: center; gap: 6px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                Ketentuan Layanan
            </span>
            <span>Terakhir Diperbarui: <strong>Oktober 2026</strong></span>
        </div>

        <div class="terms-section">
            <h2><span>1.</span> Ketentuan Umum</h2>
            <p>Selamat datang di platform e-commerce <strong>Donat Oyan</strong>. Dengan mengakses, mendaftar akun, dan/atau melakukan transaksi pembelian di website kami, Anda menyatakan telah membaca, memahami, dan menyetujui seluruh Syarat &amp; Ketentuan yang berlaku.</p>
            <p>Jika Anda tidak menyetujui salah satu bagian dari ketentuan ini, Anda disarankan untuk tidak melanjutkan penggunaan website kami.</p>
        </div>

        <div class="terms-section">
            <h2><span>2.</span> Akun Pengguna &amp; Keamanan</h2>
            <p>Untuk kenyamanan berbelanja dan memantau status pesanan, Anda dapat membuat akun pengguna. Terkait akun tersebut:</p>
            <ul>
                <li>Anda wajib memberikan data diri yang akurat (nama lengkap, nomor telepon aktif, dan alamat pengiriman).</li>
                <li>Anda bertanggung jawab penuh untuk menjaga kerahasiaan kata sandi (password) akun Anda sendiri.</li>
                <li>Donat Oyan berhak menonaktifkan akun pengguna apabila ditemukan indikasi penyalahgunaan atau aktivitas mencurigakan.</li>
            </ul>
        </div>

        <div class="terms-section">
            <h2><span>3.</span> Pemesanan &amp; Ketersediaan Donat</h2>
            <p>Semua produk donat dibuat segar (freshly baked) setiap hari dengan bahan-bahan premium pilihan:</p>
            <ul>
                <li>Pesanan yang telah dibuat akan diproses setelah pembayaran terkonfirmasi (kecuali metode pembayaran Tunai/COD).</li>
                <li>Ketersediaan varian rasa donat dapat berubah sewaktu-waktu tergantung stok harian di dapur kami.</li>
                <li>Apabila varian yang Anda pesan habis karena lonjakan pesanan, tim kami akan segera menghubungi Anda untuk opsi pergantian rasa atau pengembalian dana.</li>
            </ul>
        </div>

        <div class="terms-section">
            <h2><span>4.</span> Harga &amp; Metode Pembayaran</h2>
            <p>Semua harga produk tercantum dalam mata uang <strong>Rupiah (Rp)</strong> dan sudah termasuk standar pengemasan box Donat Oyan yang higienis.</p>
            <ul>
                <li><strong>Non-Tunai (Online via Midtrans):</strong> Pembayaran otomatis melalui QRIS, GoPay, Virtual Account Bank, dan transfer instan.</li>
                <li><strong>Tunai (Cash / Bayar di Tempat):</strong> Pembayaran dilakukan langsung saat pesanan diantar kurir atau saat Anda mengambil sendiri di gerai kami (Pickup).</li>
            </ul>
            <div class="notice-box">
                &#9432; <strong>Biaya Pengiriman:</strong> Biaya antar flat adalah <strong>Rp 10.000</strong> untuk seluruh wilayah jangkauan kami. Dapatkan <strong>GRATIS ONGKIR</strong> untuk total belanja di atas Rp 50.000!
            </div>
        </div>

        <div class="terms-section">
            <h2><span>5.</span> Pengiriman &amp; Pengambilan (Pickup)</h2>
            <ul>
                <li><strong>Layanan Antar (Delivery):</strong> Pesanan akan diantar oleh kurir mitra sesuai alamat yang dicantumkan. Pastikan nomor kontak aktif untuk koordinasi pengantaran.</li>
                <li><strong>Ambil di Toko (Pickup):</strong> Anda dapat mengambil donat langsung di outlet Donat Oyan setelah status pesanan berubah menjadi <em>Diproses / Siap Diambil</em>.</li>
            </ul>
        </div>

        <div class="terms-section">
            <h2><span>6.</span> Pembatalan &amp; Komplain Kualitas</h2>
            <p>Karena donat merupakan produk makanan segar yang mudah rusak:</p>
            <ul>
                <li>Pembatalan tidak dapat dilakukan apabila donat sudah selesai dikemas atau sedang dalam perjalanan bersama kurir.</li>
                <li>Jika pesanan yang diterima rusak parah atau tidak sesuai varian, silakan hubungi tim kami maksimal <strong>2 jam</strong> setelah barang diterima dengan menyertakan foto kemasan.</li>
            </ul>
        </div>

        <div class="terms-section" style="margin-bottom: 0;">
            <h2><span>7.</span> Hubungi Layanan Pelanggan</h2>
            <p>Apabila Anda memiliki pertanyaan lebih lanjut seputar Syarat &amp; Ketentuan ini, silakan hubungi kami melalui halaman <a href="contact.php" style="color: var(--login-bg-maroon); font-weight: bold; text-decoration: underline;">Kontak Kami</a> atau via WhatsApp resmi Donat Oyan.</p>
        </div>
    </div>
</main>

<?php require_once 'includes/footer.php'; ?>
