<?php
session_start();
require_once 'includes/header.php';
?>
<!-- Custom styles for about/contact to match the fun vibe -->
<style>
    .about-header {
        background: linear-gradient(135deg, #6D214F 0%, #4D1436 100%);
        color: white;
        text-align: center;
        padding: 85px 20px 65px;
        position: relative;
    }
    .about-header h1 {
        font-size: 3.2em;
        color: #FFFFFF;
        font-weight: 800;
        letter-spacing: -0.5px;
        margin-bottom: 16px;
    }
    .about-header p {
        font-size: 1.15em;
        color: rgba(255, 255, 255, 0.9);
        max-width: 680px;
        margin: 0 auto;
        line-height: 1.6;
    }
    /* SVG Wavy divider at the bottom of header */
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
    
    .feature-cards {
        display: flex;
        justify-content: center;
        gap: 28px;
        margin-top: 50px;
        flex-wrap: wrap;
    }
    .feature-card {
        background: #FFFFFF;
        border: 1px solid rgba(109, 33, 79, 0.12);
        border-radius: 20px;
        padding: 40px 30px;
        width: 270px;
        text-align: center;
        box-shadow: 0 10px 30px rgba(109, 33, 79, 0.06);
        transition: transform 0.35s ease, box-shadow 0.35s ease, border-color 0.35s ease;
    }
    .feature-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 20px 40px rgba(109, 33, 79, 0.14);
        border-color: rgba(109, 33, 79, 0.3);
    }
    .feature-icon {
        width: 78px;
        height: 78px;
        margin: 0 auto 22px;
        border-radius: 50%;
        background: rgba(109, 33, 79, 0.06);
        border: 1.5px solid rgba(109, 33, 79, 0.14);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--login-bg-maroon);
        transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .feature-card:hover .feature-icon {
        background: var(--login-bg-maroon);
        border-color: var(--login-bg-maroon);
        color: #ffffff;
        transform: translateY(-3px) scale(1.06);
        box-shadow: 0 10px 22px rgba(109, 33, 79, 0.25);
    }
    .feature-title {
        font-weight: 700;
        color: var(--login-bg-maroon);
        font-size: 1.3em;
    }
</style>

<div class="about-header fade-in-up">
    <h1>Kisah Manis Donat Oyan</h1>
    <p>Lebih dari sekadar donat lezat, inilah penyemangat manis di setiap momen hari Anda.</p>
    
    <!-- Torn Paper / Wavy Transition -->
    <div class="wave-divider">
        <svg data-name="Layer 1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 120" preserveAspectRatio="none">
            <path d="M321.39,56.44c58-10.79,114.16-30.13,172-41.86,82.39-16.72,168.19-17.73,250.45-.39C823.78,31,906.67,72,985.66,92.83c70.05,18.48,146.53,26.09,214.34,3V120H0V0C73.23,28.66,146.46,57.33,219.68,76.01,253.22,84.58,287.31,89.22,321.39,56.44Z" class="shape-fill"></path>
        </svg>
    </div>
</div>

<section style="padding: 60px 10%; display: flex; gap: 50px; align-items: center; flex-wrap: wrap;" class="fade-in-up">
    <div style="flex: 1; min-width: 300px;">
        <h2 style="font-size: 2.5em; color: var(--login-bg-maroon); margin-bottom: 20px;">Menemani Hari Penuh Kebahagiaan</h2>
        <p style="font-size: 1.1em; color: #555; line-height: 1.8; margin-bottom: 20px;">
            Donat Oyan hadir khusus untuk semua penikmat kelezatan kue dan pencinta rasa manis. Kami percaya sepotong donat yang empuk dan lezat mampu membangkitkan suasana hati serta menghadirkan keceriaan di setiap aktivitas Anda. Dibuat dengan bahan-bahan premium pilihan dan sentuhan kehangatan, setiap gigitannya siap menyempurnakan hari Anda.
        </p>
        <p style="font-size: 1.1em; color: #555; line-height: 1.8;">
            Bersama Donat Oyan, rasakan sensasi donat istimewa yang dipanggang segar dengan tekstur lembut yang memanjakan lidah. Camilan sempurna untuk menemani waktu santai, kumpul bersama keluarga, maupun hadiah manis bagi orang tersayang.
        </p>
    </div>
    <div style="flex: 1; min-width: 300px; text-align: center;">
        <img src="https://images.unsplash.com/photo-1551024601-bec78aea704b?q=80&w=600&auto=format&fit=crop" alt="Donat Oyan Lezat" style="width: 100%; max-width: 450px; border-radius: 20px; box-shadow: 0 15px 30px rgba(0,0,0,0.1); transform: rotate(3deg);">
    </div>
</section>

<section style="padding: 50px 10% 80px; text-align: center;" class="fade-in-up">
    <h2 style="font-size: 2.5em; color: var(--login-bg-maroon);">Mengapa Memilih Donat Oyan?</h2>
    
    <div class="feature-cards">
        <!-- Matching the reference image's boxy style with consistent outline icons -->
        <div class="feature-card">
            <div class="feature-icon">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M2 22 16 8"/>
                    <path d="M3.47 12.53 5 11l1.53 1.53a3.5 3.5 0 0 1 0 4.94L5 19l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/>
                    <path d="M7.47 8.53 9 7l1.53 1.53a3.5 3.5 0 0 1 0 4.94L9 15l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/>
                    <path d="M11.47 4.53 13 3l1.53 1.53a3.5 3.5 0 0 1 0 4.94L13 11l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/>
                    <path d="M20 2h2v2a4 4 0 0 1-4 4h-2V6a4 4 0 0 1 4-4Z"/>
                    <path d="M11.47 17.47 13 19l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L5 19l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/>
                    <path d="M15.47 13.47 17 15l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L9 15l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/>
                    <path d="M19.47 9.47 21 11l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L13 11l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/>
                </svg>
            </div>
            <div class="feature-title">Bahan Baku Pilihan</div>
            <p style="font-size: 0.9em; color: #666; margin-top: 10px; line-height: 1.6;">Menggunakan tepung premium, susu segar, dan cokelat murni dengan mutu terjamin.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
                </svg>
            </div>
            <div class="feature-title">Dibuat Sepenuh Hati</div>
            <p style="font-size: 0.9em; color: #666; margin-top: 10px; line-height: 1.6;">Setiap donat dibentuk, digoreng pas, dan diberi limpahan topping lezat oleh baker berpengalaman.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>
                </svg>
            </div>
            <div class="feature-title">Dipanggang Segar Setiap Hari</div>
            <p style="font-size: 0.9em; color: #666; margin-top: 10px; line-height: 1.6;">Selalu disajikan segar dalam jumlah terjaga setiap pagi untuk kelembutan maksimal di setiap gigitan.</p>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>
