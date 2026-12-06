<?php
if (!isset($pdo)) {
    require_once __DIR__ . '/../config/db.php';
}

// Fetch registered customers & active products
$customersList = $pdo->query("SELECT id, full_name, email, phone, address FROM users WHERE role = 'customer' OR role = 'user' ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$productsList = $pdo->query("SELECT id, name, price, stock, image_url FROM products ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!-- ========================================================================= -->
<!-- MODAL POPUP: INPUT PESANAN MANUAL (SUPER ADMIN / KASIR)                   -->
<!-- ========================================================================= -->
<div class="manual-order-overlay" id="manualOrderModalOverlay" onclick="handleManualOrderOverlayClick(event)">
    <div class="manual-order-card" id="manualOrderCard">
        
        <!-- Modal Header -->
        <div class="manual-order-header">
            <div style="display: flex; align-items: center; gap: 12px;">
                <div class="manual-order-icon-badge">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                </div>
                <div>
                    <h3 class="manual-order-title">Input Pesanan Manual</h3>
                    <p class="manual-order-subtitle">Super Admin / Transaksi Kasir Langsung</p>
                </div>
            </div>
            <button type="button" class="btn-close-manual-order" onclick="closeManualOrderModal()" title="Tutup Modal (Esc)">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>

        <!-- Modal Form Body -->
        <form id="formManualOrder" onsubmit="submitManualOrder(event)">
            <div class="manual-order-body">
                <!-- Inline Notification Alert Banner -->
                <div id="manualOrderAlert" style="display: none; padding: 12px 16px; border-radius: 10px; font-size: 0.88em; font-weight: 600; margin-bottom: 16px; align-items: center; gap: 10px;"></div>
                
                <!-- 1. PILIH PELANGGAN (DENGAN TAUTAN TAMBAH PELANGGAN) -->
                <div class="manual-order-section">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label for="orderCustomerSelect" style="font-weight: 700; color: #231815; font-size: 0.9em; display:flex; align-items:center; gap:6px;">
                            <span>Pilih Pelanggan</span>
                            <span style="color: #DC2626;">*</span>
                        </label>
                        <!-- Redirect directly to Add Customer page -->
                        <a href="data-pelanggan.php?open=add" target="_blank" class="btn-add-customer-link" title="Buka form pendaftaran pelanggan baru">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="12" y1="5" x2="12" y2="19"></line>
                                <line x1="5" y1="12" x2="19" y2="12"></line>
                            </svg>
                            <span>+ Tambah Pelanggan Baru</span>
                        </a>
                    </div>
                    
                    <select id="orderCustomerSelect" class="form-select-custom" onchange="handleCustomerSelectChange(this)" required>
                        <option value="">-- Cari / Pilih Pelanggan Terdaftar --</option>
                        <?php foreach ($customersList as $cust): ?>
                            <option value="<?php echo $cust['id']; ?>"
                                    data-name="<?php echo htmlspecialchars($cust['full_name']); ?>"
                                    data-email="<?php echo htmlspecialchars($cust['email']); ?>"
                                    data-phone="<?php echo htmlspecialchars($cust['phone'] ?? ''); ?>"
                                    data-address="<?php echo htmlspecialchars($cust['address'] ?? ''); ?>">
                                <?php echo htmlspecialchars($cust['full_name']); ?> &mdash; <?php echo htmlspecialchars($cust['email']); ?> <?php echo !empty($cust['phone']) ? '(' . htmlspecialchars($cust['phone']) . ')' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <div id="customerSelectedInfo" class="customer-selected-card" style="display: none;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <strong id="infoCustName" style="color: #231815;">-</strong>
                                <div id="infoCustContact" style="color: #718096; font-size: 0.85em; margin-top: 2px;">-</div>
                            </div>
                            <span class="badge-registered-cust">Pelanggan Aktif</span>
                        </div>
                    </div>
                </div>

                <!-- 2. PILIHAN MENU DONAT & QUANTITY -->
                <div class="manual-order-section">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <label style="font-weight: 700; color: #231815; font-size: 0.9em; display:flex; align-items:center; gap:6px;">
                            <span>Menu Donat yang Dipesan</span>
                            <span style="color: #DC2626;">*</span>
                        </label>
                        <button type="button" class="btn-add-item-row" onclick="addOrderItemRow()">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            <span>Tambah Donat Lain</span>
                        </button>
                    </div>

                    <!-- Container for dynamic product rows -->
                    <div id="orderItemsContainer" class="order-items-container">
                        <!-- Populated by JavaScript -->
                    </div>
                </div>

                <!-- 3. DETAIL PENGIRIMAN & PEMBAYARAN -->
                <div class="manual-order-section">
                    <div class="order-form-grid-2">
                        <!-- Metode Pengiriman -->
                        <div>
                            <label style="font-weight: 700; color: #231815; font-size: 0.88em; margin-bottom: 6px; display: block;">Metode Pengantaran</label>
                            <select id="orderShippingMethod" class="form-select-custom" onchange="handleShippingMethodChange(this)">
                                <option value="Ambil di Toko" data-cost="0">Ambil di Toko / Dine-in (Ongkir: Rp 0)</option>
                                <option value="Kurir Toko (Delivery)" data-cost="10000">Kurir Pengantaran (Ongkir: Rp 10.000)</option>
                            </select>
                        </div>

                        <!-- Metode Pembayaran -->
                        <div>
                            <label style="font-weight: 700; color: #231815; font-size: 0.88em; margin-bottom: 6px; display: block;">Metode Pembayaran</label>
                            <select id="orderPaymentMethod" class="form-select-custom">
                                <option value="Tunai di Kasir (Cash)">Tunai di Kasir (Cash)</option>
                                <option value="Transfer Bank / Virtual Account">Transfer Bank / Virtual Account</option>
                                <option value="QRIS (GoPay/ShopeePay)">QRIS (GoPay / ShopeePay)</option>
                            </select>
                        </div>
                    </div>

                    <div class="order-form-grid-2" style="margin-top: 12px;">
                        <!-- Status Pembayaran -->
                        <div>
                            <label style="font-weight: 700; color: #231815; font-size: 0.88em; margin-bottom: 6px; display: block;">Status Pembayaran</label>
                            <select id="orderPaymentStatus" class="form-select-custom">
                                <option value="paid" selected>Lunas (Paid)</option>
                                <option value="unpaid">Belum Lunas (Unpaid)</option>
                            </select>
                        </div>

                        <!-- Status Pesanan -->
                        <div>
                            <label style="font-weight: 700; color: #231815; font-size: 0.88em; margin-bottom: 6px; display: block;">Status Pesanan</label>
                            <select id="orderStatus" class="form-select-custom">
                                <option value="processing" selected>Diproses (Processing)</option>
                                <option value="delivered">Selesai (Delivered)</option>
                                <option value="pending">Menunggu (Pending)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Alamat Pengiriman -->
                    <div style="margin-top: 12px;">
                        <label style="font-weight: 700; color: #231815; font-size: 0.88em; margin-bottom: 6px; display: block;">Alamat / Lokasi Pengambilan</label>
                        <textarea id="orderShippingAddress" class="form-textarea-custom" rows="2" placeholder="Alamat lengkap penerima atau catatan meja kasir..."></textarea>
                    </div>
                </div>

                <!-- 4. RINGKASAN TOTAL TRANSAKSI -->
                <div class="order-summary-box">
                    <div class="summary-line">
                        <span>Subtotal Produk:</span>
                        <strong id="summarySubtotalText">Rp 0</strong>
                    </div>
                    <div class="summary-line">
                        <span>Biaya Pengantaran:</span>
                        <strong id="summaryShippingCostText">Rp 0</strong>
                    </div>
                    <div class="summary-total-line">
                        <span>Total Pembayaran:</span>
                        <span id="summaryGrandTotalText" class="total-highlight">Rp 0</span>
                    </div>
                </div>

            </div>

            <!-- Modal Footer Buttons -->
            <div class="manual-order-footer">
                <button type="button" class="btn-cancel-modal" onclick="closeManualOrderModal()">Batal</button>
                <button type="submit" class="btn-submit-order" id="btnSubmitManualOrder">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span>Simpan &amp; Proses Pesanan</span>
                </button>
            </div>
        </form>

    </div>
</div>

<style>
/* ========================================================================= */
/* CSS: MANUAL ORDER MODAL (POPUP INPUT PESANAN)                              */
/* ========================================================================= */
.manual-order-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(25, 15, 12, 0.65);
    backdrop-filter: blur(5px);
    -webkit-backdrop-filter: blur(5px);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 99999;
    padding: 16px;
    box-sizing: border-box;
    opacity: 0;
    transition: opacity 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    overflow-y: auto;
}

.manual-order-overlay.active {
    display: flex;
    opacity: 1;
}

.manual-order-card {
    background: #FFFFFF;
    width: 100%;
    max-width: 660px;
    height: 90vh;
    max-height: 780px;
    border-radius: 20px;
    box-shadow: 0 25px 60px rgba(35, 24, 21, 0.35);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    transform: translateY(12px) scale(0.98);
    transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    border: 1px solid rgba(255, 255, 255, 0.2);
}

#formManualOrder {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-height: 0;
    height: 100%;
    overflow: hidden;
}

.manual-order-overlay.active .manual-order-card {
    transform: translateY(0) scale(1);
}

.manual-order-header {
    background: #3B1E16;
    color: #FFFFFF;
    padding: 18px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-shrink: 0;
}

.manual-order-icon-badge {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.12);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #FFB399;
}

.manual-order-title {
    margin: 0;
    font-size: 1.15em;
    font-weight: 800;
    letter-spacing: -0.2px;
}

.manual-order-subtitle {
    margin: 2px 0 0 0;
    font-size: 0.78em;
    color: #D6CBC1;
}

.btn-close-manual-order {
    background: rgba(255, 255, 255, 0.08);
    border: none;
    color: #FFFFFF;
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-close-manual-order:hover {
    background: rgba(255, 255, 255, 0.22);
    transform: rotate(90deg);
}

.manual-order-body {
    padding: 20px 24px;
    overflow-y: auto !important;
    overflow-x: hidden;
    flex: 1 1 auto;
    min-height: 0;
    display: flex;
    flex-direction: column;
    gap: 16px;
    background: #FAF7F2;
    -webkit-overflow-scrolling: touch;
}

/* Custom scrollbar to ensure it is visible and easy to scroll */
.manual-order-body::-webkit-scrollbar {
    width: 8px;
}
.manual-order-body::-webkit-scrollbar-track {
    background: #F1ECE6;
    border-radius: 8px;
}
.manual-order-body::-webkit-scrollbar-thumb {
    background: #C4B5A5;
    border-radius: 8px;
}
.manual-order-body::-webkit-scrollbar-thumb:hover {
    background: #A08C7C;
}

.manual-order-section {
    background: #FFFFFF;
    border: 1px solid #EBE4DC;
    border-radius: 14px;
    padding: 16px 18px;
}

.btn-add-customer-link {
    font-size: 0.82em;
    font-weight: 700;
    color: #D95328;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 6px;
    background: #FFF3EC;
    border: 1px solid #FFDEC9;
    transition: all 0.2s;
}

.btn-add-customer-link:hover {
    background: #D95328;
    color: #FFFFFF;
    border-color: #D95328;
}

.form-select-custom, .form-textarea-custom {
    width: 100%;
    padding: 10px 14px;
    border: 1.5px solid #E2D9CF;
    border-radius: 10px;
    font-size: 0.88em;
    font-family: inherit;
    color: #231815;
    background: #FFFFFF;
    box-sizing: border-box;
    transition: all 0.2s;
    outline: none;
}

.form-select-custom:focus, .form-textarea-custom:focus {
    border-color: #3B1E16;
    box-shadow: 0 0 0 3px rgba(59, 30, 22, 0.12);
}

.customer-selected-card {
    margin-top: 10px;
    background: #F8F4EF;
    border-radius: 8px;
    padding: 10px 14px;
    border-left: 3px solid #3B1E16;
}

.badge-registered-cust {
    font-size: 0.72em;
    background: #E6F4EA;
    color: #137333;
    padding: 3px 8px;
    border-radius: 50px;
    font-weight: 700;
}

.order-items-container {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.order-item-row {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #FAF7F2;
    padding: 8px 12px;
    border-radius: 10px;
    border: 1px solid #EDE6DD;
}

.item-select-col {
    flex: 1;
}

.item-qty-col {
    width: 80px;
}

.item-qty-input {
    width: 100%;
    padding: 8px;
    text-align: center;
    border: 1px solid #D5CAC0;
    border-radius: 8px;
    font-size: 0.9em;
    font-weight: 700;
    background: #FFFFFF;
    color: #231815;
    box-sizing: border-box;
}

.item-subtotal-col {
    min-width: 95px;
    text-align: right;
    font-size: 0.88em;
    font-weight: 700;
    color: #231815;
}

.btn-remove-row {
    background: transparent;
    border: none;
    color: #A0AEC0;
    cursor: pointer;
    padding: 6px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
}

.btn-remove-row:hover {
    color: #DC2626;
    background: #FEE2E2;
}

.btn-add-item-row {
    background: #3B1E16;
    color: #FFFFFF;
    border: none;
    font-size: 0.8em;
    font-weight: 700;
    padding: 5px 12px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-add-item-row:hover {
    background: #5D3528;
    transform: translateY(-1px);
}

.order-form-grid-2 {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}

.order-summary-box {
    background: #FFFFFF;
    border: 1.5px dashed #D5CAC0;
    border-radius: 12px;
    padding: 14px 18px;
}

.summary-line {
    display: flex;
    justify-content: space-between;
    font-size: 0.88em;
    color: #718096;
    margin-bottom: 6px;
}

.summary-total-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 8px;
    border-top: 1px solid #EBE4DC;
    font-size: 1.05em;
    font-weight: 800;
    color: #231815;
}

.total-highlight {
    font-size: 1.25em;
    color: #D95328;
}

.manual-order-footer {
    padding: 16px 24px;
    background: #FFFFFF;
    border-top: 1px solid #EBE4DC;
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    flex-shrink: 0;
}

.btn-cancel-modal {
    padding: 10px 20px;
    background: #F1ECE6;
    color: #554540;
    border: none;
    border-radius: 10px;
    font-size: 0.88em;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-cancel-modal:hover {
    background: #E2DAD1;
}

.btn-submit-order {
    padding: 10px 24px;
    background: #D95328;
    color: #FFFFFF;
    border: none;
    border-radius: 10px;
    font-size: 0.88em;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    box-shadow: 0 4px 12px rgba(217, 83, 40, 0.3);
    transition: all 0.2s;
}

.btn-submit-order:hover {
    background: #C4431B;
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(217, 83, 40, 0.4);
}
</style>

<script>
// Registered products cache for dynamic row creation
const ALL_PRODUCTS = <?php echo json_encode($productsList); ?>;

function openManualOrderModal() {
    const overlay = document.getElementById('manualOrderModalOverlay');
    if (!overlay) return;
    
    // Reset form
    document.getElementById('formManualOrder').reset();
    document.getElementById('customerSelectedInfo').style.display = 'none';
    
    // Clear product rows and add first default row
    const container = document.getElementById('orderItemsContainer');
    container.innerHTML = '';
    addOrderItemRow();
    
    // Set default shipping method
    const shipSelect = document.getElementById('orderShippingMethod');
    if (shipSelect) shipSelect.value = "Ambil di Toko";
    handleShippingMethodChange(shipSelect);
    
    // Show modal
    overlay.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeManualOrderModal() {
    const overlay = document.getElementById('manualOrderModalOverlay');
    if (overlay) {
        overlay.classList.remove('active');
        document.body.style.overflow = '';
    }
    const alertBox = document.getElementById('manualOrderAlert');
    if (alertBox) {
        alertBox.style.display = 'none';
        alertBox.innerHTML = '';
    }
}

function handleManualOrderOverlayClick(e) {
    if (e.target.id === 'manualOrderModalOverlay') {
        closeManualOrderModal();
    }
}

// Keyboard ESC to close
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeManualOrderModal();
    }
});

// Auto-fill customer address and contact
function handleCustomerSelectChange(select) {
    const selectedOpt = select.options[select.selectedIndex];
    const infoCard = document.getElementById('customerSelectedInfo');
    const addressField = document.getElementById('orderShippingAddress');
    
    if (select.value) {
        const name = selectedOpt.getAttribute('data-name') || '-';
        const email = selectedOpt.getAttribute('data-email') || '-';
        const phone = selectedOpt.getAttribute('data-phone') || '';
        const address = selectedOpt.getAttribute('data-address') || '';
        
        document.getElementById('infoCustName').textContent = name;
        document.getElementById('infoCustContact').textContent = email + (phone ? ' • ' + phone : '');
        infoCard.style.display = 'block';
        
        if (address && (!addressField.value || addressField.value.trim() === 'Ambil Langsung di Toko')) {
            addressField.value = address;
        }
    } else {
        infoCard.style.display = 'none';
    }
}

// Shipping method change handler
function handleShippingMethodChange(select) {
    const selectedOpt = select.options[select.selectedIndex];
    const cost = parseFloat(selectedOpt.getAttribute('data-cost') || 0);
    const addressField = document.getElementById('orderShippingAddress');
    
    if (select.value === 'Ambil di Toko' && (!addressField.value || addressField.value.trim() === '')) {
        addressField.value = 'Ambil Langsung di Toko';
    } else if (select.value !== 'Ambil di Toko' && addressField.value === 'Ambil Langsung di Toko') {
        addressField.value = '';
    }
    
    calculateOrderTotals();
}

// Dynamic Item Rows
function addOrderItemRow() {
    const container = document.getElementById('orderItemsContainer');
    const rowId = 'itemRow_' + Date.now() + '_' + Math.floor(Math.random() * 1000);
    
    let optionsHtml = '<option value="">-- Pilih Donat / Minuman --</option>';
    ALL_PRODUCTS.forEach(p => {
        const stockLabel = p.stock > 0 ? `(Stok: ${p.stock})` : '(Habis)';
        optionsHtml += `<option value="${p.id}" data-price="${p.price}" data-stock="${p.stock}">
            ${p.name} - Rp ${parseInt(p.price).toLocaleString('id-ID')} ${stockLabel}
        </option>`;
    });
    
    const row = document.createElement('div');
    row.className = 'order-item-row';
    row.id = rowId;
    row.innerHTML = `
        <div class="item-select-col">
            <select class="form-select-custom item-prod-select" onchange="calculateOrderTotals()" required style="padding: 7px 10px; font-size: 0.85em;">
                ${optionsHtml}
            </select>
        </div>
        <div class="item-qty-col">
            <input type="number" class="item-qty-input" min="1" max="999" value="1" oninput="calculateOrderTotals()" onchange="calculateOrderTotals()" title="Jumlah">
        </div>
        <div class="item-subtotal-col" id="${rowId}_subtotal">
            Rp 0
        </div>
        <button type="button" class="btn-remove-row" onclick="removeOrderItemRow('${rowId}')" title="Hapus Item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="3 6 5 6 21 6"></polyline>
                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
            </svg>
        </button>
    `;
    
    container.appendChild(row);
    calculateOrderTotals();
}

function showModalAlert(message, type = 'error') {
    const alertBox = document.getElementById('manualOrderAlert');
    if (!alertBox) return;
    alertBox.style.display = 'flex';
    if (type === 'error') {
        alertBox.style.background = '#FEE2E2';
        alertBox.style.color = '#B91C1C';
        alertBox.style.border = '1px solid #FCA5A5';
        alertBox.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg><span>' + message + '</span>';
    } else {
        alertBox.style.background = '#DCFCE7';
        alertBox.style.color = '#15803D';
        alertBox.style.border = '1px solid #86EFAC';
        alertBox.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><polyline points="20 6 9 17 4 12"></polyline></svg><span>' + message + '</span>';
    }
    alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function removeOrderItemRow(rowId) {
    const container = document.getElementById('orderItemsContainer');
    if (container.children.length <= 1) {
        showModalAlert('Pesanan harus memiliki minimal 1 item menu!', 'error');
        return;
    }
    const target = document.getElementById(rowId);
    if (target) {
        target.remove();
        calculateOrderTotals();
    }
}

// Calculate totals dynamically
function calculateOrderTotals() {
    const rows = document.querySelectorAll('.order-item-row');
    let subtotal = 0;
    
    rows.forEach(row => {
        const select = row.querySelector('.item-prod-select');
        const qtyInput = row.querySelector('.item-qty-input');
        const subtotalCol = row.querySelector('.item-subtotal-col');
        
        const selectedOpt = select.options[select.selectedIndex];
        const price = parseFloat(selectedOpt.getAttribute('data-price') || 0);
        const qty = parseInt(qtyInput.value) || 1;
        
        const rowTotal = price * qty;
        subtotal += rowTotal;
        
        subtotalCol.textContent = 'Rp ' + rowTotal.toLocaleString('id-ID');
    });
    
    // Shipping cost
    const shipSelect = document.getElementById('orderShippingMethod');
    let shippingCost = 0;
    if (shipSelect) {
        const selectedShip = shipSelect.options[shipSelect.selectedIndex];
        shippingCost = parseFloat(selectedShip.getAttribute('data-cost') || 0);
    }
    
    const grandTotal = subtotal + shippingCost;
    
    document.getElementById('summarySubtotalText').textContent = 'Rp ' + subtotal.toLocaleString('id-ID');
    document.getElementById('summaryShippingCostText').textContent = 'Rp ' + shippingCost.toLocaleString('id-ID');
    document.getElementById('summaryGrandTotalText').textContent = 'Rp ' + grandTotal.toLocaleString('id-ID');
}

// Submit Manual Order
function submitManualOrder(e) {
    e.preventDefault();
    
    const customerSelect = document.getElementById('orderCustomerSelect');
    const customerId = customerSelect.value;
    if (!customerId) {
        showModalAlert('Harap pilih nama pelanggan terlebih dahulu!', 'error');
        customerSelect.focus();
        return;
    }
    
    const rows = document.querySelectorAll('.order-item-row');
    const items = [];
    
    for (let row of rows) {
        const select = row.querySelector('.item-prod-select');
        const qtyInput = row.querySelector('.item-qty-input');
        const prodId = select.value;
        const qty = parseInt(qtyInput.value) || 1;
        
        if (!prodId) {
            showModalAlert('Harap pilih menu donat pada setiap baris item pesanan!', 'error');
            select.focus();
            return;
        }
        items.push({ product_id: prodId, qty: qty });
    }
    
    if (items.length === 0) {
        showModalAlert('Harap masukkan minimal 1 produk donat!', 'error');
        return;
    }
    
    const shipSelect = document.getElementById('orderShippingMethod');
    const shippingMethod = shipSelect.value;
    const shippingCost = parseFloat(shipSelect.options[shipSelect.selectedIndex].getAttribute('data-cost') || 0);
    const shippingAddress = document.getElementById('orderShippingAddress').value.trim() || 'Ambil di Toko';
    const paymentMethod = document.getElementById('orderPaymentMethod').value;
    const paymentStatus = document.getElementById('orderPaymentStatus').value;
    const orderStatus = document.getElementById('orderStatus').value;
    
    const submitBtn = document.getElementById('btnSubmitManualOrder');
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span>Memproses Pesanan...</span>';
    
    const formData = new FormData();
    formData.append('customer_id', customerId);
    formData.append('shipping_method', shippingMethod);
    formData.append('shipping_address', shippingAddress);
    formData.append('shipping_cost', shippingCost);
    formData.append('payment_method', paymentMethod);
    formData.append('payment_status', paymentStatus);
    formData.append('order_status', orderStatus);
    formData.append('items', JSON.stringify(items));
    
    fetch('api-pesanan-baru.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showModalAlert(data.message || 'Pesanan berhasil dibuat! Memperbarui halaman...', 'success');
            setTimeout(() => {
                closeManualOrderModal();
                window.location.reload();
            }, 1200);
        } else {
            showModalAlert('Gagal membuat pesanan: ' + data.message, 'error');
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }
    })
    .catch(err => {
        console.error(err);
        showModalAlert('Terjadi kesalahan koneksi server saat menyimpan pesanan.', 'error');
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    });
}
</script>
