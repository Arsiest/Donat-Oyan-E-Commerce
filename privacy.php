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
        background: #ECFDF5;
        color: #065F46;
        padding: 4px 14px;
        border-radius: 50px;
        font-weight: 700;
        font-size: 0.85em;
    }

    .privacy-section {
        margin-bottom: 35px;
    }
    .privacy-section h2 {
        font-size: 1.35em;
        color: var(--login-bg-maroon);
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 10px;
        font-weight: 700;
    }
    .privacy-section p {
        font-size: 0.98em;
        margin-bottom: 12px;
        color: #4A5568;
    }
    .privacy-section ul {
        margin-left: 20px;
        margin-bottom: 12px;
    }
    .privacy-section li {
        margin-bottom: 8px;
        font-size: 0.96em;
    }

    .shield-box {
        background: #F0FDF4;
        border: 1px solid #BBF7D0;
        padding: 18px 22px;
        border-radius: 12px;
        margin: 20px 0;
        font-size: 0.92em;
        color: #166534;
        display: flex;
        align-items: flex-start;
        gap: 14px;
    }
    .shield-icon {
        font-size: 24px;
        line-height: 1;
    }
</style>

<div class="info-page-header">
    <h1>Kebijakan Privasi</h1>
    <p>Komitmen kami dalam melindungi dan menjaga privasi data pribadi pelanggan Donat Oyan.</p>
    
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
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                Perlindungan Data
            </span>
            <span>Berlaku Efektif: <strong>Oktober 2026</strong></span>
        </div>

        <div class="privacy-section">
            <h2><span>1.</span> Komitmen Privasi Kami</h2>
            <p>Di <strong>Donat Oyan</strong>, kami sangat menghargai privasi dan kepercayaan yang Anda berikan. Kebijakan Privasi ini menjelaskan bagaimana kami mengumpulkan, menggunakan, menyimpan, serta menjaga informasi pribadi Anda saat menggunakan website kami.</p>
        </div>

        <div class="privacy-section">
            <h2><span>2.</span> Informasi yang Kami Kumpulkan</h2>
            <p>Saat Anda membuat akun, melakukan checkout keranjang belanja, atau menghubungi layanan pelanggan kami, kami mengumpulkan informasi penting berupa:</p>
            <ul>
                <li><strong>Informasi Identitas:</strong> Nama lengkap dan alamat email Anda.</li>
                <li><strong>Informasi Kontak &amp; Pengiriman:</strong> Nomor telepon/WhatsApp serta alamat lengkap tujuan pengantaran donat.</li>
                <li><strong>Informasi Transaksi:</strong> Riwayat pesanan donat, varian rasa yang dipesan, metode pengiriman, dan status pembayaran.</li>
            </ul>
        </div>

        <div class="shield-box">
            <div class="shield-icon" style="display: flex; align-items: center; justify-content: center; color: var(--login-bg-maroon);">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
            </div>
            <div>
                <strong>Keamanan Transaksi &amp; Pembayaran:</strong><br>
                Kami menggunakan payment gateway resmi <strong>Midtrans</strong> untuk memproses pembayaran online. Seluruh proses transaksi terenkripsi aman. Donat Oyan <em>tidak pernah</em> menyimpan informasi sensitif seperti nomor PIN, OTP, atau data kartu perbankan Anda.
            </div>
        </div>

        <div class="privacy-section">
            <h2><span>3.</span> Penggunaan Informasi Pelanggan</h2>
            <p>Data pribadi yang Anda berikan kami gunakan secara bertanggung jawab untuk:</p>
            <ul>
                <li>Memproses pesanan, menyiapkan box donat, dan memastikan kurir mengantar ke alamat yang benar.</li>
                <li>Mengirimkan notifikasi status pesanan (Pending, Diproses, hingga Selesai).</li>
                <li>Membantu proses layanan bantuan pelanggan jika Anda mengalami kendala transaksi.</li>
                <li>Meningkatkan kualitas menu, kemasan, dan kenyamanan berbelanja di website kami.</li>
            </ul>
        </div>

        <div class="privacy-section">
            <h2><span>4.</span> Kerahasiaan &amp; Pihak Ketiga</h2>
            <p>Kami <strong>tidak pernah menjual, menyewakan, atau menyebarluaskan</strong> data pribadi Anda kepada pihak ketiga mana pun untuk kepentingan pemasaran tanpa izin Anda. Data hanya dibagikan kepada mitra kurir logistik dan payment gateway semata-mata demi keberhasilan pengiriman donat Anda.</p>
        </div>

        <div class="privacy-section">
            <h2><span>5.</span> Hak Akses &amp; Kontrol Pelanggan</h2>
            <p>Anda memiliki hak penuh untuk mengakses dan memperbarui informasi pribadi Anda kapan saja:</p>
            <ul>
                <li>Melalui menu <a href="account.php" style="color: var(--login-bg-maroon); font-weight: bold; text-decoration: underline;">Akun Saya</a>, Anda dapat melihat riwayat belanja, wishlist donat, dan mengubah profil.</li>
                <li>Anda dapat mengajukan permohonan penghapusan akun atau pembaruan kontak dengan menghubungi administrator kami.</li>
            </ul>
        </div>

        <div class="privacy-section" style="margin-bottom: 0;">
            <h2><span>6.</span> Pertanyaan Mengenai Privasi</h2>
            <p>Jika Anda memiliki pertanyaan, saran, atau kekhawatiran terkait perlindungan data pribadi Anda di Donat Oyan, jangan ragu untuk menghubungi kami via halaman <a href="contact.php" style="color: var(--login-bg-maroon); font-weight: bold; text-decoration: underline;">Kontak Kami</a>.</p>
        </div>
    </div>
</main>

<?php require_once 'includes/footer.php'; ?>
