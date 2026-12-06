<?php
// admin/sidebar-nav.php - Grouped ERP Sidebar with Section Headers & Sub-menus for Donat Oyan
$currentAdminPage = basename($_SERVER['PHP_SELF'] ?? '');
$adminDisplayName = $_SESSION['user_name'] ?? ($_SESSION['full_name'] ?? 'Super Admin');
$adminInitial = strtoupper(substr($adminDisplayName, 0, 1));

// Parent active states
$isOrdersActive = in_array($currentAdminPage, ['kelola-pesanan.php', 'pengantaran.php']);
$isCrmActive = in_array($currentAdminPage, ['data-pelanggan.php', 'promosi.php']);
?>
<style>
/* =========================================================================
   Donat Oyan - Grouped ERP Sidebar & Sub-menus Embedded Scope
   Guarantees perfect styling regardless of external stylesheet cache
   ========================================================================= */
.sidebar-section-header {
    padding: 14px 10px 4px 10px !important;
    font-size: 0.65rem !important;
    font-weight: 800 !important;
    color: #9E8579 !important;
    letter-spacing: 1.2px !important;
    text-transform: uppercase !important;
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
    margin-top: 6px !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    user-select: none !important;
}
.sidebar-section-header:first-of-type {
    margin-top: 0 !important;
    padding-top: 2px !important;
}
.sidebar-section-header::after {
    content: '' !important;
    flex: 1 !important;
    height: 1px !important;
    background: rgba(255, 255, 255, 0.08) !important;
}

.sidebar-group {
    display: flex !important;
    flex-direction: column !important;
    width: 100% !important;
}

button.sidebar-group-toggle,
.sidebar-group-toggle {
    width: 100% !important;
    background: transparent !important;
    border: none !important;
    outline: none !important;
    box-shadow: none !important;
    text-align: left !important;
    font-family: inherit !important;
    cursor: pointer !important;
    color: #C9B8B0 !important;
    padding: 11px 14px !important;
    display: flex !important;
    align-items: center !important;
    gap: 14px !important;
    border-radius: 12px !important;
    font-size: 0.88rem !important;
    font-weight: 600 !important;
    transition: all 0.22s cubic-bezier(0.4, 0, 0.2, 1) !important;
    position: relative !important;
    white-space: nowrap !important;
    appearance: none !important;
    -webkit-appearance: none !important;
}

button.sidebar-group-toggle:hover,
.sidebar-group-toggle:hover {
    background: rgba(255, 255, 255, 0.08) !important;
    color: #FFFFFF !important;
}

.sidebar-group.open > button.sidebar-group-toggle,
.sidebar-group.open > .sidebar-group-toggle,
.sidebar-group.active-parent > button.sidebar-group-toggle,
.sidebar-group.active-parent > .sidebar-group-toggle {
    color: #FFFFFF !important;
    background: rgba(255, 255, 255, 0.08) !important;
    font-weight: 700 !important;
}

.sidebar-group-toggle .chevron-icon {
    margin-left: auto !important;
    flex-shrink: 0 !important;
    transition: transform 0.22s cubic-bezier(0.4, 0, 0.2, 1) !important;
    color: #BFA598 !important;
}

.sidebar-group.open > .sidebar-group-toggle .chevron-icon {
    transform: rotate(180deg) !important;
}

.sidebar-submenu {
    display: none !important;
    flex-direction: column !important;
    gap: 3px !important;
    padding: 4px 0 6px 32px !important;
    position: relative !important;
    list-style: none !important;
}

.sidebar-group.open > .sidebar-submenu {
    display: flex !important;
}

a.sidebar-sublink,
.sidebar-sublink {
    display: flex !important;
    align-items: center !important;
    gap: 10px !important;
    padding: 8px 12px !important;
    color: #C9B8B0 !important;
    text-decoration: none !important;
    font-size: 0.83rem !important;
    font-weight: 600 !important;
    border-radius: 8px !important;
    transition: all 0.2s ease !important;
    white-space: nowrap !important;
    background: transparent !important;
    border: none !important;
}

a.sidebar-sublink:hover,
.sidebar-sublink:hover {
    color: #FFFFFF !important;
    background: rgba(255, 255, 255, 0.08) !important;
    text-decoration: none !important;
    transform: translateX(2px) !important;
}

a.sidebar-sublink.active,
.sidebar-sublink.active {
    background: #5D3528 !important;
    color: #FFFFFF !important;
    font-weight: 700 !important;
    text-decoration: none !important;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15) !important;
}

.sidebar-sublink .sub-dot {
    width: 6px !important;
    height: 6px !important;
    border-radius: 50% !important;
    background: #8C7065 !important;
    flex-shrink: 0 !important;
    display: inline-block !important;
    transition: all 0.2s !important;
}

a.sidebar-sublink:hover .sub-dot,
a.sidebar-sublink.active .sub-dot,
.sidebar-sublink:hover .sub-dot,
.sidebar-sublink.active .sub-dot {
    background: #E69A3B !important;
    transform: scale(1.3) !important;
}

/* Collapsed Sidebar behavior */
body.sidebar-collapsed .sidebar-section-header span,
html.sidebar-preload-collapsed body .sidebar-section-header span {
    display: none !important;
}
body.sidebar-collapsed .sidebar-section-header,
html.sidebar-preload-collapsed body .sidebar-section-header {
    padding: 6px 0 !important;
    justify-content: center !important;
}
body.sidebar-collapsed .sidebar-section-header::after,
html.sidebar-preload-collapsed body .sidebar-section-header::after {
    width: 28px !important;
    flex: none !important;
}
body.sidebar-collapsed .chevron-icon,
html.sidebar-preload-collapsed body .chevron-icon {
    display: none !important;
}
body.sidebar-collapsed .sidebar-submenu,
html.sidebar-preload-collapsed body .sidebar-submenu {
    display: none !important;
}

/* Sidebar Footer & User Profile (Rock-solid scoped across all admin pages) */
.sidebar-footer {
    padding: 16px 14px 18px 14px !important;
    margin-top: auto !important;
    border-top: 1px solid rgba(255, 255, 255, 0.08) !important;
    background: transparent !important;
    width: 100% !important;
    box-sizing: border-box !important;
}
.sidebar-profile-box {
    display: flex !important;
    align-items: center !important;
    gap: 10px !important;
    background: rgba(255, 255, 255, 0.06) !important;
    border: 1px solid rgba(255, 255, 255, 0.08) !important;
    border-radius: 12px !important;
    padding: 9px 12px !important;
    transition: all 0.2s ease !important;
    width: 100% !important;
    box-sizing: border-box !important;
}
.sidebar-profile-box:hover {
    background: rgba(255, 255, 255, 0.1) !important;
    border-color: rgba(255, 255, 255, 0.15) !important;
}
.profile-avatar-circle {
    width: 34px !important;
    height: 34px !important;
    min-width: 34px !important;
    border-radius: 50% !important;
    background: linear-gradient(135deg, #7D265B 0%, #D95328 100%) !important;
    color: #FFFFFF !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    font-size: 0.88rem !important;
    font-weight: 800 !important;
    flex-shrink: 0 !important;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2) !important;
}
.profile-info-col {
    display: flex !important;
    flex-direction: column !important;
    flex: 1 !important;
    min-width: 0 !important;
    overflow: hidden !important;
}
.profile-name,
.profile-user-name {
    font-size: 0.82rem !important;
    font-weight: 700 !important;
    color: #FFFFFF !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    line-height: 1.25 !important;
}
.profile-role,
.profile-user-role {
    font-size: 0.7rem !important;
    color: #BFA598 !important;
    font-weight: 600 !important;
    margin-top: 2px !important;
    line-height: 1.2 !important;
}
a.btn-sidebar-logout,
.btn-sidebar-logout {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 32px !important;
    height: 32px !important;
    min-width: 32px !important;
    border-radius: 8px !important;
    color: #C9B8B0 !important;
    background: rgba(255, 255, 255, 0.05) !important;
    border: 1px solid rgba(255, 255, 255, 0.08) !important;
    transition: all 0.2s ease !important;
    cursor: pointer !important;
    text-decoration: none !important;
    flex-shrink: 0 !important;
    margin-left: auto !important;
}
a.btn-sidebar-logout:hover,
.btn-sidebar-logout:hover {
    color: #FF6B6B !important;
    background: rgba(239, 68, 68, 0.15) !important;
    border-color: rgba(239, 68, 68, 0.3) !important;
    transform: scale(1.05) !important;
}
a.btn-sidebar-logout svg,
.btn-sidebar-logout svg {
    stroke: currentColor !important;
    width: 17px !important;
    height: 17px !important;
}

/* Collapsed sidebar adjustments for footer */
body.sidebar-collapsed .sidebar-profile-box,
html.sidebar-preload-collapsed body .sidebar-profile-box {
    justify-content: center !important;
    padding: 6px 0 !important;
    background: transparent !important;
    border-color: transparent !important;
}
body.sidebar-collapsed .profile-info-col,
html.sidebar-preload-collapsed body .profile-info-col,
body.sidebar-collapsed .btn-sidebar-logout,
html.sidebar-preload-collapsed body .btn-sidebar-logout {
    display: none !important;
}
</style>
<aside class="sidebar" id="adminSidebar">
    <div>
        <div class="sidebar-header-row">
            <button type="button" class="btn-sidebar-toggle" id="sidebarToggleBtn" onclick="toggleAdminSidebar()" title="Buka / Tutup Sidebar (Ctrl+B)">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>
            <a href="index.php" class="sidebar-brand">
                <div class="brand-text-box">
                    <span class="brand-name">Donat Oyan</span>
                    <span class="brand-tagline">TOKO DONAT</span>
                </div>
            </a>
        </div>

        <nav class="sidebar-nav">
            <!-- ============================================== -->
            <!-- 1. OPERASIONAL / PENJUALAN                     -->
            <!-- ============================================== -->
            <div class="sidebar-section-header">
                <span>OPERASIONAL / PENJUALAN</span>
            </div>

            <!-- Dashboard -->
            <a href="index.php" class="sidebar-link <?php echo $currentAdminPage === 'index.php' ? 'active active-main' : ''; ?>" data-tooltip="Dashboard">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                <span>Dashboard</span>
            </a>

            <!-- Penjualan / Pesanan (Sub-menu: Daftar Pesanan, Pengantaran) -->
            <div class="sidebar-group <?php echo $isOrdersActive ? 'open active-parent' : ''; ?>" id="group-orders">
                <button type="button" class="sidebar-link sidebar-group-toggle" onclick="toggleSidebarGroup('group-orders')" data-tooltip="Penjualan / Pesanan">
                    <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
                    <span>Penjualan / Pesanan</span>
                    <svg class="chevron-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </button>
                <div class="sidebar-submenu">
                    <a href="kelola-pesanan.php" class="sidebar-sublink <?php echo $currentAdminPage === 'kelola-pesanan.php' ? 'active' : ''; ?>">
                        <span class="sub-dot"></span>
                        <span>Daftar Pesanan</span>
                    </a>
                    <a href="pengantaran.php" class="sidebar-sublink <?php echo $currentAdminPage === 'pengantaran.php' ? 'active' : ''; ?>">
                        <span class="sub-dot"></span>
                        <span>Pengantaran &amp; Kurir</span>
                    </a>
                </div>
            </div>

            <!-- Pelanggan & Promosi (CRM) (Sub-menu: Data Pelanggan, Voucher & Promosi) -->
            <div class="sidebar-group <?php echo $isCrmActive ? 'open active-parent' : ''; ?>" id="group-crm">
                <button type="button" class="sidebar-link sidebar-group-toggle" onclick="toggleSidebarGroup('group-crm')" data-tooltip="Pelanggan &amp; Promosi">
                    <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                    <span>Pelanggan &amp; Promosi</span>
                    <svg class="chevron-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </button>
                <div class="sidebar-submenu">
                    <a href="data-pelanggan.php" class="sidebar-sublink <?php echo $currentAdminPage === 'data-pelanggan.php' ? 'active' : ''; ?>">
                        <span class="sub-dot"></span>
                        <span>Data Pelanggan (CRM)</span>
                    </a>
                    <a href="promosi.php" class="sidebar-sublink <?php echo $currentAdminPage === 'promosi.php' ? 'active' : ''; ?>">
                        <span class="sub-dot"></span>
                        <span>Voucher &amp; Promosi</span>
                    </a>
                </div>
            </div>

            <!-- ============================================== -->
            <!-- 2. PRODUKSI & LOGISTIK                         -->
            <!-- ============================================== -->
            <div class="sidebar-section-header">
                <span>PRODUKSI &amp; LOGISTIK</span>
            </div>

            <!-- Katalog Produk -->
            <a href="kelola-produk.php" class="sidebar-link <?php echo $currentAdminPage === 'kelola-produk.php' ? 'active active-main' : ''; ?>" data-tooltip="Katalog Produk">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                <span>Katalog Produk</span>
            </a>

            <!-- Resep & Produksi (BOM) -->
            <a href="resep-produksi.php" class="sidebar-link <?php echo $currentAdminPage === 'resep-produksi.php' ? 'active active-main' : ''; ?>" data-tooltip="Resep &amp; Produksi">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4.5 3h15M6 3v16a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V3M6 14h12"/></svg>
                <span>Resep &amp; Produksi (BOM)</span>
            </a>

            <!-- Inventaris (Bahan Baku & Produk Jadi) -->
            <a href="inventaris.php" class="sidebar-link <?php echo $currentAdminPage === 'inventaris.php' ? 'active active-main' : ''; ?>" data-tooltip="Inventaris">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                <span>Inventaris Gudang</span>
            </a>

            <!-- Pengadaan & Pembelian Bahan Baku -->
            <a href="pengadaan.php" class="sidebar-link <?php echo $currentAdminPage === 'pengadaan.php' ? 'active active-main' : ''; ?>" data-tooltip="Pengadaan">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                <span>Pengadaan Bahan Baku</span>
            </a>

            <!-- ============================================== -->
            <!-- 3. KEUANGAN & ANALITIK                         -->
            <!-- ============================================== -->
            <div class="sidebar-section-header">
                <span>KEUANGAN &amp; ANALITIK</span>
            </div>

            <!-- Akuntansi & Buku Besar -->
            <a href="akuntansi.php" class="sidebar-link <?php echo $currentAdminPage === 'akuntansi.php' ? 'active active-main' : ''; ?>" data-tooltip="Akuntansi">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="3" y1="9" x2="21" y2="9"></line><line x1="9" y1="21" x2="9" y2="9"></line></svg>
                <span>Akuntansi &amp; Buku Besar</span>
            </a>

            <!-- Laporan Operasional -->
            <a href="laporan.php" class="sidebar-link <?php echo $currentAdminPage === 'laporan.php' ? 'active active-main' : ''; ?>" data-tooltip="Laporan">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                <span>Laporan Operasional</span>
            </a>

            <!-- ============================================== -->
            <!-- 4. SISTEM                                      -->
            <!-- ============================================== -->
            <div class="sidebar-section-header">
                <span>SISTEM</span>
            </div>

            <!-- Log Aktivitas & Keamanan -->
            <a href="log-aktivitas.php" class="sidebar-link <?php echo $currentAdminPage === 'log-aktivitas.php' ? 'active active-main' : ''; ?>" data-tooltip="Log Aktivitas">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                <span>Log Aktivitas</span>
            </a>

            <!-- Pengaturan Toko -->
            <a href="pengaturan.php" class="sidebar-link <?php echo $currentAdminPage === 'pengaturan.php' ? 'active active-main' : ''; ?>" data-tooltip="Pengaturan">
                <svg class="sidebar-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                <span>Pengaturan Toko</span>
            </a>
        </nav>
    </div>

    <!-- Sidebar Footer -->
    <div class="sidebar-footer">
        <div class="sidebar-profile-box" data-tooltip="<?php echo htmlspecialchars($adminDisplayName); ?> (Super Admin)">
            <div class="profile-avatar-circle"><?php echo $adminInitial; ?></div>
            <div class="profile-info-col">
                <div class="profile-name profile-user-name"><?php echo htmlspecialchars($adminDisplayName); ?></div>
                <div class="profile-role profile-user-role">Super Admin</div>
            </div>
            <a href="../logout.php" class="btn-sidebar-logout" title="Keluar">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            </a>
        </div>
    </div>
</aside>
<script>
if (typeof toggleSidebarGroup !== 'function') {
    function toggleSidebarGroup(groupId) {
        if (document.body.classList.contains('sidebar-collapsed')) {
            if (typeof toggleAdminSidebar === 'function') toggleAdminSidebar();
            setTimeout(function() {
                var grp = document.getElementById(groupId);
                if (grp) grp.classList.add('open');
            }, 150);
            return;
        }
        var grp = document.getElementById(groupId);
        if (grp) {
            grp.classList.toggle('open');
        }
    }
}
</script>
