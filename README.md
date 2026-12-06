# DOKUMENTASI ARSITEKTUR ERP, AUDIT INTEGRASI DATABASE, & PANDUAN MODUL
## SISTEM MANAJEMEN TOKO DONAT OYAN (DONUT SHOP 2)

Dokumen ini berisi penjelasan mendalam mengenai **cara kerja setiap modul ERP**, **alur logika antar modul**, **perbedaan analitik operasional vs akuntansi**, **audit menyeluruh integrasi database**, serta **daftar detail fitur yang masih dummy/mock/belum terhubung**.

---

## DAFTAR ISI
1. [Cara Kerja & Alur Logika Setiap Modul ERP](#1-cara-kerja--alur-logika-setiap-modul-erp)
   - [1.1 Modul Pengantaran & Kurir (Delivery Management)](#11-modul-pengantaran--kurir-delivery-management)
   - [1.2 Modul Resep & Produksi (BOM - Bill of Materials)](#12-modul-resep--produksi-bom---bill-of-materials)
   - [1.3 Modul Inventaris & Gudang (Warehouse & Stock Management)](#13-modul-inventaris--gudang-warehouse--stock-management)
   - [1.4 Modul Pengadaan (Purchasing / SCM)](#14-modul-pengadaan-purchasing--scm)
   - [1.5 Modul Akuntansi Penuh & Buku Besar (General Ledger ERP)](#15-modul-akuntansi-penuh--buku-besar-general-ledger-erp)
2. [Perbedaan Alur Logika & Output: Akuntansi vs Laporan Operasional](#2-perbedaan-alur-logika--output-akuntansi-vs-laporan-operasional)
3. [Audit Integrasi Database & Keterhubungan Antar-Modul](#3-audit-integrasi-database--keterhubungan-antar-modul)
   - [3.1 Alur Transaksi yang SUDAH Terintegrasi Otomatis](#31-alur-transaksi-yang-sudah-terintegrasi-otomatis)
   - [3.2 Alur Transaksi yang Masih Terputus (Integration Gaps)](#32-alur-transaksi-yang-masih-terputus-integration-gaps)
4. [Daftar Bagian yang Salah, Masih Dummy, atau Hanya Tampilan](#4-daftar-bagian-yang-salah-masih-dummy-atau-hanya-tampilan)
5. [Audit Modul Pengaturan: Apakah Otomatis Berubah di Semua Halaman?](#5-audit-modul-pengaturan-apakah-otomatis-berubah-di-semua-halaman)
6. [Rekomendasi Rencana Aksi Perbaikan (Action Plan)](#6-rekomendasi-rencana-aksi-perbaikan-action-plan)

---

## 1. CARA KERJA & ALUR LOGIKA SETIAP MODUL ERP

### 1.1 Modul Pengantaran & Kurir (Delivery Management)
**File Terkait:** `admin/pengantaran.php`, `account.php`, `orders` (Database Table)

#### A. Alur Kerja (Workflow):
1. **Penerimaan Pesanan:**
   - Pelanggan melakukan pemesanan dengan opsi `delivery` melalui halaman `checkout.php`.
   - Data tersimpan di tabel `orders` dengan kolom `shipping_method = 'delivery'`, `delivery_status = 'pending_courier'`, dan alamat lengkap pengantaran pada `shipping_address`.
2. **Penugasan Kurir (Dispatch Courier):**
   - Di halaman `admin/pengantaran.php`, admin melihat daftar pesanan siap antar pada tab *Menunggu Kurir*.
   - Admin mengisi form keberangkatan kurir: Nama Kurir, Nomor Telepon/WhatsApp Kurir, Nomor Resi/Tracking, serta Catatan Pengantaran.
   - Status diperbarui menjadi:
     - `orders.delivery_status = 'on_the_way'`
     - `orders.dispatched_at = NOW()`
     - `orders.status = 'processing'`
3. **Pelacakan Live oleh Pelanggan (Live Delivery Tracker):**
   - Pelanggan membuka tab *Riwayat Pesanan* di `account.php`.
   - Muncul visual pelacak progres 4-tahap secara real-time:
     1. **Pesanan Diterima:** Waktu pesanan dibuat (`created_at`).
     2. **Disiapkan Dapur:** Status dipanggang di dapur gerai.
     3. **Kurir di Jalan:** Menampilkan nama kurir, nomor kontak kurir, dan jam keberangkatan (`dispatched_at`).
     4. **Pesanan Tiba:** Menampilkan status selesai dan waktu tiba.
4. **Konfirmasi Penerimaan:**
   - **Oleh Pelanggan:** Saat kurir tiba, pelanggan dapat menekan tombol hijau *"Konfirmasi Pesanan Diterima"* di `account.php`.
   - **Oleh Admin:** Admin dapat menekan tombol *"Konfirmasi Diterima"* di `admin/pengantaran.php` dengan memasukkan nama penerima (`received_by`).
   - Status pesanan berubah menjadi `delivery_status = 'delivered'`, `status = 'delivered'`, `payment_status = 'paid'`, dan `delivered_at = NOW()`.

---

### 1.2 Modul Resep & Produksi (BOM - Bill of Materials)
**File Terkait:** `admin/resep-produksi.php`, `product_recipes`, `production_runs`, `production_run_materials`, `raw_materials`, `products`

#### A. Alur Kerja (Workflow):
1. **Penyusunan Formula Resep (BOM):**
   - Admin memilih produk donat jadi (dari tabel `products`).
   - Admin memasukkan daftar bahan baku (dari tabel `raw_materials`) beserta takaran per 1 pcs donat (misal: Tepung Terigu 0.05 kg, Mentega 0.015 kg, Cokelat Glaze 0.02 kg).
   - Data tersimpan di tabel `product_recipes`.
   - Sistem langsung mengkalkulasi **HPP Standar Bahan Baku per Donat** secara otomatis berdasarkan `(takaran × cost_per_unit)` bahan baku.
2. **Perencanaan & Validasi Batch Produksi:**
   - Bagian dapur/admin membuka form *Mulai Batch Produksi*.
   - Memilih produk donat dan jumlah pcs yang ingin diproduksi (misal: 100 pcs).
   - Sistem membaca formula resep dan mengalikan kebutuhan bahan:
     $$\text{Kebutuhan Total} = \text{Takaran per Pcs} \times \text{Target Jumlah Donat}$$
   - **Pengecekan Stok Gudang (Stock Availability Check):** Sistem mengecek `raw_materials.current_stock`. Jika ada 1 saja bahan yang kurang, proses langsung dibatalkan (*abort transaction*) dengan memunculkan pesan error spesifik bahan apa yang kurang.
3. **Eksekusi Batch Baking (Dapur Berjalan):**
   - Jika stok cukup, sistem menerbitkan nomor batch unik: `BATCH-YYYYMMDD-XXX`.
   - Mencatat ke tabel `production_runs` (target produksi, actual hasil, jumlah donat rusak/waste, total biaya bahan, nama chef baker).
   - Menyimpan rincian pemakaian bahan ke `production_run_materials`.
4. **Dampak Otomatis ke Inventaris & Akuntansi:**
   - **Stok Bahan Baku Berkurang:** `raw_materials.current_stock` dipotong otomatis, mutasi dicatat ke `stock_movements` (`production_raw_deduct`).
   - **Stok Donat Jadi Bertambah:** `products.stock` bertambah sesuai donat matang yang dihasilkan, mutasi dicatat ke `stock_movements` (`production_finished_add`).
   - **Jurnal Otomatis Terbit:** Sistem menerbitkan Jurnal Umum Akuntansi:
     - **Debit:** Akun `1130` (Persediaan Donat Jadi) = Sebesar Total Biaya Batch.
     - **Kredit:** Akun `1140` (Persediaan Bahan Baku) = Sebesar Total Biaya Batch.

---

### 1.3 Modul Inventaris & Gudang (Warehouse & Stock Management)
**File Terkait:** `admin/inventaris.php`, `raw_materials`, `products`, `stock_movements`, `stock_opname`, `stock_opname_items`

#### A. Alur Kerja (Workflow):
1. **Monitoring Stok Ganda (Dual-Inventory Tracking):**
   - Memantau stok **Produk Donat Jadi** (satuan pcs, siap dijual di etalase) dan **Bahan Baku Dapur** (satuan kg, liter, butir, gram).
   - Peringatan dini (*Low Stock Alert*): Jika `current_stock <= min_stock_alert`, sistem menandai dengan badge merah *"Stok Menipis / Perlu Pengadaan"*.
2. **Penyesuaian Manual (Manual In & Waste):**
   - Admin dapat menambah stok manual (*Stock In*) atau mencatat donat/bahan yang rusak/kadaluarsa (*Waste/Damage*).
   - Setiap mutasi wajib mengisi catatan keterangan, nomor referensi, dan kuantitas.
3. **Stock Opname Fisik (Audit Berkala):**
   - Tim gudang melakukan perhitungan fisik riil di rak/chiller.
   - Menginput hasil hitungan fisik ke form *Stock Opname*.
   - Sistem membandingkan `system_stock` vs `physical_stock` dan menghitung `difference` (selisih lebih/kurang).
   - Menyimpan dokumen opname ke `stock_opname` & `stock_opname_items`.
   - Mengoreksi stok sistem secara otomatis agar sama persis dengan angka fisik riil.
4. **Buku Mutasi Stok (Audit Trail):**
   - Setiap perubahan stok dari manapun (penjualan kasir, produksi dapur, penerimaan supplier, opname, waste) tercatat kronologis di tabel `stock_movements` lengkap dengan `previous_stock`, `new_stock`, `reference_no`, dan waktu kejadian.

---

### 1.4 Modul Pengadaan (Purchasing / SCM)
**File Terkait:** `admin/pengadaan.php`, `suppliers`, `purchase_orders`, `purchase_order_items`, `raw_materials`, `accounting_accounts`

#### A. Alur Kerja (Workflow):
1. **Master Vendor / Supplier:**
   - Pendataan vendor bahan baku di tabel `suppliers` (nama PT/toko, PIC, telepon, email, alamat, kategori bahan).
2. **Penerbitan Purchase Order (PO):**
   - Admin memilih supplier dan memilih bahan baku yang stoknya menipis.
   - Memasukkan kuantitas pesanan dan harga beli per unit.
   - Sistem menerbitkan Purchase Order resmi dengan nomor `PO-YYYYMMDD-XXX` berstatus `ordered` (Dipesan).
   - Rincian item disimpan di tabel `purchase_order_items`.
3. **Penerimaan Barang (*Receiving & Auto-Stock In*):**
   - Ketika kiriman bahan baku dari vendor tiba di toko, admin mengklik tombol *"Terima Barang"* di `admin/pengadaan.php`.
   - Sistem secara otomatis:
     1. Mengubah status PO menjadi `received` dengan waktu `received_date = NOW()`.
     2. Menambah kuantitas bahan ke tabel `raw_materials.current_stock`.
     3. Mencatat mutasi masuk bertipe `'in'` ke tabel `stock_movements` dengan referensi nomor PO.
     4. Menerbitkan **Jurnal Akuntansi Pengadaan**:
        - **Debit:** Akun `1140` (Persediaan Bahan Baku) = Sebesar Nilai PO.
        - **Kredit:** Akun `2110` (Hutang Usaha Supplier) = Sebesar Nilai PO.

---

### 1.5 Modul Akuntansi Penuh & Buku Besar (General Ledger ERP)
**File Terkait:** `admin/akuntansi.php`, `includes/accounting.php`, `accounting_accounts`, `journal_entries`, `journal_entry_lines`

#### A. Alur Kerja (Workflow):
1. **Bagan Akun Standar Usaha (Chart of Accounts - COA):**
   - Menggunakan 17 akun standar industri bakery yang dibagi ke 5 kelompok akun:
     - `1000 - AKTIVA (ASET)`: Kas Toko (1110), Bank Midtrans (1120), Persediaan Donat Jadi (1130), Persediaan Bahan Baku (1140), Persediaan Kemasan (1150).
     - `2000 - KEWAJIBAN (HUTANG)`: Hutang Usaha Supplier (2110), Beban Akrual Yang Masih Harus Dibayar (2120).
     - `3000 - EKUITAS (MODAL)`: Modal Pemilik (3110), Laba Ditahan (3210).
     - `4000 - PENDAPATAN`: Penjualan Donat (4110), Pendapatan Ongkos Kirim (4120).
     - `5000 - BEBAN USAHA`: Biaya Bahan Terjual/HPP (5110), Beban Gaji Karyawan (5210), Beban Sewa Gerai (5220), Beban Listrik & Gas Dapur (5230), Beban Operasional Lainnya (5240).
2. **Mesin Jurnal Berpasangan (Double-Entry Engine):**
   - Setiap kali terjadi transaksi di sistem, fungsi `postJournalEntry()` dijalankan.
   - **Validasi Keseimbangan Mutlak:** Total Debit harus bernilai sama persis dengan Total Kredit ($$\sum \text{Debit} = \sum \text{Kredit}$$). Jika selisih $> 0.05$, jurnal ditolak oleh sistem untuk mencegah pembukuan rusak.
   - Nomor bukti jurnal diterbitkan otomatis berurutan: `JV-YYYYMM-XXXX`.
3. **Buku Besar per Akun (General Ledger):**
   - Menghitung mutasi debit & kredit serta saldo berjalan (*running balance*) per akun berdasarkan saldo normalnya:
     - Akun Aktiva & Beban: Saldo Normal = **Debit** ($$\text{Saldo} = \sum \text{Debit} - \sum \text{Kredit}$$).
     - Akun Kewajiban, Ekuitas, Pendapatan: Saldo Normal = **Kredit** ($$\text{Saldo} = \sum \text{Kredit} - \sum \text{Debit}$$).
4. **Laporan Laba Rugi Operasional (Income Statement):**
   - **Pendapatan Bersih:** Penjualan Donat (4110) + Ongkir (4120).
   - **Dikurangi HPP (COGS):** Biaya Bahan Baku Terjual (5110).
   - **= Laba Kotor (Gross Profit)**.
   - **Dikurangi Beban Operasional:** Gaji (5210) + Sewa (5220) + Utilitas Dapur (5230) + Lainnya (5240).
   - **= Laba Bersih Tahun Berjalan (Net Income)**.
5. **Neraca Keuangan (Balance Sheet):**
   - Menyajikan posisi keuangan:
     $$\text{Total Aktiva (Aset)} = \text{Total Kewajiban (Hutang)} + \text{Total Ekuitas (Modal + Laba Berjalan)}$$
   - Sistem memvalidasi keseimbangan (*Neraca Seimbang / Balance*). Jika ada selisih, indikator merah langsung menyala.

---

## 2. PERBEDAAN ALUR LOGIKA & OUTPUT: AKUNTANSI VS LAPORAN OPERASIONAL

Banyak pemilik usaha pemula menyamakan "Laporan Penjualan" dengan "Akuntansi". Di Donat Oyan, kedua modul ini memiliki peran yang sangat berbeda:

| Parameter Evaluasi | Laporan Operasional (`admin/laporan.php`) | Akuntansi & Buku Besar (`admin/akuntansi.php`) |
| :--- | :--- | :--- |
| **Fokus Utama** | Aktivitas komersial, volume kasir, dan tren penjualan produk donat. | Posisi keuangan menyeluruh perusahaan (Aset, Hutang, Modal, Laba Riil). |
| **Sumber Data** | Tabel operasional: `orders`, `order_items`, `products`, `users`. | Tabel finansial: `accounting_accounts`, `journal_entries`, `journal_entry_lines`. |
| **Metode Pencatatan** | *Single-stream aggregate* (Penjumlahan nilai uang dari tabel pesanan). | *Double-entry bookkeeping* (Pencatatan dua sisi debit & kredit seimbang). |
| **Perhitungan Biaya** | Hanya menghitung omset kotor dan rata-rata belanja (AOV). Tidak menghitung biaya bahan dapur. | Menghitung HPP riil berbasis resep BOM, biaya overhead (listrik/gaji), dan depresiasi. |
| **Konsep Transaksi** | Mencatat transaksi yang berstatus `delivered` atau `processing`. | Mencatat mutasi kas, mutasi persediaan gudang, timbulnya hutang supplier, dan laba rugi. |
| **Output / Laporan** | 1. Grafik omset mingguan/bulanan.<br>2. Donat paling laris (*Best Sellers*).<br>3. Distribusi metode pembayaran (QRIS vs Tunai).<br>4. Jumlah pesanan berhasil vs batal.<br>5. Cetak rekap kasir (`cetak-laporan.php`). | 1. Bagan Akun Bisnis (COA 17 Akun).<br>2. Jurnal Umum Transaksi (General Journal).<br>3. Buku Besar Pembantu per Akun (Ledger).<br>4. Laporan Laba Rugi Formal (Income Statement).<br>5. Neraca Keuangan (Balance Sheet: Aktiva = Pasiva).<br>6. Ekspor CSV Pembukuan Keuangan. |
| **Pengguna Utama** | Supervisor Toko, Kasir, Manager Pemasaran. | Pemilik Usaha (Owner), Super Admin, Akuntan, Auditor Pajak. |

---

## 3. AUDIT INTEGRASI DATABASE & KETERHUBUNGAN ANTAR-MODUL

Berikut hasil audit menyeluruh mengenai bagian yang sudah terhubung dengan benar di database MySQL dan bagian yang integrasinya masih terputus.

### 3.1 Alur Transaksi yang SUDAH Terintegrasi Otomatis
✅ **Checkout Tunai Pelanggan (`process_checkout.php`):**
- Memotong stok donat di `products.stock` secara langsung.
- Mencatat mutasi keluar (`sale_out`) di tabel `stock_movements`.
- Mengosongkan keranjang belanja di `cart`.
- Menerbitkan jurnal pendapatan & HPP di `journal_entries` jika memilih pembayaran tunai/cash.
- Mencatat log aktivitas ke `activity_logs`.

✅ **Pembatalan Pesanan oleh Admin (`admin/kelola-pesanan.php`):**
- Jika pesanan dibatalkan (`status = 'cancelled'`), stok donat yang tadinya dipesan otomatis dikembalikan ke `products.stock`.
- Mencatat mutasi pengembalian (`cancel_return`) ke tabel `stock_movements`.

✅ **Batch Produksi Donat (`admin/resep-produksi.php`):**
- Memvalidasi kecukupan stok bahan baku di gudang.
- Memotong stok bahan baku di `raw_materials.current_stock`.
- Menambah stok donat matang di `products.stock`.
- Mencatat mutasi bahan baku dan produk jadi ke `stock_movements`.
- Menerbitkan jurnal mutasi persediaan (Debit Donat Jadi, Kredit Bahan Baku).

✅ **Penerimaan Purchase Order Supplier (`admin/pengadaan.php`):**
- Saat barang diterima, kuantitas otomatis ditambahkan ke `raw_materials.current_stock`.
- Mencatat mutasi masuk ke `stock_movements`.
- Menerbitkan jurnal hutang pembelian (Debit Persediaan Bahan Baku, Kredit Hutang Usaha).

---

### 3.2 Alur Transaksi yang Masih Terputus (Integration Gaps)
Berikut adalah titik temu logika bisnis yang **belum terhubung otomatis**:

1. **Konfirmasi Pengantaran via `admin/pengantaran.php` Belum Menerbitkan Jurnal Penjualan:**
   - Saat admin menekan *"Selesaikan Pengantaran (confirm_delivered)"*, status pesanan berubah menjadi `delivered` dan `payment_status = 'paid'`, namun fungsi `recordSaleJournal()` **tidak dipanggil**. Akibatnya, penjualan yang diselesaikan lewat menu kurir tidak otomatis tercatat di Jurnal Akuntansi.
2. **Konfirmasi Pesanan Diterima oleh Pelanggan di `account.php` Belum Menerbitkan Jurnal:**
   - Saat pelanggan menekan *"Konfirmasi Pesanan Diterima (customer_confirm_received)"*, pesanan berubah menjadi `delivered` dan `paid`, namun **tidak memicu** `recordSaleJournal()`.
3. **Pembayaran Midtrans Berhasil (`midtrans_notification.php` & `sync_midtrans.php`) Belum Menerbitkan Jurnal:**
   - Webhook notifikasi Midtrans mengubah status menjadi `processing` dan `payment_status = 'paid'`, namun **tidak memanggil** `recordSaleJournal()`.
4. **Pembatalan / Expire Pesanan via Midtrans Belum Mengembalikan Stok Donat:**
   - Di `midtrans_notification.php` dan `admin/sync_midtrans.php`, saat pesanan online kedaluwarsa atau dibatalkan oleh gateway (`status = 'cancelled'`), stok donat yang sudah dipotong saat checkout **tidak dikembalikan** ke `products.stock` (berbeda dengan pembatalan manual di `kelola-pesanan.php` yang sudah ada rollback).
5. **Selisih Opname / Barang Rusak (Waste) Belum Masuk Jurnal Akuntansi:**
   - Di `admin/inventaris.php`, pencatatan barang rusak/waste dan selisih stock opname sudah memotong stok fisik di `products` / `raw_materials` dan tercatat di `stock_movements`, namun **belum dibuatkan jurnal biaya kerugian persediaan** (Akun 5240 Beban Operasional Lainnya).

---

## 4. DAFTAR BAGIAN YANG SALAH, MASIH DUMMY, ATAU HANYA TAMPILAN

Berikut audit mendalam mengenai elemen-elemen yang **hanya tampilan (mock UI)** atau **data palsu**:

### A. Modul Pengaturan Toko & Konfigurasi (`admin/pengaturan.php`)
- **Status:** **TERISOLASI DARI HALAMAN UTAMA**.
- **Deskripsi:** Form di `admin/pengaturan.php` berhasil menyimpan data ke tabel `settings`. Namun, halaman-halaman customer (`header.php`, `footer.php`, `contact.php`, `about.php`, `checkout.php`) **tidak membaca tabel `settings` sama sekali**, melainkan memakai teks yang ditulis mati (*hardcoded*).

### B. Modul Kupon & Voucher Promosi (`admin/promosi.php`)
- **Status:** **TIDAK ADA INTEGRASI FORM DI CHECKOUT (DUMMY FITUR)**.
- **Deskripsi:** Admin bisa membuat, mengedit, dan menghapus kode promo di `admin/promosi.php` (tabel `coupons`). Tetapi di halaman `checkout.php` dan `process_checkout.php`, **sama sekali tidak ada kolom input kode voucher**, tidak ada pengecekan kuota kupon, dan tidak ada pengurangan total belanja dari kupon.

### C. Halaman Kontak Kami (`contact.php`)
- **Status:** **DUMMY FORM FRONTEND**.
- **Deskripsi:** Form kirim pesan di `contact.php` menggunakan tag:
  ```html
  <form onsubmit="event.preventDefault(); document.getElementById('contact-success-banner').style.display='block'; this.reset();">
  ```
  Pesan yang diisi pelanggan tidak disimpan ke database, tidak masuk ke log admin, dan tidak dikirim ke email toko.

### D. Grafik Tren Pendapatan di Dashboard Utama (`admin/index.php`)
- **Status:** **ARRAY HISTORIS MENGGUNAKAN NILAI DEFAULT HARDCODED**.
- **Deskripsi:** Pada baris 628–629 di `admin/index.php`:
  ```php
  $months = ['Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt'];
  $revenueTrend = [3200000, 4800000, 5600000, 6900000, 7800000, max($totalIncome, 8560000)];
  ```
  Grafik kurva spline awal di dashboard memuat angka dummy jutaan rupiah untuk bulan-bulan lalu, bukan agregasi query murni dari database sejak hari pertama toko buka.

### E. Biaya Ongkir & Threshold Gratis Ongkir di Checkout
- **Status:** **NILAI STATIS DI DALAM KODE**.
- **Deskripsi:** Di `process_checkout.php` baris 34–35:
  ```php
  $is_free_shipping = ($subtotal >= 50000);
  $shipping_cost = ($order_type == 'delivery' && !$is_free_shipping) ? 10000.00 : 0.00;
  ```
  Angka Rp 50.000 dan Rp 10.000 ditulis langsung di dalam PHP, tidak mengambil nilai `shipping_free_threshold` dan `shipping_flat_rate` yang telah diatur di `admin/pengaturan.php`.

### F. API Key Midtrans (Server Key & Client Key)
- **Status:** **HARDCODED DI BEBERAPA FILE BERBEDA**.
- **Deskripsi:**
  - `checkout.php` baris 30: Client Key ditulis mati sebagai string HTML.
  - `process_checkout.php` baris 105: Server Key ditulis mati.
  - `midtrans_notification.php` baris 5: Server Key ditulis mati.
  - `admin/sync_midtrans.php` baris 16: Server Key ditulis mati.
  Jika admin mengganti Server Key di menu `admin/pengaturan.php`, gateway pembayaran online tetap memakai kunci lama yang ada di kode.

---

## 5. AUDIT MODUL PENGATURAN: APAKAH OTOMATIS BERUBAH DI SEMUA HALAMAN?

### Pertanyaan Pengguna:
> *"jika bagian pengaturan di ubah apakah akan terubah disemua halaman yg ingin diubah secara otomatis?"*

### Jawaban Tegas:
### **TIDAK, SAAT INI BELUM BERUBAH SECARA OTOMATIS.**

### Bukti Hasil Audit Kode:
1. **Penyimpanan Berhasil, Pembacaan Nihil:**
   - Di `admin/pengaturan.php`, query `INSERT INTO settings ... ON DUPLICATE KEY UPDATE` berhasil menyimpan data ke tabel `settings`.
   - Namun, setelah ditelusuri di seluruh file proyek (`Get-ChildItem -Recurse`), query `SELECT ... FROM settings` **HANYA ADA DI `admin/pengaturan.php`**. Tidak ada satu pun file customer yang membaca tabel `settings`.
2. **Contoh Ketidaksinkronan Nyata:**
   - **Nomor WhatsApp & Telepon Toko:**
     Jika diubah di pengaturan menjadi `0899-1111-2222`, di footer (`includes/footer.php`) tetap tertulis `WhatsApp: 0812-3456-7890`, dan tombol WA di `contact.php` tetap mengarah ke `https://wa.me/6281234567890`.
   - **Jam Operasional Toko:**
     Jika diubah menjadi `09:00 - 22:00`, di `includes/footer.php` dan `contact.php` tetap tertulis `08:00 - 21:00 WIB`.
   - **Alamat Toko:**
     Jika diubah, di footer dan halaman kontak tetap tertulis `Jl. Kebahagiaan Manis No. 88, Jakarta Selatan`.
   - **Biaya Ongkir & Syarat Gratis Ongkir:**
     Jika diubah menjadi Rp 15.000 (gratis di atas Rp 100.000), di `includes/header.php` tetap muncul banner *"GRATIS ONGKIR untuk pesanan di atas Rp 50.000!"*, dan saat checkout pelanggan tetap dikenakan rumus lama Rp 10.000.
   - **Status Buka/Tutup Toko (`store_status = 'closed'`):**
     Jika admin memilih status "Tutup Sementara", pelanggan masih bisa checkout donat seperti biasa karena tidak ada pengecekan status toko di `catalog.php` atau `checkout.php`.

---

## 6. REKOMENDASI RENCANA AKSI PERBAIKAN (ACTION PLAN)

Agar seluruh sistem Donat Oyan benar-benar 100% fungsional, terintegrasi, dan profesional tanpa data palsu/dummy, berikut langkah-langkah perbaikan teknis yang perlu diterapkan:

### Langkah 1: Buat Helper Global `getStoreSetting()`
Buat fungsi terpusat di `config/db.php` atau `includes/settings_helper.php`:
```php
function getSetting(PDO $pdo, string $key, $default = '') {
    static $settingsCache = null;
    if ($settingsCache === null) {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
        $settingsCache = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $settingsCache[$key] ?? $default;
}
```
Lalu ganti semua teks statis di `header.php`, `footer.php`, `contact.php`, `checkout.php`, dan `process_checkout.php` dengan pemanggilan fungsi ini. Dengan demikian, **1 kali ubah di pengaturan admin, detik itu juga seluruh toko langsung berubah otomatis**.

### Langkah 2: Lengkapi Pemicu Jurnal Akuntansi (Accounting Hooks)
Tambahkan pemanggilan `recordSaleJournal()` pada:
1. `admin/pengantaran.php` saat admin menekan konfirmasi pesanan terkirim.
2. `account.php` saat customer menekan konfirmasi pesanan diterima.
3. `midtrans_notification.php` & `sync_midtrans.php` saat status pembayaran berubah menjadi `paid` / `settlement`.

### Langkah 3: Tambahkan Rollback Stok pada Pembatalan Midtrans
Di `midtrans_notification.php` dan `admin/sync_midtrans.php`, jika status transaksi berubah menjadi `cancelled` atau `expired`:
- Ambil item pesanan dari `order_items`.
- Kembalikan stok ke `products.stock`.
- Catat mutasi pembatalan ke `stock_movements`.

### Langkah 4: Hubungkan Modul Kupon ke Checkout
Di `checkout.php`, tambahkan form input kode promo dan AJAX validator ke tabel `coupons` agar kupon diskon yang dibuat admin benar-benar memotong total tagihan belanja pelanggan.

---
*Dokumen ini dibuat otomatis sebagai laporan audit arsitektur dan status integritas sistem Donat Oyan ERP.*
