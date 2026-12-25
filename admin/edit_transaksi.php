<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

$currentUser = require_owner($koneksi);
$activePage = 'transaksi';

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: transaksi.php');
    exit;
}

$stmt = mysqli_prepare($koneksi, "SELECT * FROM orders WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$data) {
    header('Location: transaksi.php');
    exit;
}

if (isset($_POST['submit'])) {
    $nama_pembeli = trim($_POST['nama_pembeli'] ?? '');
    $pesan = trim($_POST['pesan'] ?? '');
    $tipe_pesanan = in_array($_POST['tipe_pesanan'] ?? '', ['Dine-In', 'Takeaway'], true) ? $_POST['tipe_pesanan'] : 'Dine-In';
    $metode_bayar = in_array($_POST['metode_bayar'] ?? '', ['Tunai', 'QRIS', 'Transfer'], true) ? $_POST['metode_bayar'] : 'Tunai';

    if ($nama_pembeli !== '') {
        $upd = mysqli_prepare($koneksi, "UPDATE orders SET nama_pembeli = ?, pesan = ?, tipe_pesanan = ?, metode_bayar = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, 'ssssi', $nama_pembeli, $pesan, $tipe_pesanan, $metode_bayar, $id);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);

        header('Location: transaksi.php');
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Transaksi - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .form-container {
            background: white;
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            max-width: 600px;
        }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-main); }
        .form-group input, .form-group textarea, .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-family: 'Inter', sans-serif;
            font-size: 15px;
            background: #f8fafc;
        }
        .btn-simpan {
            background: var(--primary);
            color: white;
            padding: 15px 25px;
            border: none;
            cursor: pointer;
            border-radius: 8px;
            font-weight: 700;
            font-size: 16px;
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
        }
        .btn-batal { display: block; text-align: center; margin-top: 15px; color: var(--text-muted); text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">

    <div class="dashboard-header">
        <h1><i class="fas fa-edit"></i> Edit Nota Transaksi (<?php echo htmlspecialchars($data['kode_transaksi']); ?>)</h1>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <div class="form-container">
        <form method="POST">
            <div class="form-group">
                <label>Nama Pelanggan / Meja</label>
                <input type="text" name="nama_pembeli" value="<?php echo htmlspecialchars($data['nama_pembeli']); ?>" required>
            </div>
            
            <div class="form-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div>
                    <label>Tipe Pesanan</label>
                    <select name="tipe_pesanan">
                        <option value="Dine-In" <?php echo ($data['tipe_pesanan'] === 'Dine-In') ? 'selected' : ''; ?>>Dine-In</option>
                        <option value="Takeaway" <?php echo ($data['tipe_pesanan'] === 'Takeaway') ? 'selected' : ''; ?>>Takeaway</option>
                    </select>
                </div>
                <div>
                    <label>Metode Pembayaran</label>
                    <select name="metode_bayar">
                        <option value="Tunai" <?php echo ($data['metode_bayar'] === 'Tunai') ? 'selected' : ''; ?>>Tunai</option>
                        <option value="QRIS" <?php echo ($data['metode_bayar'] === 'QRIS') ? 'selected' : ''; ?>>QRIS</option>
                        <option value="Transfer" <?php echo ($data['metode_bayar'] === 'Transfer') ? 'selected' : ''; ?>>Transfer</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Catatan Pesanan</label>
                <textarea name="pesan" rows="3"><?php echo htmlspecialchars($data['pesan']); ?></textarea>
            </div>

            <div style="background: #f8fafc; padding: 12px 15px; border-radius: 8px; margin-bottom: 20px; font-size: 13px; color: var(--text-muted);">
                Total Nota: <strong style="color: var(--primary);">Rp <?php echo number_format((int)$data['total'], 0, ',', '.'); ?></strong>
                &nbsp;|&nbsp; HPP: <strong>Rp <?php echo number_format((int)$data['total_hpp'], 0, ',', '.'); ?></strong>
            </div>
            
            <button type="submit" name="submit" class="btn-simpan">
                <i class="fas fa-save"></i> Perbarui Nota Transaksi
            </button>
            <a href="transaksi.php" class="btn-batal">Batal</a>
        </form>
    </div>

</div>

</body>
</html>
