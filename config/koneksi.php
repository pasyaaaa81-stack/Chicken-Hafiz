<?php
date_default_timezone_set('Asia/Jakarta');

if (file_exists(__DIR__ . DIRECTORY_SEPARATOR . 'env.php')) {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'env.php';
}

$dbHost = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
$dbUser = defined('DB_USER') ? DB_USER : 'root';
$dbPass = defined('DB_PASS') ? DB_PASS : '';
$dbName = defined('DB_NAME') ? DB_NAME : 'hafidz_db';
$dbPort = defined('DB_PORT') ? (int) DB_PORT : 3306;

// Koneksi ke database (mendukung port default 3306 maupun port kustom 3307)
// Menggunakan try-catch karena PHP 8.1+ melempar mysqli_sql_exception meskipun memakai @
$koneksi = false;
$lastError = '';
$portsToTry = array_values(array_unique([$dbPort, 3306, 3307, null]));

foreach ($portsToTry as $port) {
    $errCode = 0;
    try {
        $koneksi = $port === null
            ? @mysqli_connect($dbHost, $dbUser, $dbPass, $dbName)
            : @mysqli_connect($dbHost, $dbUser, $dbPass, $dbName, $port);
        if ($koneksi) {
            break;
        }
        $lastError = mysqli_connect_error();
        $errCode = mysqli_connect_errno();
    } catch (mysqli_sql_exception $e) {
        $lastError = $e->getMessage();
        $errCode = (int) $e->getCode();
        $koneksi = false;
    }

    // Jika server MySQL merespons (akses ditolak / database tidak ditemukan), hentikan fallback port
    if (in_array($errCode, [1045, 1049], true)) {
        break;
    }
}

if (!$koneksi) {
    die('Koneksi database gagal: ' . $lastError);
}

// ==============================================================
// AUTO-SYNC GAMBAR: Memastikan seluruh gambar tersedia di assets/img/
// dan cocok dengan data di database (ayam1.jpg, sambal merah.jpg, dll)
// ==============================================================
$rootDir = dirname(__DIR__);
$imgDir  = $rootDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img';

if (!is_dir($imgDir)) {
    @mkdir($imgDir, 0777, true);
}

// Salin logo geprek.png jika belum sinkron antara root dan assets/img
$logoPngSrc = $imgDir . DIRECTORY_SEPARATOR . 'geprek.png';
$logoPngDst = $rootDir . DIRECTORY_SEPARATOR . 'geprek.png';
if (file_exists($logoPngSrc) && !file_exists($logoPngDst)) {
    @copy($logoPngSrc, $logoPngDst);
} elseif (file_exists($logoPngDst) && !file_exists($logoPngSrc)) {
    @copy($logoPngDst, $logoPngSrc);
}
if (file_exists($logoPngSrc) && !file_exists($imgDir . DIRECTORY_SEPARATOR . 'logo.png')) {
    @copy($logoPngSrc, $imgDir . DIRECTORY_SEPARATOR . 'logo.png');
}

// 1. Salin gambar yang ada di root ke assets/img jika belum ada di assets/img
$rootImages = [
    'tanpa nasi.jpg',
    'sambal merah.jpg',
    'sambal matah.jpg',
    'esteh.jpg',
    'esjeruk.jpg',
    'ektra sambal.jpg',
    'ayam.jpg'
];
foreach ($rootImages as $img) {
    $src = $rootDir . DIRECTORY_SEPARATOR . $img;
    $dst = $imgDir . DIRECTORY_SEPARATOR . $img;
    if (file_exists($src) && !file_exists($dst)) {
        @copy($src, $dst);
    }
}

// 2. Buat alias / duplikasi untuk nama default yang sering digunakan di database
$imageMap = [
    'ayam1.jpg'          => 'sambal merah.jpg',
    'ayam2.jpg'          => 'sambal matah.jpg',
    'teh.jpg'            => 'esteh.jpg',
    'jeruk.jpg'          => 'esjeruk.jpg',
    'ayam.jpg'           => 'sambal merah.jpg',
    'sambal_merah.jpg'   => 'sambal merah.jpg',
    'sambal_matah.jpg'   => 'sambal matah.jpg',
    'tanpa_nasi.jpg'     => 'tanpa nasi.jpg',
    'es_teh.jpg'         => 'esteh.jpg',
    'es_jeruk.jpg'       => 'esjeruk.jpg',
    'extra_sambal.jpg'   => 'ektra sambal.jpg',
    'ekstra sambal.jpg'  => 'ektra sambal.jpg'
];

foreach ($imageMap as $target => $source) {
    $targetPath = $imgDir . DIRECTORY_SEPARATOR . $target;
    $sourcePath = $imgDir . DIRECTORY_SEPARATOR . $source;
    
    if (!file_exists($targetPath)) {
        if (file_exists($sourcePath)) {
            @copy($sourcePath, $targetPath);
        } elseif (file_exists($rootDir . DIRECTORY_SEPARATOR . $source)) {
            @copy($rootDir . DIRECTORY_SEPARATOR . $source, $targetPath);
        }
    }
}

// 3. Sinkronkan data di tabel database jika masih merujuk ke nama lama
if ($koneksi) {
    @mysqli_query($koneksi, "UPDATE menu SET gambar='sambal merah.jpg' WHERE gambar='ayam1.jpg'");
    @mysqli_query($koneksi, "UPDATE menu SET gambar='sambal matah.jpg' WHERE gambar='ayam2.jpg'");
    @mysqli_query($koneksi, "UPDATE menu SET gambar='esteh.jpg' WHERE gambar='teh.jpg'");
    @mysqli_query($koneksi, "UPDATE menu SET gambar='esjeruk.jpg' WHERE gambar='jeruk.jpg'");
    @mysqli_query($koneksi, "UPDATE menu SET gambar='sambal merah.jpg' WHERE (gambar IS NULL OR gambar='') AND kategori='Makanan'");
    @mysqli_query($koneksi, "UPDATE menu SET gambar='esteh.jpg' WHERE (gambar IS NULL OR gambar='') AND kategori='Minuman'");

    // 4. Jalankan auto-migrasi skema & seed idempoten (BOM, Normalisasi Orders, Shift, Multi-role, Store Settings)
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'migrate.php';

    // 5. Muat pengaturan identitas toko secara global
    require_once $rootDir . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'settings_helper.php';
    $storeSettings = get_store_settings($koneksi);
}
?>