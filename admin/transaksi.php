<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

$currentUser = require_owner($koneksi);
$activePage = 'transaksi';

$data = mysqli_query(
    $koneksi,
    "SELECT o.*, COALESCE(GROUP_CONCAT(CONCAT(oi.nama_menu, ' (x', oi.jumlah, ')') ORDER BY oi.id ASC SEPARATOR ', '), '-') AS daftar_item
     FROM orders o
     LEFT JOIN order_items oi ON oi.order_id = o.id
     GROUP BY o.id
     ORDER BY o.id DESC"
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Transaksi - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .badge {
            background: #e2e8f0;
            color: #4a5568;
            padding: 4px 9px;
            border-radius: 16px;
            font-size: 12px;
            font-weight: 600;
        }
        .price { font-weight: 700; color: var(--primary); }
        .btn-hapus {
            background: #ffe5e5;
            color: #e53e3e;
            padding: 7px 11px;
            text-decoration: none;
            border-radius: 6px;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-hapus:hover { opacity: 0.9; }
    </style>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">

    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-receipt" style="color: var(--primary); margin-right: 10px;"></i> Data Transaksi (Per Nota)</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Daftar nota transaksi ter-normalisasi beserta HPP dan margin kotor per pesanan</p>
        </div>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Waktu &amp; Kode</th>
                    <th>Pelanggan &amp; Kasir</th>
                    <th>Detail Menu</th>
                    <th>Pembayaran</th>
                    <th>Total Omzet</th>
                    <th>Laba Kotor</th>
                    <th style="text-align: center;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $no = 1;
                $rowCount = 0;
                if ($data):
                    while($d = mysqli_fetch_assoc($data)):
                        $rowCount++;
                        $kodeTrx = $d['kode_transaksi'] ?? '';
                        $metode = !empty($d['metode_bayar']) ? $d['metode_bayar'] : 'Tunai';
                        $tipe = !empty($d['tipe_pesanan']) ? $d['tipe_pesanan'] : 'Dine-In';
                        $kasirNama = !empty($d['kasir_nama']) ? $d['kasir_nama'] : 'Kasir';
                        $labaKotor = (int)$d['total'] - (int)$d['total_hpp'];
                ?>
                <tr>
                    <td><span class="badge"><?php echo $no++; ?></span></td>
                    <td>
                        <div style="font-size: 13px;"><i class="far fa-clock" style="color: #a0aec0; margin-right: 4px;"></i><?php echo date('d M Y, H:i', strtotime($d['tanggal'])); ?></div>
                        <div style="font-size: 11px; color: var(--text-muted); margin-top: 3px; font-family: monospace;"><?php echo htmlspecialchars($kodeTrx); ?></div>
                    </td>
                    <td>
                        <strong><?php echo htmlspecialchars($d['nama_pembeli']); ?></strong>
                        <div style="margin-top: 4px; display: flex; gap: 5px; flex-wrap: wrap;">
                            <span class="badge" style="font-size: 11px; background: #ebf8ff; color: #2b6cb0;"><?php echo htmlspecialchars($tipe); ?></span>
                            <span class="badge" style="font-size: 11px; background: #edf2f7; color: #4a5568;">Kasir: <?php echo htmlspecialchars($kasirNama); ?></span>
                        </div>
                        <?php if(!empty($d['pesan'])): ?>
                            <div style="font-size: 11.5px; color: #718096; font-style: italic; margin-top: 4px;">"<?php echo htmlspecialchars($d['pesan']); ?>"</div>
                        <?php endif; ?>
                    </td>
                    <td style="font-size: 13px; max-width: 280px;"><?php echo htmlspecialchars($d['daftar_item']); ?></td>
                    <td>
                        <span class="badge" style="background: #f0fff4; color: #276749;">
                            <?php echo htmlspecialchars($metode); ?>
                        </span>
                    </td>
                    <td class="price">Rp <?php echo number_format((int)$d['total'], 0, ',', '.'); ?></td>
                    <td style="font-weight: 700; color: #276749;">
                        Rp <?php echo number_format($labaKotor, 0, ',', '.'); ?>
                        <div style="font-size: 11px; color: var(--text-muted); font-weight: 500;">HPP: Rp <?php echo number_format((int)$d['total_hpp'], 0, ',', '.'); ?></div>
                    </td>
                    <td style="text-align: center; white-space: nowrap;">
                        <a href="../struk.php?kode=<?php echo urlencode($kodeTrx); ?>" target="_blank" class="btn-hapus" style="background: #ebf8ff; color: #2b6cb0; margin-right: 4px;">
                            <i class="fas fa-receipt"></i> Struk
                        </a>
                        <a href="edit_transaksi.php?id=<?php echo (int)$d['id']; ?>" class="btn-hapus" style="background: #eebfbf; color: #c40000; margin-right: 4px;">
                            <i class="fas fa-edit"></i> Edit
                        </a>
                        <a href="hapus_transaksi.php?id=<?php echo (int)$d['id']; ?>" class="btn-hapus" onclick="return confirm('Apakah Anda yakin ingin menghapus nota transaksi ini?')">
                            <i class="fas fa-trash"></i> Hapus
                        </a>
                    </td>
                </tr>
                <?php endwhile; endif; ?>
                
                <?php if($rowCount === 0): ?>
                <tr>
                    <td colspan="8" style="text-align: center; padding: 30px; color: #a0aec0;">
                        <i class="fas fa-box-open" style="font-size: 40px; margin-bottom: 15px; display: block;"></i>
                        Belum ada transaksi tercatat.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
