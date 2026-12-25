<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

require_owner($koneksi);

$id = intval($_GET['id'] ?? 0);
if ($id > 0) {
    $stmt = mysqli_prepare($koneksi, "SELECT status FROM menu WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if ($row) {
        $newStatus = ($row['status'] === 'habis') ? 'tersedia' : 'habis';
        $upd = mysqli_prepare($koneksi, "UPDATE menu SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, 'si', $newStatus, $id);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);
    }
}

header('Location: menu.php');
exit;
