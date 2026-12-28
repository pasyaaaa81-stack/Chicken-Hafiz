
-- =====================================================
-- DATABASE CHICKEN HAFIZ
-- VERSION: INFINITYFREE
-- Import melalui database yang sudah dipilih di phpMyAdmin
-- =====================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;

-- =====================================================
-- 1. ADMIN
-- =====================================================

DROP TABLE IF EXISTS admin;

CREATE TABLE admin (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    nama_lengkap VARCHAR(100) NOT NULL DEFAULT '',
    role ENUM('owner','kasir') NOT NULL DEFAULT 'owner'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO admin (username, password, nama_lengkap, role)
VALUES
('admin', MD5('admin123'), 'Owner Chicken Hafiz', 'owner'),
('kasir', MD5('kasir123'), 'Kasir Utama', 'kasir');


-- =====================================================
-- 2. MENU
-- =====================================================

DROP TABLE IF EXISTS menu;

CREATE TABLE menu (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_menu VARCHAR(100),
    kategori VARCHAR(50),
    harga INT,
    harga_modal INT NOT NULL DEFAULT 0,
    gambar VARCHAR(255),
    status ENUM('tersedia','habis') NOT NULL DEFAULT 'tersedia'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO menu (nama_menu, kategori, harga, harga_modal, gambar)
VALUES
('Fried Chicken Dada','Makanan',9000,5400,'ayam.jpg'),
('Fried Chicken Paha Atas','Makanan',9000,5400,'ayam.jpg'),
('Fried Chicken Sayap','Makanan',9000,5400,'ayam.jpg'),
('Fried Chicken Paha Bawah','Makanan',8000,4800,'ayam.jpg'),
('Fried Chicken Ayam Goceng','Makanan',5000,3000,'ayam.jpg'),
('Ati Ampela','Makanan',5000,3000,'ati_ampela.jpg'),
('Usus','Makanan',4000,2400,'usus.jpg'),
('Kepala','Makanan',3000,1800,'kepala.jpg'),
('Ceker','Makanan',1000,600,'ceker.jpg'),
('Nasi Putih','Makanan',6000,2000,'nasi_putih.jpg'),

('Ayam Geprek Dada (Ayam Aja)','Makanan',11000,6000,'tanpa nasi.jpg'),
('Ayam Geprek Paha Atas (Ayam Aja)','Makanan',11000,6000,'tanpa nasi.jpg'),
('Ayam Geprek Sayap (Ayam Aja)','Makanan',11000,6000,'tanpa nasi.jpg'),
('Ayam Geprek Paha Bawah (Ayam Aja)','Makanan',10000,5500,'tanpa nasi.jpg'),
('Ayam Geprek Ati (Ayam Aja)','Makanan',7000,3900,'tanpa nasi.jpg'),
('Ayam Geprek Paket Hemat (Ayam Aja)','Makanan',7000,4200,'tanpa nasi.jpg'),

('Paket Hemat (Ayam Geprek + Nasi)','Makanan',10000,6000,'sambal merah.jpg'),
('Ayam Geprek Dada + Nasi','Makanan',16000,7900,'sambal merah.jpg'),
('Ayam Geprek Paha Atas + Nasi','Makanan',16000,7900,'sambal merah.jpg'),
('Ayam Geprek Sayap + Nasi','Makanan',16000,7900,'sambal merah.jpg'),
('Ayam Geprek Paha Bawah + Nasi','Makanan',15000,7300,'sambal merah.jpg'),
('Ayam Geprek Ati Ampela + Nasi','Makanan',11000,5700,'sambal merah.jpg'),

('Ekstra Sambal','Makanan',5000,1500,'ektra sambal.jpg'),
('Es Teh Manis','Minuman',5000,1500,'esteh.jpg'),
('Es Jeruk Peras','Minuman',5000,2000,'esjeruk.jpg');


-- =====================================================
-- 3. TRANSAKSI
-- =====================================================

DROP TABLE IF EXISTS transaksi;

CREATE TABLE transaksi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_transaksi VARCHAR(40) NULL,
    nama_pembeli VARCHAR(100),
    alamat TEXT,
    pesan TEXT,
    nama_menu VARCHAR(100),
    jumlah INT,
    total INT,
    tipe_pesanan VARCHAR(20) NOT NULL DEFAULT 'Dine-In',
    metode_bayar VARCHAR(20) NOT NULL DEFAULT 'Tunai',
    uang_bayar INT NOT NULL DEFAULT 0,
    kembalian INT NOT NULL DEFAULT 0,
    tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================
-- 4. ORDERS DAN ORDER ITEMS
-- =====================================================

DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;

CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_transaksi VARCHAR(40) NOT NULL UNIQUE,
    nama_pembeli VARCHAR(100) NOT NULL,
    pesan TEXT NULL,
    tipe_pesanan VARCHAR(20) NOT NULL DEFAULT 'Dine-In',
    metode_bayar VARCHAR(20) NOT NULL DEFAULT 'Tunai',
    total INT NOT NULL DEFAULT 0,
    total_hpp INT NOT NULL DEFAULT 0,
    uang_bayar INT NOT NULL DEFAULT 0,
    kembalian INT NOT NULL DEFAULT 0,
    kasir_id INT NULL,
    kasir_nama VARCHAR(100) NOT NULL DEFAULT 'Kasir',
    shift_id INT NULL,
    tanggal TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_orders_tanggal (tanggal),
    INDEX idx_orders_shift (shift_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    menu_id INT NULL,
    nama_menu VARCHAR(100) NOT NULL,
    harga_satuan INT NOT NULL DEFAULT 0,
    hpp_satuan INT NOT NULL DEFAULT 0,
    jumlah INT NOT NULL DEFAULT 1,
    subtotal INT NOT NULL DEFAULT 0,
    subtotal_hpp INT NOT NULL DEFAULT 0,
    INDEX idx_order_items_order (order_id),
    INDEX idx_order_items_menu (menu_id),
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id)
        REFERENCES orders(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================
-- 5. PENGELUARAN
-- =====================================================

DROP TABLE IF EXISTS pengeluaran;

CREATE TABLE pengeluaran (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tanggal DATE NOT NULL,
    kategori VARCHAR(50) NOT NULL DEFAULT 'Bahan Baku',
    keterangan VARCHAR(255) NOT NULL,
    nominal INT NOT NULL DEFAULT 0,
    dicatat_oleh VARCHAR(100) NOT NULL DEFAULT 'Owner',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pengeluaran_tanggal (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================
-- 6. BAHAN BAKU, RESEP MENU, STOK LOG
-- =====================================================

DROP TABLE IF EXISTS resep_menu;
DROP TABLE IF EXISTS stok_log;
DROP TABLE IF EXISTS bahan_baku;

CREATE TABLE bahan_baku (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_bahan VARCHAR(100) NOT NULL,
    satuan VARCHAR(30) NOT NULL DEFAULT 'pcs',
    stok DECIMAL(10,2) NOT NULL DEFAULT 0,
    stok_minimum DECIMAL(10,2) NOT NULL DEFAULT 10,
    harga_per_satuan INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE resep_menu (
    id INT AUTO_INCREMENT PRIMARY KEY,
    menu_id INT NOT NULL,
    bahan_id INT NOT NULL,
    jumlah_pakai DECIMAL(10,2) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_menu_bahan (menu_id, bahan_id),
    INDEX idx_resep_menu (menu_id),
    CONSTRAINT fk_resep_bahan
        FOREIGN KEY (bahan_id)
        REFERENCES bahan_baku(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stok_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bahan_id INT NOT NULL,
    tipe ENUM('masuk','keluar','penyesuaian') NOT NULL,
    jumlah DECIMAL(10,2) NOT NULL,
    keterangan VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_stok_log_bahan (bahan_id),
    CONSTRAINT fk_stok_log_bahan
        FOREIGN KEY (bahan_id)
        REFERENCES bahan_baku(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================
-- 7. SHIFTS
-- =====================================================

DROP TABLE IF EXISTS shifts;

CREATE TABLE shifts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    kasir_nama VARCHAR(100) NOT NULL,
    waktu_buka DATETIME NOT NULL,
    waktu_tutup DATETIME NULL,
    modal_awal INT NOT NULL DEFAULT 0,
    total_tunai_sistem INT NOT NULL DEFAULT 0,
    total_nontunai_sistem INT NOT NULL DEFAULT 0,
    total_transaksi INT NOT NULL DEFAULT 0,
    uang_fisik_akhir INT NULL,
    selisih INT NULL,
    catatan_tutup TEXT NULL,
    status ENUM('buka','tutup') NOT NULL DEFAULT 'buka',
    INDEX idx_shifts_status (status),
    INDEX idx_shifts_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================
-- 8. STORE SETTINGS
-- =====================================================

DROP TABLE IF EXISTS store_settings;

CREATE TABLE store_settings (
    id INT PRIMARY KEY,
    nama_toko VARCHAR(100) NOT NULL DEFAULT 'CHICKEN HAFIZ',
    slogan VARCHAR(150) NOT NULL DEFAULT 'Krispi Juara, Sambal Menggoda',
    alamat VARCHAR(255) NOT NULL DEFAULT 'Bandar Lampung',
    telepon VARCHAR(40) NOT NULL DEFAULT '0812-3456-7890',
    logo VARCHAR(255) NOT NULL DEFAULT 'geprek.png',
    qris_image VARCHAR(255) NULL DEFAULT NULL,
    footer_struk VARCHAR(200) NOT NULL DEFAULT 'Terima Kasih, Silakan Datang Kembali',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO store_settings (
    id, nama_toko, slogan, alamat, telepon, logo, footer_struk
)
VALUES (
    1,
    'CHICKEN HAFIZ',
    'Krispi Juara, Sambal Menggoda',
    'Bandar Lampung',
    '0812-3456-7890',
    'geprek.png',
    'Terima Kasih, Silakan Datang Kembali'
);


-- =====================================================
-- SELESAI
-- =====================================================

SET FOREIGN_KEY_CHECKS = 1;
