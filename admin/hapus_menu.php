<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

require_owner($koneksi);

$id = intval($_GET['id'] ?? 0);
if ($id > 0) {
    $stmt = mysqli_prepare($koneksi, "SELECT gambar FROM menu WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $d = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    // Bersihkan resep_menu terkait agar tidak meninggalkan data yatim
    $delResep = mysqli_prepare($koneksi, "DELETE FROM resep_menu WHERE menu_id = ?");
    if ($delResep) {
        mysqli_stmt_bind_param($delResep, 'i', $id);
        mysqli_stmt_execute($delResep);
        mysqli_stmt_close($delResep);
    }

    // Hapus record di database terlebih dahulu
    $del = mysqli_prepare($koneksi, "DELETE FROM menu WHERE id = ?");
    mysqli_stmt_bind_param($del, 'i', $id);
    mysqli_stmt_execute($del);
    mysqli_stmt_close($del);

    // Hanya hapus file gambar jika tidak dipakai menu lain & bukan gambar bawaan bersama
    if ($d && !empty($d['gambar'])) {
        $protectedImages = [
            'ayam.jpg',
            'sambal merah.jpg',
            'sambal matah.jpg',
            'tanpa nasi.jpg',
            'esteh.jpg',
            'esjeruk.jpg',
            'ektra sambal.jpg',
            'ekstra sambal.jpg',
            'geprek.png',
            'logo.jpg',
            'logo.png'
        ];
        $imgName = $d['gambar'];
        if (!in_array(strtolower($imgName), $protectedImages, true)) {
            $chk = mysqli_prepare($koneksi, "SELECT COUNT(*) AS cnt FROM menu WHERE gambar = ?");
            mysqli_stmt_bind_param($chk, 's', $imgName);
            mysqli_stmt_execute($chk);
            $chkRes = mysqli_stmt_get_result($chk);
            $chkRow = mysqli_fetch_assoc($chkRes);
            mysqli_stmt_close($chk);

            if (($chkRow['cnt'] ?? 0) == 0) {
                $filePath = dirname(__DIR__) . '/assets/img/' . basename($imgName);
                if (file_exists($filePath)) {
                    @unlink($filePath);
                }
            }
        }
    }
}

header('Location: menu.php');
exit;
