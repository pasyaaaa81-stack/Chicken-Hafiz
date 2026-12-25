<?php
/**
 * Sinkronkan status menu ('tersedia' / 'habis') secara otomatis berdasarkan stok bahan_baku di resep_menu.
 * Hanya mengubah menu yang memiliki minimal 1 resep di resep_menu.
 */
if (!function_exists('syncMenuAvailabilityFromStock')) {
    function syncMenuAvailabilityFromStock($koneksi) {
        if (!$koneksi) return;

        $qMenus = @mysqli_query($koneksi, "SELECT DISTINCT menu_id FROM resep_menu");
        if (!$qMenus) return;

        $stmtCheck = mysqli_prepare(
            $koneksi,
            "SELECT COUNT(*) AS kurang_cnt
             FROM resep_menu r
             JOIN bahan_baku b ON b.id = r.bahan_id
             WHERE r.menu_id = ? AND b.stok < r.jumlah_pakai"
        );
        $stmtUpd = mysqli_prepare($koneksi, "UPDATE menu SET status = ? WHERE id = ?");

        while ($m = mysqli_fetch_assoc($qMenus)) {
            $menuId = (int) $m['menu_id'];
            mysqli_stmt_bind_param($stmtCheck, 'i', $menuId);
            mysqli_stmt_execute($stmtCheck);
            $res = mysqli_stmt_get_result($stmtCheck);
            $row = mysqli_fetch_assoc($res);

            $newStatus = (($row['kurang_cnt'] ?? 0) > 0) ? 'habis' : 'tersedia';
            mysqli_stmt_bind_param($stmtUpd, 'si', $newStatus, $menuId);
            mysqli_stmt_execute($stmtUpd);
        }

        if ($stmtCheck) mysqli_stmt_close($stmtCheck);
        if ($stmtUpd) mysqli_stmt_close($stmtUpd);
    }
}

/**
 * Kurangi stok bahan_baku otomatis berdasarkan resep_menu saat pesanan berhasil disimpan,
 * lalu catat log mutasi 'keluar' di stok_log dan sinkronkan status menu.
 *
 * @param mysqli $koneksi
 * @param string $kode_transaksi
 * @param array  $orderItems [['menu_id' => int, 'nama_menu' => string, 'jumlah' => int], ...]
 */
if (!function_exists('deductStockForOrder')) {
    function deductStockForOrder($koneksi, $kode_transaksi, $orderItems) {
        if (!$koneksi || empty($orderItems)) return;

        $stmtRecipe = mysqli_prepare(
            $koneksi,
            "SELECT r.bahan_id, r.jumlah_pakai FROM resep_menu r WHERE r.menu_id = ?"
        );
        $stmtDeduct = mysqli_prepare(
            $koneksi,
            "UPDATE bahan_baku SET stok = GREATEST(0, stok - ?) WHERE id = ?"
        );
        $stmtLog = mysqli_prepare(
            $koneksi,
            "INSERT INTO stok_log (bahan_id, tipe, jumlah, keterangan) VALUES (?, 'keluar', ?, ?)"
        );

        foreach ($orderItems as $item) {
            $menuId = (int) ($item['menu_id'] ?? 0);
            $qty = max(1, (int) ($item['jumlah'] ?? 1));
            $namaMenu = $item['nama_menu'] ?? 'Menu';

            if ($menuId <= 0) continue;

            mysqli_stmt_bind_param($stmtRecipe, 'i', $menuId);
            mysqli_stmt_execute($stmtRecipe);
            $res = mysqli_stmt_get_result($stmtRecipe);

            while ($r = mysqli_fetch_assoc($res)) {
                $bahanId = (int) $r['bahan_id'];
                $totalPakai = (float) $r['jumlah_pakai'] * $qty;
                if ($totalPakai <= 0) continue;

                mysqli_stmt_bind_param($stmtDeduct, 'di', $totalPakai, $bahanId);
                mysqli_stmt_execute($stmtDeduct);

                $ket = "Penjualan $kode_transaksi ($namaMenu x$qty)";
                mysqli_stmt_bind_param($stmtLog, 'ids', $bahanId, $totalPakai, $ket);
                mysqli_stmt_execute($stmtLog);
            }
        }

        if ($stmtRecipe) mysqli_stmt_close($stmtRecipe);
        if ($stmtDeduct) mysqli_stmt_close($stmtDeduct);
        if ($stmtLog) mysqli_stmt_close($stmtLog);

        syncMenuAvailabilityFromStock($koneksi);
    }
}
