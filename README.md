# Sistem Manajemen Toko Donat Oyan (Donut Shop ERP)

Aplikasi berbasis web untuk manajemen operasional toko roti/donat (*bakery*) yang mengintegrasikan penjualan pelanggan (*e-commerce*), manajemen dapur produksi (*Bill of Materials*), inventaris gudang, pengadaan bahan baku (*Supply Chain*), hingga pencatatan akuntansi otomatis (*Double-Entry General Ledger*).

---

## Daftar Isi
1. [Fitur Utama & Modul ERP](#1-fitur-utama--modul-erp)
2. [Perbedaan Logika: Laporan Operasional vs Akuntansi](#2-perbedaan-logika-laporan-operasional-vs-akuntansi)
3. [Teknologi yang Digunakan (Tech Stack)](#3-teknologi-yang-digunakan-tech-stack)
4. [Panduan Instalasi Lokal](#4-panduan-instalasi-lokal)
5. [Akun Demo Pengujian](#5-akun-demo-pengujian)
6. [Rencana Pengembangan Selanjutnya](#6-rencana-pengembangan-selanjutnya)

---

## 1. Fitur Utama & Modul ERP

### 1.1 Modul Pengantaran & Kurir (Delivery Management)
* **File Terkait:** `admin/pengantaran.php`, `account.php`
* **Alur Kerja:**
  1. Pelanggan memilih opsi pengantaran (`delivery`) saat *checkout*.
  2. Admin menugaskan kurir dengan menginput nama kurir, kontak WhatsApp, dan nomor pelacakan (`delivery_status = 'on_the_way'`).
  3. Pelanggan dapat memantau progres pengiriman 4 tahap secara *real-time* di halaman riwayat pesanan (`Pesanan Diterima` → `Disiapkan Dapur` → `Kurir di Jalan` → `Pesanan Tiba`).
  4. Konfirmasi penerimaan dapat dilakukan baik oleh pelanggan maupun admin untuk menyelesaikan status transaksi.

### 1.2 Modul Resep & Produksi (Bill of Materials / BOM)
* **File Terkait:** `admin/resep-produksi.php`
* **Alur Kerja:**
  1. **Formula Resep:** Admin menentukan takaran bahan baku per 1 pcs donat untuk menghitung **HPP Standar** secara otomatis.
  2. **Validasi Stok Dapur:** Sebelum batch produksi (`BATCH-YYYYMMDD-XXX`) dijalankan, sistem memvalidasi ketersediaan seluruh bahan baku di gudang. Proses otomatis dibatalkan jika ada bahan yang tidak mencukupi.
  3. **Otomatisasi Stok & Jurnal:** Ketika produksi berjalan, stok bahan baku otomatis terpotong, stok donat jadi bertambah, dan jurnal mutasi persediaan tercatat di buku besar.

### 1.3 Modul Inventaris & Gudang (Warehouse Management)
* **File Terkait:** `admin/inventaris.php`
* **Alur Kerja:**
  * Memantau stok ganda (**Produk Donat Jadi** dan **Bahan Baku Dapur**) lengkap dengan indikator peringatan stok menipis (*Low Stock Alert*).
  * Mendukung penyesuaian stok manual (*Stock In* / *Waste*), audit fisik berkala (*Stock Opname*), serta pencatatan riwayat mutasi kromologis di tabel `stock_movements`.

### 1.4 Modul Pengadaan Bahan Baku (Purchasing / SCM)
* **File Terkait:** `admin/pengadaan.php`
* **Alur Kerja:**
  * Mengelola data *supplier* dan menerbitkan *Purchase Order* (`PO-YYYYMMDD-XXX`).
  * Saat barang diterima (*Receiving*), stok bahan baku otomatis bertambah dan sistem menerbitkan jurnal pengakuan persediaan serta hutang usaha *supplier*.

### 1.5 Modul Akuntansi & Buku Besar (General Ledger)
* **File Terkait:** `admin/akuntansi.php`, `includes/accounting.php`
* **Alur Kerja:**
  * Menggunakan **17 Bagan Akun (Chart of Accounts)** standar industri *bakery* (Aktiva, Kewajiban, Ekuitas, Pendapatan, Beban).
  * **Mesin Double-Entry:** Memastikan setiap transaksi menghasilkan jurnal berpasangan yang seimbang ($\sum \text{Debit} = \sum \text{Kredit}$).
  * Menghasilkan **Buku Besar per Akun**, **Laporan Laba Rugi (Income Statement)**, **Neraca Keuangan (Balance Sheet)**, serta fitur ekspor data ke format CSV.

---

## 2. Perbedaan Logika: Laporan Operasional vs Akuntansi

| Parameter | Laporan Operasional (`admin/laporan.php`) | Akuntansi & Buku Besar (`admin/akuntansi.php`) |
| :--- | :--- | :--- |
| **Fokus Utama** | Aktivitas kasir, omset kotor, dan tren produk terlaris. | Posisi keuangan menyeluruh (Aset, Hutang, Modal, Laba Bersih). |
| **Sumber Data** | Tabel transaksi (`orders`, `order_items`, `products`). | Tabel finansial (`accounting_accounts`, `journal_entries`, `journal_entry_lines`). |
| **Metode Pencatatan** | Agregasi langsung nilai transaksi pesanan. | *Double-entry bookkeeping* (Debit & Kredit seimbang). |
| **Perhitungan Biaya** | Tidak menghitung biaya bahan baku dapur. | Menghitung HPP berbasis resep BOM dan beban operasional. |
| **Target Pengguna** | Kasir, Supervisor Toko, Tim Pemasaran. | Pemilik Usaha (*Owner*), Akuntan, Auditor. |

---

## 3. Teknologi yang Digunakan (Tech Stack)

* **Backend:** PHP Native (PDO)
* **Database:** MySQL / MariaDB
* **Frontend:** HTML5, CSS3, JavaScript, Bootstrap / Tailwind *(sesuaikan dengan yang kamu pakai)*
* **Payment Gateway:** Midtrans Snap API (Sandbox Mode)

---

## 4. Panduan Instalasi Lokal

1. **Clone repositori ini** ke dalam direktori web server lokal (`htdocs` atau `www`):
   ```bash
   git clone [https://github.com/username-kamu/nama-repo.git](https://github.com/username-kamu/nama-repo.git)
