
<?php

date_default_timezone_set('Asia/Jakarta');

// =============================================
// LOAD ENV
// =============================================

$envFile = __DIR__ . '/env.php';

if (!file_exists($envFile)) {
    die('File konfigurasi database env.php tidak ditemukan.');
}

require_once $envFile;

// =============================================
// DATABASE CONNECTION
// =============================================

mysqli_report(MYSQLI_REPORT_OFF);

$koneksi = mysqli_init();

mysqli_options(
    $koneksi,
    MYSQLI_OPT_CONNECT_TIMEOUT,
    10
);

$connected = @mysqli_real_connect(
    $koneksi,
    DB_HOST,
    DB_USER,
    DB_PASS,
    DB_NAME,
    DB_PORT
);

if (!$connected) {
    error_log(
        'Database error: ' . mysqli_connect_error()
    );

    die('Koneksi database gagal. Periksa konfigurasi hosting.');
}

mysqli_set_charset($koneksi, 'utf8mb4');

// =============================================
// DIRECTORY
// =============================================

$rootDir = dirname(__DIR__);

$imgDir = $rootDir . '/assets/img';

if (!is_dir($imgDir)) {
    @mkdir($imgDir, 0755, true);
}

// =============================================
// IMAGE SYNCHRONIZATION
// =============================================

$rootImages = [
    'tanpa nasi.jpg',
    'sambal merah.jpg',
    'sambal matah.jpg',
    'esteh.jpg',
    'esjeruk.jpg',
    'ektra sambal.jpg',
    'ayam.jpg',
    'ati_ampela.jpg',
    'usus.jpg',
    'ceker.jpg',
    'nasi_putih.jpg'
];

foreach ($rootImages as $img) {

    $src = $rootDir . '/' . $img;
    $dst = $imgDir . '/' . $img;

    if (file_exists($src) && !file_exists($dst)) {
        @copy($src, $dst);
    }
}

// =============================================
// IMAGE ALIAS
// =============================================

$imageMap = [
    'ayam1.jpg' => 'sambal merah.jpg',
    'ayam2.jpg' => 'sambal matah.jpg',
    'teh.jpg' => 'esteh.jpg',
    'jeruk.jpg' => 'esjeruk.jpg',
    'sambal_merah.jpg' => 'sambal merah.jpg',
    'sambal_matah.jpg' => 'sambal matah.jpg',
    'tanpa_nasi.jpg' => 'tanpa nasi.jpg',
    'es_teh.jpg' => 'esteh.jpg',
    'es_jeruk.jpg' => 'esjeruk.jpg',
    'extra_sambal.jpg' => 'ektra sambal.jpg',
    'ekstra sambal.jpg' => 'ektra sambal.jpg'
];

foreach ($imageMap as $target => $source) {

    $targetPath = $imgDir . '/' . $target;
    $sourcePath = $imgDir . '/' . $source;

    if (!file_exists($targetPath) && file_exists($sourcePath)) {
        @copy($sourcePath, $targetPath);
    }
}

// =============================================
// IMAGE DATABASE SYNCHRONIZATION
// =============================================

$imageQueries = [
    "UPDATE menu SET gambar='sambal merah.jpg'
     WHERE gambar='ayam1.jpg'",

    "UPDATE menu SET gambar='sambal matah.jpg'
     WHERE gambar='ayam2.jpg'",

    "UPDATE menu SET gambar='esteh.jpg'
     WHERE gambar='teh.jpg'",

    "UPDATE menu SET gambar='esjeruk.jpg'
     WHERE gambar='jeruk.jpg'",

    "UPDATE menu SET gambar='sambal merah.jpg'
     WHERE (gambar IS NULL OR gambar='')
     AND kategori='Makanan'",

    "UPDATE menu SET gambar='esteh.jpg'
     WHERE (gambar IS NULL OR gambar='')
     AND kategori='Minuman'"
];

foreach ($imageQueries as $query) {
    @mysqli_query($koneksi, $query);
}

// =============================================
// DATABASE MIGRATION
// =============================================

$migrateFile = __DIR__ . '/migrate.php';

if (file_exists($migrateFile)) {
    require_once $migrateFile;
}

// =============================================
// STORE SETTINGS
// =============================================

$settingsFile = $rootDir . '/includes/settings_helper.php';

if (file_exists($settingsFile)) {

    require_once $settingsFile;

    if (function_exists('get_store_settings')) {
        $storeSettings = get_store_settings($koneksi);
    }
}

?>
