<?php
session_start();
require_once 'includes/header.php';
?>
<style>
    .contact-header {
        background: linear-gradient(135deg, #6D214F 0%, #4D1436 100%);
        color: white;
        text-align: center;
        padding: 85px 20px 65px;
        position: relative;
    }
    .contact-header h1 {
        font-size: 3.2em;
        color: #FFFFFF;
        font-weight: 800;
        letter-spacing: -0.5px;
        margin-bottom: 16px;
    }
    .contact-header p {
        font-size: 1.15em;
        color: rgba(255, 255, 255, 0.9);
        max-width: 650px;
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
        height: 50px;
    }
    .wave-divider .shape-fill {
        fill: var(--bg-cream);
    }
    
    .btn-wa {
        display: inline-flex;
        align-items: center;
        gap: 15px;
        background: #25D366; /* WhatsApp Green */
        color: white;
        padding: 15px 35px;
        border-radius: 50px;
        text-decoration: none;
        font-weight: 700;
        font-size: 1.2em;
        box-shadow: 0 10px 20px rgba(37, 211, 102, 0.3);
        transition: transform 0.3s, background 0.3s;
    }
    .btn-wa:hover {
        transform: translateY(-3px);
        background: #1eb956;
    }
    .btn-wa svg {
        fill: white;
        width: 28px;
        height: 28px;
    }
    
    .contact-form input, .contact-form textarea {
        width: 100%;
        padding: 14px 16px;
        border: 1.5px solid #E2E8F0;
        border-radius: 12px;
        margin-bottom: 16px;
        outline: none;
        font-family: inherit;
        font-size: 0.98em;
        transition: all 0.25s ease;
        background: #FFFFFF;
    }
    .contact-form input:focus, .contact-form textarea:focus {
        border-color: var(--login-bg-maroon);
        box-shadow: 0 0 0 3px rgba(109, 33, 79, 0.1);
    }
</style>

<div class="contact-header fade-in-up">
    <h1>Hubungi Donat Oyan</h1>
    <p>Punya pesanan custom, pertanyaan kerjasama, atau sekadar ingin menyapa? Kami siap melayani Anda dengan hangat!</p>
    
    <div class="wave-divider">
        <svg data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 120" preserveAspectRatio="none">
            <path d="M321.39,56.44c58-10.79,114.16-30.13,172-41.86,82.39-16.72,168.19-17.73,250.45-.39C823.78,31,906.67,72,985.66,92.83c70.05,18.48,146.53,26.09,214.34,3V120H0V0C73.23,28.66,146.46,57.33,219.68,76.01,253.22,84.58,287.31,89.22,321.39,56.44Z" class="shape-fill"></path>
        </svg>
    </div>
</div>

<section style="padding: 60px 8% 80px; display: flex; gap: 50px; flex-wrap: wrap; align-items: flex-start;" class="fade-in-up">
    <!-- Left: Direct Contact -->
    <div style="flex: 1.1; min-width: 300px;">
        <h2 style="font-size: 2.2em; color: var(--login-bg-maroon); margin-bottom: 16px; font-weight: 800; letter-spacing: -0.5px;">Butuh Respon Cepat?</h2>
        <p style="font-size: 1.05em; color: #64748B; line-height: 1.8; margin-bottom: 30px;">
            Mau memesan donat custom dalam jumlah banyak untuk pesta ulang tahun, syukuran, atau meeting kantor? Hubungi kasir kami langsung melalui WhatsApp untuk konfirmasi ketersediaan stok secepat kilat!
        </p>
        
        <!-- WhatsApp Direct Link -->
        <a href="https://wa.me/6281234567890?text=Halo%20Donat%20Oyan!%20Saya%20ingin%20bertanya%20seputar%20pesanan%20donat..." target="_blank" class="btn-wa" style="margin-bottom: 35px;">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.347-.272.297-1.04 1.016-1.04 2.479 0 1.463 1.065 2.876 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
            <span>Chat WhatsApp Sekarang</span>
        </a>

        <!-- Store Details Cards -->
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
            <div style="background: #FFFFFF; padding: 18px 20px; border-radius: 16px; border: 1px solid rgba(109, 33, 79, 0.08); box-shadow: var(--shadow-sm);">
                <div style="font-weight: 700; color: var(--login-bg-maroon); margin-bottom: 5px; font-size: 0.95em;">Lokasi Dapur Toko</div>
                <div style="color: #64748B; font-size: 0.88em; line-height: 1.6;">Jl. Kebahagiaan Manis No. 88, Jakarta Selatan</div>
            </div>
            <div style="background: #FFFFFF; padding: 18px 20px; border-radius: 16px; border: 1px solid rgba(109, 33, 79, 0.08); box-shadow: var(--shadow-sm);">
                <div style="font-weight: 700; color: var(--login-bg-maroon); margin-bottom: 5px; font-size: 0.95em;">Jam Operasional</div>
                <div style="color: #64748B; font-size: 0.88em; line-height: 1.6;">Senin - Minggu<br>08:00 - 21:00 WIB</div>
            </div>
        </div>
    </div>
    
    <!-- Right: Email Form -->
    <div style="flex: 0.9; min-width: 300px; background: white; padding: 40px; border-radius: 24px; box-shadow: var(--shadow-md); border: 1px solid rgba(109, 33, 79, 0.08);">
        <h3 style="font-size: 1.5em; margin-bottom: 8px; color: var(--login-bg-maroon); font-weight: 800;">Tinggalkan Pesan</h3>
        <p style="color: #64748B; font-size: 0.92em; margin-bottom: 24px;">Isi formulir di bawah ini dan kami akan membalas melalui email secepatnya.</p>
        
        <div id="contact-success-banner" style="display: none; background: #DEF7EC; border: 1px solid #BCF0DA; color: #03543F; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; font-weight: 600; font-size: 0.92em;">
            Pesan Anda telah berhasil dikirim! Tim Donat Oyan akan segera menghubungi Anda.
        </div>

        <form class="contact-form" action="#" method="POST" onsubmit="event.preventDefault(); document.getElementById('contact-success-banner').style.display='block'; this.reset();">
            <input type="text" placeholder="Nama Lengkap Anda" required>
            <input type="email" placeholder="Alamat Email Aktif" required>
            <textarea rows="4" placeholder="Tulis pesan, pertanyaan, atau detail pesanan donat..." required></textarea>
            <button type="submit" class="btn btn-capsule" style="width: 100%; font-size: 1.02em; padding: 14px;">Kirim Pesan Sekarang</button>
        </form>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>
