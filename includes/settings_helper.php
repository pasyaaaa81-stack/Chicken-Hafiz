<?php
/**
 * Helper global untuk membaca & memformat pengaturan identitas toko (tabel store_settings).
 */
if (!function_exists('get_store_settings')) {
    function get_store_settings($koneksi = null, $forceRefresh = false) {
        static $cached = null;
        if ($cached !== null && !$forceRefresh) {
            return $cached;
        }

        $defaults = [
            'id' => 1,
            'nama_toko' => 'CHICKEN HAFIZ',
            'slogan' => 'Krispi Juara, Sambal Menggoda',
            'alamat' => 'Bandar Lampung',
            'telepon' => '0812-3456-7890',
            'logo' => 'geprek.png',
            'qris_image' => '',
            'footer_struk' => 'Terima Kasih, Silakan Datang Kembali',
        ];

        if ($koneksi) {
            $res = @mysqli_query($koneksi, "SELECT * FROM store_settings WHERE id = 1 LIMIT 1");
            if ($res && ($row = mysqli_fetch_assoc($res))) {
                $cached = array_merge($defaults, array_filter($row, function ($v) {
                    return $v !== null;
                }));
                return $cached;
            }
        }

        $cached = $defaults;
        return $cached;
    }
}

if (!function_exists('store_logo_path')) {
    function store_logo_path($settings, $prefix = '') {
        $logoFile = !empty($settings['logo']) ? $settings['logo'] : 'geprek.png';
        return $prefix . 'assets/img/' . $logoFile;
    }
}
