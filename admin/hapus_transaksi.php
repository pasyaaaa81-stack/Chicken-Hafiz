<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

require_owner($koneksi);

$id = intval($_GET['id'] ?? 0);
if ($id > 0) {
    $stmt = mysqli_prepare($koneksi, "DELETE FROM orders WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

header('Location: transaksi.php');
exit;
