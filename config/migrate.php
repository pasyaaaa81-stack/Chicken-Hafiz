<?php
/**
 * Migrasi Skema & Seed Idempoten:
 * 1. Multi-role admin (owner vs kasir) + seed akun kasir
 * 2. HPP / harga_modal di tabel menu
 * 3. Normalisasi tabel transaksi -> orders & order_items (+ backfill data lama)
 * 4. Tabel pengeluaran harian
 * 5. Smart Recipe & BOM (bahan_baku, resep_menu, stok_log + seed default)
 * 6. Tabel shifts (buka / tutup shift kasir)
 */

if (!$koneksi) {
    return;
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'bom_helper.php';

if (!function_exists('ensureColumnExists')) {
    function ensureColumnExists($conn, $table, $column, $definition) {
        $tableSafe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $colSafe   = mysqli_real_escape_string($conn, $column);
        $check = @mysqli_query($conn, "SHOW COLUMNS FROM `$tableSafe` LIKE '$colSafe'");
        if ($check && mysqli_num_rows($check) === 0) {
            @mysqli_query($conn, "ALTER TABLE `$tableSafe` ADD COLUMN $definition");
        }
    }
}

// ==============================================================
// 1. MULTI-ROLE LOGIN (admin table)
// ==============================================================
ensureColumnExists($koneksi, 'admin', 'nama_lengkap', "`nama_lengkap` VARCHAR(100) NOT NULL DEFAULT ''");
ensureColumnExists($koneksi, 'admin', 'role', "`role` ENUM('owner','kasir') NOT NULL DEFAULT 'owner'");

// Backfill existing admin account
@mysqli_query($koneksi, "UPDATE admin SET nama_lengkap='Owner Chicken Hafiz', role='owner' WHERE username='admin' AND (nama_lengkap IS NULL OR nama_lengkap='')");

// Seed default kasir account if missing
$chkKasir = @mysqli_query($koneksi, "SELECT id FROM admin WHERE username='kasir' LIMIT 1");
if ($chkKasir && mysqli_num_rows($chkKasir) === 0) {
    $kasirHash = password_hash('kasir123', PASSWORD_DEFAULT);
    $stmtKasir = mysqli_prepare($koneksi, "INSERT INTO admin (username, password, nama_lengkap, role) VALUES ('kasir', ?, 'Kasir Utama', 'kasir')");
    if ($stmtKasir) {
        mysqli_stmt_bind_param($stmtKasir, 's', $kasirHash);
        @mysqli_stmt_execute($stmtKasir);
        mysqli_stmt_close($stmtKasir);
    }
}

// ==============================================================
// 2. MENU STATUS & HARGA MODAL (HPP)
// ==============================================================
ensureColumnExists($koneksi, 'menu', 'status', "`status` ENUM('tersedia','habis') NOT NULL DEFAULT 'tersedia'");
ensureColumnExists($koneksi, 'menu', 'harga_modal', "`harga_modal` INT NOT NULL DEFAULT 0");

// Backfill HPP default 60% dari harga jual (dibulatkan ke ratusan) jika masih 0
@mysqli_query($koneksi, "UPDATE menu SET harga_modal = ROUND(harga * 0.60, -2) WHERE harga_modal = 0 AND harga > 0");

// Legacy columns on transaksi (for compatibility)
ensureColumnExists($koneksi, 'transaksi', 'kode_transaksi', "`kode_transaksi` VARCHAR(40) NULL");
ensureColumnExists($koneksi, 'transaksi', 'tipe_pesanan', "`tipe_pesanan` VARCHAR(20) NOT NULL DEFAULT 'Dine-In'");
ensureColumnExists($koneksi, 'transaksi', 'metode_bayar', "`metode_bayar` VARCHAR(20) NOT NULL DEFAULT 'Tunai'");
ensureColumnExists($koneksi, 'transaksi', 'uang_bayar', "`uang_bayar` INT NOT NULL DEFAULT 0");
ensureColumnExists($koneksi, 'transaksi', 'kembalian', "`kembalian` INT NOT NULL DEFAULT 0");

// ==============================================================
// 3. NORMALISASI TRANSAKSI: orders & order_items
// ==============================================================
@mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `kode_transaksi` VARCHAR(40) NOT NULL UNIQUE,
    `nama_pembeli` VARCHAR(100) NOT NULL,
    `pesan` TEXT NULL,
    `tipe_pesanan` VARCHAR(20) NOT NULL DEFAULT 'Dine-In',
    `metode_bayar` VARCHAR(20) NOT NULL DEFAULT 'Tunai',
    `total` INT NOT NULL DEFAULT 0,
    `total_hpp` INT NOT NULL DEFAULT 0,
    `uang_bayar` INT NOT NULL DEFAULT 0,
    `kembalian` INT NOT NULL DEFAULT 0,
    `kasir_id` INT NULL,
    `kasir_nama` VARCHAR(100) NOT NULL DEFAULT 'Kasir',
    `shift_id` INT NULL,
    `tanggal` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_orders_tanggal` (`tanggal`),
    INDEX `idx_orders_shift` (`shift_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

@mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `menu_id` INT NULL,
    `nama_menu` VARCHAR(100) NOT NULL,
    `harga_satuan` INT NOT NULL DEFAULT 0,
    `hpp_satuan` INT NOT NULL DEFAULT 0,
    `jumlah` INT NOT NULL DEFAULT 1,
    `subtotal` INT NOT NULL DEFAULT 0,
    `subtotal_hpp` INT NOT NULL DEFAULT 0,
    INDEX `idx_order_items_order` (`order_id`),
    INDEX `idx_order_items_menu` (`menu_id`),
    CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// One-time backfill from legacy transaksi -> orders + order_items
$qOrdersCnt = @mysqli_query($koneksi, "SELECT COUNT(*) AS cnt FROM orders");
$ordersCnt = ($qOrdersCnt && ($rowCnt = mysqli_fetch_assoc($qOrdersCnt))) ? (int)$rowCnt['cnt'] : 0;

if ($ordersCnt === 0) {
    $qLegacy = @mysqli_query($koneksi, "SELECT * FROM transaksi ORDER BY id ASC");
    if ($qLegacy && mysqli_num_rows($qLegacy) > 0) {
        // Preload menu map by lowercase nama_menu
        $menuLookup = [];
        $qMenuAll = @mysqli_query($koneksi, "SELECT id, nama_menu, harga, harga_modal FROM menu");
        if ($qMenuAll) {
            while ($m = mysqli_fetch_assoc($qMenuAll)) {
                $menuLookup[strtolower(trim($m['nama_menu']))] = $m;
            }
        }

        // Group rows by kode_transaksi (or fallback LEG-<id>)
        $grouped = [];
        while ($t = mysqli_fetch_assoc($qLegacy)) {
            $kode = !empty($t['kode_transaksi']) ? $t['kode_transaksi'] : ('LEG-' . $t['id']);
            if (!isset($grouped[$kode])) {
                $grouped[$kode] = [
                    'header' => $t,
                    'kode' => $kode,
                    'items' => []
                ];
            }
            $grouped[$kode]['items'][] = $t;
        }

        $stmtInsOrd = mysqli_prepare(
            $koneksi,
            "INSERT INTO orders (kode_transaksi, nama_pembeli, pesan, tipe_pesanan, metode_bayar, total, total_hpp, uang_bayar, kembalian, kasir_nama, tanggal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Admin', ?)"
        );
        $stmtInsItm = mysqli_prepare(
            $koneksi,
            "INSERT INTO order_items (order_id, menu_id, nama_menu, harga_satuan, hpp_satuan, jumlah, subtotal, subtotal_hpp) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );

        foreach ($grouped as $g) {
            $hdr = $g['header'];
            $kode = $g['kode'];
            $namaPembeli = $hdr['nama_pembeli'] ?? 'Pelanggan';
            $pesan = $hdr['pesan'] ?? '';
            $tipe = !empty($hdr['tipe_pesanan']) ? $hdr['tipe_pesanan'] : 'Dine-In';
            $metode = !empty($hdr['metode_bayar']) ? $hdr['metode_bayar'] : 'Tunai';
            $tanggal = $hdr['tanggal'] ?? date('Y-m-d H:i:s');

            $sumTotal = 0;
            $sumHpp = 0;
            $preparedItems = [];

            foreach ($g['items'] as $it) {
                $qty = max(1, (int)$it['jumlah']);
                $sub = (int)$it['total'];
                $hargaSatuan = (int) round($sub / $qty);
                $namaMenu = $it['nama_menu'] ?? 'Menu';
                $key = strtolower(trim($namaMenu));

                $menuId = isset($menuLookup[$key]) ? (int)$menuLookup[$key]['id'] : null;
                $hppSatuan = (isset($menuLookup[$key]) && (int)$menuLookup[$key]['harga_modal'] > 0)
                    ? (int)$menuLookup[$key]['harga_modal']
                    : (int) round($hargaSatuan * 0.60, -2);
                $subHpp = $hppSatuan * $qty;

                $sumTotal += $sub;
                $sumHpp += $subHpp;
                $preparedItems[] = [
                    'menu_id' => $menuId,
                    'nama_menu' => $namaMenu,
                    'harga_satuan' => $hargaSatuan,
                    'hpp_satuan' => $hppSatuan,
                    'jumlah' => $qty,
                    'subtotal' => $sub,
                    'subtotal_hpp' => $subHpp
                ];
            }

            $uangBayar = ((int)($hdr['uang_bayar'] ?? 0) > 0) ? (int)$hdr['uang_bayar'] : $sumTotal;
            $kembalian = (int)($hdr['kembalian'] ?? 0);

            mysqli_stmt_bind_param(
                $stmtInsOrd,
                'sssssiiiis',
                $kode,
                $namaPembeli,
                $pesan,
                $tipe,
                $metode,
                $sumTotal,
                $sumHpp,
                $uangBayar,
                $kembalian,
                $tanggal
            );
            if (@mysqli_stmt_execute($stmtInsOrd)) {
                $newOrderId = mysqli_insert_id($koneksi);
                foreach ($preparedItems as $pi) {
                    mysqli_stmt_bind_param(
                        $stmtInsItm,
                        'iisiiiii',
                        $newOrderId,
                        $pi['menu_id'],
                        $pi['nama_menu'],
                        $pi['harga_satuan'],
                        $pi['hpp_satuan'],
                        $pi['jumlah'],
                        $pi['subtotal'],
                        $pi['subtotal_hpp']
                    );
                    @mysqli_stmt_execute($stmtInsItm);
                }
            }
        }
        if ($stmtInsOrd) mysqli_stmt_close($stmtInsOrd);
        if ($stmtInsItm) mysqli_stmt_close($stmtInsItm);
    }
}

// ==============================================================
// 4. PENGELUARAN OPERASIONAL HARIAN
// ==============================================================
@mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS `pengeluaran` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `tanggal` DATE NOT NULL,
    `kategori` VARCHAR(50) NOT NULL DEFAULT 'Bahan Baku',
    `keterangan` VARCHAR(255) NOT NULL,
    `nominal` INT NOT NULL DEFAULT 0,
    `dicatat_oleh` VARCHAR(100) NOT NULL DEFAULT 'Owner',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pengeluaran_tanggal` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// ==============================================================
// 5. SMART RECIPE & STOK BAHAN BAKU OTOMATIS (BOM - US-14)
// ==============================================================
@mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS `bahan_baku` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `nama_bahan` VARCHAR(100) NOT NULL,
    `satuan` VARCHAR(30) NOT NULL DEFAULT 'pcs',
    `stok` DECIMAL(10,2) NOT NULL DEFAULT 0,
    `stok_minimum` DECIMAL(10,2) NOT NULL DEFAULT 10,
    `harga_per_satuan` INT NOT NULL DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

@mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS `resep_menu` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `menu_id` INT NOT NULL,
    `bahan_id` INT NOT NULL,
    `jumlah_pakai` DECIMAL(10,2) NOT NULL DEFAULT 1,
    UNIQUE KEY `uq_menu_bahan` (`menu_id`, `bahan_id`),
    INDEX `idx_resep_menu` (`menu_id`),
    CONSTRAINT `fk_resep_bahan` FOREIGN KEY (`bahan_id`) REFERENCES `bahan_baku`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

@mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS `stok_log` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `bahan_id` INT NOT NULL,
    `tipe` ENUM('masuk','keluar','penyesuaian') NOT NULL,
    `jumlah` DECIMAL(10,2) NOT NULL,
    `keterangan` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_stok_log_bahan` (`bahan_id`),
    CONSTRAINT `fk_stok_log_bahan` FOREIGN KEY (`bahan_id`) REFERENCES `bahan_baku`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Seed default bahan_baku & resep_menu jika bahan_baku masih kosong
$qBahanCnt = @mysqli_query($koneksi, "SELECT COUNT(*) AS cnt FROM bahan_baku");
$bahanCnt = ($qBahanCnt && ($rowB = mysqli_fetch_assoc($qBahanCnt))) ? (int)$rowB['cnt'] : 0;

if ($bahanCnt === 0) {
    $seedBahan = [
        ['Ayam Potong', 'potong', 80, 15, 5200],
        ['Beras / Nasi', 'porsi', 100, 20, 1800],
        ['Sambal Geprek', 'porsi', 100, 20, 1500],
        ['Ati Ampela', 'pcs', 40, 10, 2800],
        ['Usus Ayam', 'porsi', 35, 10, 2200],
        ['Kepala Ayam', 'pcs', 30, 8, 1700],
        ['Ceker Ayam', 'pcs', 50, 15, 600],
        ['Minyak Goreng', 'ml', 5000, 1000, 22],
        ['Tepung Krispi', 'gram', 5000, 1000, 18],
        ['Bumbu & Kemasan', 'pcs', 100, 20, 1000],
        ['Teh & Gula', 'gelas', 80, 15, 1800],
        ['Jeruk Peras', 'gelas', 60, 15, 2500],
    ];

    $bahanIds = [];
    $stmtBahan = mysqli_prepare($koneksi, "INSERT INTO bahan_baku (nama_bahan, satuan, stok, stok_minimum, harga_per_satuan) VALUES (?, ?, ?, ?, ?)");
    $stmtLogInit = mysqli_prepare($koneksi, "INSERT INTO stok_log (bahan_id, tipe, jumlah, keterangan) VALUES (?, 'masuk', ?, 'Stok awal sistem BOM')");

    foreach ($seedBahan as $sb) {
        mysqli_stmt_bind_param($stmtBahan, 'ssddi', $sb[0], $sb[1], $sb[2], $sb[3], $sb[4]);
        if (@mysqli_stmt_execute($stmtBahan)) {
            $bId = mysqli_insert_id($koneksi);
            $bahanIds[$sb[0]] = $bId;
            mysqli_stmt_bind_param($stmtLogInit, 'id', $bId, $sb[2]);
            @mysqli_stmt_execute($stmtLogInit);
        }
    }
    if ($stmtBahan) mysqli_stmt_close($stmtBahan);
    if ($stmtLogInit) mysqli_stmt_close($stmtLogInit);

    // Map existing menu rows to resep_menu
    $qAllMenus = @mysqli_query($koneksi, "SELECT id, nama_menu FROM menu");
    $stmtResep = mysqli_prepare($koneksi, "INSERT IGNORE INTO resep_menu (menu_id, bahan_id, jumlah_pakai) VALUES (?, ?, ?)");

    if ($qAllMenus && $stmtResep) {
        while ($m = mysqli_fetch_assoc($qAllMenus)) {
            $mId = (int)$m['id'];
            $n = strtolower($m['nama_menu']);
            $recipeParts = [];

            if (strpos($n, 'fried chicken') !== false) {
                $recipeParts['Ayam Potong'] = 1;
                $recipeParts['Tepung Krispi'] = 50;
                $recipeParts['Minyak Goreng'] = 30;
                $recipeParts['Bumbu & Kemasan'] = 1;
            } elseif (strpos($n, 'ayam geprek') !== false) {
                if (strpos($n, 'ati') !== false) {
                    $recipeParts['Ati Ampela'] = 1;
                    $recipeParts['Tepung Krispi'] = 25;
                    $recipeParts['Minyak Goreng'] = 20;
                } else {
                    $recipeParts['Ayam Potong'] = 1;
                    $recipeParts['Tepung Krispi'] = 50;
                    $recipeParts['Minyak Goreng'] = 30;
                }
                $recipeParts['Sambal Geprek'] = 1;
                $recipeParts['Bumbu & Kemasan'] = 1;
                if (strpos($n, '+ nasi') !== false) {
                    $recipeParts['Beras / Nasi'] = 1;
                }
            } elseif (strpos($n, 'nasi putih') !== false) {
                $recipeParts['Beras / Nasi'] = 1;
                $recipeParts['Bumbu & Kemasan'] = 1;
            } elseif (strpos($n, 'sambal') !== false) {
                $recipeParts['Sambal Geprek'] = 1;
            } elseif (strpos($n, 'ati ampela') !== false) {
                $recipeParts['Ati Ampela'] = 1;
                $recipeParts['Tepung Krispi'] = 25;
                $recipeParts['Minyak Goreng'] = 20;
            } elseif (strpos($n, 'usus') !== false) {
                $recipeParts['Usus Ayam'] = 1;
                $recipeParts['Tepung Krispi'] = 25;
                $recipeParts['Minyak Goreng'] = 20;
            } elseif (strpos($n, 'kepala') !== false) {
                $recipeParts['Kepala Ayam'] = 1;
                $recipeParts['Tepung Krispi'] = 25;
                $recipeParts['Minyak Goreng'] = 20;
            } elseif (strpos($n, 'ceker') !== false) {
                $recipeParts['Ceker Ayam'] = 1;
                $recipeParts['Tepung Krispi'] = 20;
                $recipeParts['Minyak Goreng'] = 15;
            } elseif (strpos($n, 'teh') !== false) {
                $recipeParts['Teh & Gula'] = 1;
                $recipeParts['Bumbu & Kemasan'] = 1;
            } elseif (strpos($n, 'jeruk') !== false) {
                $recipeParts['Jeruk Peras'] = 1;
                $recipeParts['Bumbu & Kemasan'] = 1;
            }

            foreach ($recipeParts as $bName => $qtyPakai) {
                if (isset($bahanIds[$bName])) {
                    $bId = $bahanIds[$bName];
                    mysqli_stmt_bind_param($stmtResep, 'iid', $mId, $bId, $qtyPakai);
                    @mysqli_stmt_execute($stmtResep);
                }
            }
        }
        mysqli_stmt_close($stmtResep);
    }
    syncMenuAvailabilityFromStock($koneksi);
}

// Tambahan idempoten untuk database yang sudah terlanjur di-seed sebelumnya (Tepung Krispi & Bumbu & Kemasan)
$extraBahanList = [
    ['Tepung Krispi', 'gram', 5000, 1000, 18],
    ['Bumbu & Kemasan', 'pcs', 100, 20, 1000],
];
$extraIds = [];
foreach ($extraBahanList as $eb) {
    $bNameEsc = mysqli_real_escape_string($koneksi, $eb[0]);
    $qChk = @mysqli_query($koneksi, "SELECT id FROM bahan_baku WHERE nama_bahan = '$bNameEsc' LIMIT 1");
    if ($qChk && mysqli_num_rows($qChk) > 0) {
        $rChk = mysqli_fetch_assoc($qChk);
        $extraIds[$eb[0]] = (int) $rChk['id'];
    } elseif ($qChk) {
        $stmtEb = mysqli_prepare($koneksi, "INSERT INTO bahan_baku (nama_bahan, satuan, stok, stok_minimum, harga_per_satuan) VALUES (?, ?, ?, ?, ?)");
        if ($stmtEb) {
            mysqli_stmt_bind_param($stmtEb, 'ssddi', $eb[0], $eb[1], $eb[2], $eb[3], $eb[4]);
            if (@mysqli_stmt_execute($stmtEb)) {
                $newBId = mysqli_insert_id($koneksi);
                $extraIds[$eb[0]] = $newBId;
                @mysqli_query($koneksi, "INSERT INTO stok_log (bahan_id, tipe, jumlah, keterangan) VALUES ($newBId, 'masuk', {$eb[2]}, 'Stok awal bahan BOM')");
            }
            mysqli_stmt_close($stmtEb);
        }
    }
}

if (!empty($extraIds)) {
    $qMenusExtra = @mysqli_query($koneksi, "SELECT id, nama_menu FROM menu");
    $stmtInsExtra = mysqli_prepare($koneksi, "INSERT IGNORE INTO resep_menu (menu_id, bahan_id, jumlah_pakai) VALUES (?, ?, ?)");
    if ($qMenusExtra && $stmtInsExtra) {
        while ($mx = mysqli_fetch_assoc($qMenusExtra)) {
            $mId = (int) $mx['id'];
            $n = strtolower($mx['nama_menu']);

            $tepungQty = 0;
            if (strpos($n, 'fried chicken') !== false) {
                $tepungQty = 50;
            } elseif (strpos($n, 'ayam geprek') !== false) {
                $tepungQty = (strpos($n, 'ati') !== false) ? 25 : 50;
            } elseif (strpos($n, 'ati ampela') !== false || strpos($n, 'usus') !== false || strpos($n, 'kepala') !== false) {
                $tepungQty = 25;
            } elseif (strpos($n, 'ceker') !== false) {
                $tepungQty = 20;
            }

            if ($tepungQty > 0 && isset($extraIds['Tepung Krispi'])) {
                $bTepung = $extraIds['Tepung Krispi'];
                mysqli_stmt_bind_param($stmtInsExtra, 'iid', $mId, $bTepung, $tepungQty);
                @mysqli_stmt_execute($stmtInsExtra);
            }

            if (strpos($n, 'sambal') === false && isset($extraIds['Bumbu & Kemasan'])) {
                $bKemasan = $extraIds['Bumbu & Kemasan'];
                $kemasanQty = 1;
                mysqli_stmt_bind_param($stmtInsExtra, 'iid', $mId, $bKemasan, $kemasanQty);
                @mysqli_stmt_execute($stmtInsExtra);
            }
        }
        mysqli_stmt_close($stmtInsExtra);
    }
}

// ==============================================================
// 6. SHIFTS (BUKA / TUTUP SHIFT KASIR)
// ==============================================================
@mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS `shifts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `kasir_nama` VARCHAR(100) NOT NULL,
    `waktu_buka` DATETIME NOT NULL,
    `waktu_tutup` DATETIME NULL,
    `modal_awal` INT NOT NULL DEFAULT 0,
    `total_tunai_sistem` INT NOT NULL DEFAULT 0,
    `total_nontunai_sistem` INT NOT NULL DEFAULT 0,
    `total_transaksi` INT NOT NULL DEFAULT 0,
    `uang_fisik_akhir` INT NULL,
    `selisih` INT NULL,
    `catatan_tutup` TEXT NULL,
    `status` ENUM('buka','tutup') NOT NULL DEFAULT 'buka',
    INDEX `idx_shifts_status` (`status`),
    INDEX `idx_shifts_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// ==============================================================
// 7. STORE SETTINGS (BRANDING TOKO DINAMIS)
// ==============================================================
@mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS `store_settings` (
    `id` INT PRIMARY KEY,
    `nama_toko` VARCHAR(100) NOT NULL DEFAULT 'CHICKEN HAFIZ',
    `slogan` VARCHAR(150) NOT NULL DEFAULT 'Krispi Juara, Sambal Menggoda',
    `alamat` VARCHAR(255) NOT NULL DEFAULT 'Bandar Lampung',
    `telepon` VARCHAR(40) NOT NULL DEFAULT '0812-3456-7890',
    `logo` VARCHAR(255) NOT NULL DEFAULT 'geprek.png',
    `qris_image` VARCHAR(255) NULL DEFAULT NULL,
    `footer_struk` VARCHAR(200) NOT NULL DEFAULT 'Terima Kasih, Silakan Datang Kembali',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

@mysqli_query($koneksi, "
INSERT IGNORE INTO `store_settings` (`id`, `nama_toko`, `slogan`, `alamat`, `telepon`, `logo`, `footer_struk`)
VALUES (1, 'CHICKEN HAFIZ', 'Krispi Juara, Sambal Menggoda', 'Bandar Lampung', '0812-3456-7890', 'geprek.png', 'Terima Kasih, Silakan Datang Kembali')
");
