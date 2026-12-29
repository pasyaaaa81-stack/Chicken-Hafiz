# Chicken Hafiz POS

Aplikasi **Point of Sale (POS)** dan manajemen operasional restoran/ayam geprek berbasis **PHP & MySQL**. Dirancang agar mudah dijalankan secara lokal menggunakan **XAMPP** dan siap di-deploy ke hosting **InfinityFree**.

---

## Fitur Utama

### Kasir (Point of Sale)
- Katalog menu terpisah (`Makanan` dan `Minuman`) dengan status ketersediaan otomatis (`tersedia` / `habis`).
- Keranjang belanja responsif (desktop & mobile) melalui API keranjang ([cart_api.php](cart_api.php)).
- Pilihan tipe pesanan: **Dine-In** dan **Takeaway**.
- Metode pembayaran: **Tunai** (dengan hitung kembalian & validasi uang kurang), **QRIS**, dan **Transfer**.
- Transaksi tersimpan secara atomik (`mysqli_begin_transaction`) ke tabel ternormalisasi `orders` dan `order_items`.
- **Struk pembayaran** siap cetak (`window.print()`) dan fitur **kirim struk ke WhatsApp** (`wa.me`).
- Manajemen **buka / tutup shift kasir** (modal awal, rekap tunai & non-tunai sistem, uang fisik akhir, selisih).
- Riwayat transaksi kasir hari ini.

### Panel Owner / Admin
- **Multi-role login**: `owner` (akses penuh) dan `kasir` (akses halaman kasir & shift).
- Keamanan password menggunakan `password_hash()` (akun default berbasis MD5 dari seed SQL akan di-upgrade otomatis saat login pertama).
- **Dashboard Analitik** dan **Laporan Keuangan & Laba Bersih** (Omzet, HPP, Laba Kotor, Pengeluaran, Estimasi Laba Bersih).
- **Ekspor laporan ke CSV/Excel** dan **cetak / simpan PDF** langsung dari halaman laporan.
- **Smart Recipe & BOM (Bill of Materials)**: kelola stok bahan baku, log perubahan stok (`masuk`, `keluar`, `penyesuaian`), serta resep & HPP tiap menu dengan pengurangan stok otomatis saat checkout.
- **Kelola Menu**: tambah, edit, hapus, unggah gambar, dan ubah status menu.
- **Pengeluaran Harian**, **Rekap Shift Kasir**, dan **Kelola Pengguna**.
- **Pengaturan Toko**: nama toko, slogan, alamat, telepon, logo, gambar QRIS, dan footer struk.

### Utilitas Otomatis
- **Auto-migrasi skema idempoten** melalui [config/migrate.php](config/migrate.php) untuk memastikan tabel/kolom yang dibutuhkan selalu tersedia.
- **Auto-sinkronisasi aset gambar** antara folder root dan `assets/img/` di [config/koneksi.php](config/koneksi.php).
- **Deteksi environment otomatis** (localhost XAMPP vs hosting InfinityFree) di [config/env.php](config/env.php).
- **Fallback port MySQL aman untuk PHP 8.1+** (`3306` / `3307`) di [config/koneksi.php](config/koneksi.php).

---

## Teknologi

- **Backend**: PHP 8.x (kompatibel PHP 7.4+ / 8.2) dengan ekstensi `mysqli`
- **Database**: MySQL / MariaDB (`utf8mb4`, InnoDB)
- **Frontend**: HTML5, CSS3, JavaScript (Vanilla), Font Awesome 5.15 (CDN)
- **Server**: Apache (XAMPP / InfinityFree)

---

## Diagram Sistem

- [Use Case Diagram Chicken Hafiz POS](Use_Case_Diagram_Chicken_Hafiz.png)
- [Entity Relationship Diagram (ERD) Chicken Hafiz POS](ERD_Chicken_Hafiz.png)

---

## Struktur Proyek

```text
Chicken_Hafiz_InfinityFree_Ready/
├── admin/
│   ├── includes/
│   │   └── sidebar.php          # Navigasi panel Owner
│   ├── bahan_baku.php           # Manajemen stok bahan baku (BOM)
│   ├── dashboard.php            # Dashboard analitik Owner
│   ├── edit_menu.php            # Edit menu
│   ├── edit_transaksi.php       # Edit transaksi
│   ├── hapus_menu.php           # Hapus menu
│   ├── hapus_transaksi.php      # Hapus transaksi
│   ├── laporan.php              # Laporan keuangan, ekspor CSV, cetak/PDF
│   ├── login.php                # Halaman login Owner & Kasir
│   ├── logout.php               # Proses logout
│   ├── menu.php                 # Daftar & kelola menu
│   ├── menu_upload_helper.php   # Helper unggah gambar menu
│   ├── pengaturan.php           # Pengaturan identitas toko & QRIS
│   ├── pengeluaran.php          # Pencatatan pengeluaran harian
│   ├── resep.php                # Pengaturan resep & HPP menu
│   ├── shifts.php               # Rekap shift kasir
│   ├── tambah_menu.php          # Tambah menu baru
│   ├── toggle_status_menu.php   # Ubah status tersedia/habis
│   ├── transaksi.php            # Data seluruh transaksi
│   └── users.php                # Kelola akun pengguna
├── assets/
│   ├── css/style.css            # Styling utama
│   ├── img/                     # Logo & gambar menu
│   └── js/pos_cart.js           # Logika keranjang sisi klien
├── config/
│   ├── env.php                  # Konfigurasi DB lokal vs InfinityFree
│   ├── koneksi.php              # Koneksi MySQL (fallback port) & auto-sync
│   └── migrate.php              # Auto-migrasi skema & seed idempoten
├── includes/
│   ├── auth.php                 # Helper autentikasi, role, & shift aktif
│   ├── bom_helper.php           # Helper pemotongan stok BOM otomatis
│   ├── pos_bottom_nav.php       # Navigasi bawah tampilan mobile
│   ├── pos_cart_panel.php       # Panel keranjang kasir
│   ├── pos_sidebar.php          # Sidebar kasir (desktop) & topbar mobile
│   └── settings_helper.php      # Helper pengaturan toko global
├── cart_api.php                 # Endpoint keranjang berbasis session
├── cek_gambar.php               # Utilitas pengecekan gambar
├── checkout.php                 # Proses checkout & simpan transaksi
├── hafidz_db.sql                # Skema database & data awal
├── index.php                    # Halaman utama Kasir (POS)
├── keranjang.php                # Halaman Order Ticket / keranjang
├── minuman.php                  # Halaman daftar menu minuman
├── riwayat_kasir.php            # Riwayat transaksi kasir hari ini
├── shift.php                    # Buka & tutup shift kasir
└── struk.php                    # Struk transaksi, cetak, & kirim WhatsApp
```

---

## Instalasi Lokal (XAMPP)

1. Pastikan folder proyek berada di dalam `htdocs`:
   ```text
   C:\xampp\htdocs\Chicken_Hafiz_InfinityFree_Ready
   ```
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buat dan impor database:
   - Buka `http://localhost/phpmyadmin`.
   - Impor file [hafidz_db.sql](hafidz_db.sql) (file ini otomatis membuat database **`hafidz_db`** beserta seluruh tabel dan data awal).
4. Periksa konfigurasi database lokal di [config/env.php](config/env.php):
   ```php
   define('DB_HOST', '127.0.0.1');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   define('DB_NAME', 'hafidz_db');
   define('DB_PORT', 3306); // Otomatis fallback ke 3307 di koneksi.php
   ```
5. Buka aplikasi di browser:
   ```text
   http://localhost/Chicken_Hafiz_InfinityFree_Ready/
   ```
   Jika belum login, Anda akan diarahkan otomatis ke `admin/login.php`.

---

## Deployment ke InfinityFree

1. Buat database MySQL baru di Control Panel InfinityFree.
2. Catat **MySQL Hostname**, **Username**, **Password**, dan **Database Name**.
3. Impor file [hafidz_db.sql](hafidz_db.sql) melalui phpMyAdmin InfinityFree ke database yang baru dibuat.
4. Sesuaikan blok konfigurasi production (`else`) di [config/env.php](config/env.php):
   ```php
   define('DB_HOST', 'sqlXXX.infinityfree.com');
   define('DB_USER', 'if0_XXXXXXXX');
   define('DB_PASS', 'PASSWORD_MYSQL_ANDA');
   define('DB_NAME', 'if0_XXXXXXXX_hafidz');
   define('DB_PORT', 3306);
   ```
5. Unggah seluruh isi folder proyek ke direktori `htdocs/` di hosting menggunakan File Manager atau FTP.
6. Pastikan folder `assets/img/` memiliki izin tulis agar fitur unggah gambar menu, logo, dan QRIS dapat berjalan.

---

## Akun Default

| Role | Username | Password | Akses |
| :--- | :--- | :--- | :--- |
| **Owner** | `admin` | `admin123` | Panel Owner (`admin/dashboard.php`) & Kasir POS |
| **Kasir** | `kasir` | `kasir123` | Kasir POS (`index.php`), Order Ticket, Riwayat, & Shift |

> **Catatan Keamanan:** Segera ubah password akun default melalui menu **Kelola Pengguna** (`admin/users.php`) setelah aplikasi di-deploy ke server publik.

---

## Pemecahan Masalah

- **Error `No connection could be made because the target machine actively refused it`**:
  - Pastikan layanan **MySQL** di XAMPP sudah berstatus *Running*.
  - Periksa port MySQL di XAMPP (`3306` atau `3307`). `config/koneksi.php` sudah mendukung fallback otomatis antar kedua port tersebut dengan penanganan `mysqli_sql_exception` untuk PHP 8.1+.
- **Error `Unknown database 'hafidz_db'`**:
  - Pastikan Anda sudah mengimpor [hafidz_db.sql](hafidz_db.sql) ke phpMyAdmin dan nama database di [config/env.php](config/env.php) sesuai (`hafidz_db` untuk lokal).
- **Akses lokal memakai port custom (mis. `localhost:8081`)**:
  - Tambahkan host tersebut ke daftar `$isLocalhost` di [config/env.php](config/env.php) agar aplikasi tetap menggunakan konfigurasi database lokal.
