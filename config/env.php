<?php
/**
 * Konfigurasi Database Environment (Localhost XAMPP vs Hosting InfinityFree).
 *
 * CARA PAKAI DI INFINITYFREE:
 * Isi 4 nilai di bawah ini sesuai data MySQL dari Control Panel InfinityFree Anda.
 * Selama dijalankan di localhost/XAMPP, sistem otomatis memakai konfigurasi lokal.
 */
$isLocalhost = in_array($_SERVER['HTTP_HOST'] ?? 'localhost', ['localhost', '127.0.0.1', 'localhost:80', 'localhost:8080'], true)
    || php_sapi_name() === 'cli';

if ($isLocalhost) {
    define('DB_HOST', '127.0.0.1');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'hafidz_db');
    define('DB_PORT', 3306); // Otomatis fallback ke 3307 di koneksi.php
} else {
    // GANTI 4 BARIS DI BAWAH INI DENGAN DATA MYSQL INFINITYFREE ANDA:
    define('DB_HOST', 'sqlXXX.infinityfree.com');
    define('DB_USER', 'if0_XXXXXXXX');
    define('DB_PASS', 'PASSWORD_MYSQL_ANDA');
    define('DB_NAME', 'if0_XXXXXXXX_hafidz');
    define('DB_PORT', 3306);
}
