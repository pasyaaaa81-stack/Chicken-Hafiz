<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';
include '../includes/bom_helper.php';

$currentUser = require_owner($koneksi);
$flashMsg = '';
$flashType = 'success';

// 1. Tambah Bahan Baku Baru
if (isset($_POST['tambah_bahan'])) {
    $nama = trim($_POST['nama_bahan'] ?? '');
    $satuan = trim($_POST['satuan'] ?? 'pcs');
    $stok = max(0, (float) ($_POST['stok'] ?? 0));
    $stokMin = max(0, (float) ($_POST['stok_minimum'] ?? 10));
    $hargaSat = max(0, intval($_POST['harga_per_satuan'] ?? 0));

    if ($nama !== '') {
        $stmt = mysqli_prepare($koneksi, "INSERT INTO bahan_baku (nama_bahan, satuan, stok, stok_minimum, harga_per_satuan) VALUES (?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'ssddi', $nama, $satuan, $stok, $stokMin, $hargaSat);
        mysqli_stmt_execute($stmt);
        $newId = mysqli_insert_id($koneksi);
        mysqli_stmt_close($stmt);

        if ($stok > 0 && $newId > 0) {
            $stmtLog = mysqli_prepare($koneksi, "INSERT INTO stok_log (bahan_id, tipe, jumlah, keterangan) VALUES (?, 'masuk', ?, 'Stok awal bahan baru')");
            mysqli_stmt_bind_param($stmtLog, 'id', $newId, $stok);
            mysqli_stmt_execute($stmtLog);
            mysqli_stmt_close($stmtLog);
        }
        $flashMsg = 'Bahan baku "' . $nama . '" berhasil ditambahkan.';
    }
}

// 2. Restok (+) Bahan Baku
if (isset($_POST['restok_bahan'])) {
    $bahanId = intval($_POST['bahan_id'] ?? 0);
    $tambahQty = (float) ($_POST['tambah_qty'] ?? 0);
    $catatan = trim($_POST['catatan_restok'] ?? 'Restok masuk');

    if ($bahanId > 0 && $tambahQty > 0) {
        $stmtUpd = mysqli_prepare($koneksi, "UPDATE bahan_baku SET stok = stok + ? WHERE id = ?");
        mysqli_stmt_bind_param($stmtUpd, 'di', $tambahQty, $bahanId);
        mysqli_stmt_execute($stmtUpd);
        mysqli_stmt_close($stmtUpd);

        $ket = $catatan !== '' ? $catatan : 'Restok bahan masuk';
        $stmtLog = mysqli_prepare($koneksi, "INSERT INTO stok_log (bahan_id, tipe, jumlah, keterangan) VALUES (?, 'masuk', ?, ?)");
        mysqli_stmt_bind_param($stmtLog, 'ids', $bahanId, $tambahQty, $ket);
        mysqli_stmt_execute($stmtLog);
        mysqli_stmt_close($stmtLog);

        syncMenuAvailabilityFromStock($koneksi);
        $flashMsg = 'Stok berhasil ditambahkan (+' . $tambahQty . ') dan status menu otomatis diperbarui.';
    }
}

// 3. Penyesuaian Cepat / Edit Minimum & Harga Satuan
if (isset($_POST['update_bahan'])) {
    $bahanId = intval($_POST['bahan_id'] ?? 0);
    $stokBaru = max(0, (float) ($_POST['stok'] ?? 0));
    $stokMin = max(0, (float) ($_POST['stok_minimum'] ?? 10));
    $hargaSat = max(0, intval($_POST['harga_per_satuan'] ?? 0));

    if ($bahanId > 0) {
        $stmtUpd = mysqli_prepare($koneksi, "UPDATE bahan_baku SET stok = ?, stok_minimum = ?, harga_per_satuan = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmtUpd, 'ddii', $stokBaru, $stokMin, $hargaSat, $bahanId);
        mysqli_stmt_execute($stmtUpd);
        mysqli_stmt_close($stmtUpd);

        $stmtLog = mysqli_prepare($koneksi, "INSERT INTO stok_log (bahan_id, tipe, jumlah, keterangan) VALUES (?, 'penyesuaian', ?, 'Penyesuaian stok oleh Owner')");
        mysqli_stmt_bind_param($stmtLog, 'id', $bahanId, $stokBaru);
        mysqli_stmt_execute($stmtLog);
        mysqli_stmt_close($stmtLog);

        syncMenuAvailabilityFromStock($koneksi);
        $flashMsg = 'Data bahan baku diperbarui dan status menu disinkronkan.';
    }
}

// 4. Hapus Bahan Baku
if (isset($_GET['hapus'])) {
    $hapusId = intval($_GET['hapus']);
    if ($hapusId > 0) {
        $stmtDel = mysqli_prepare($koneksi, "DELETE FROM bahan_baku WHERE id = ?");
        mysqli_stmt_bind_param($stmtDel, 'i', $hapusId);
        mysqli_stmt_execute($stmtDel);
        mysqli_stmt_close($stmtDel);
        syncMenuAvailabilityFromStock($koneksi);
        header('Location: bahan_baku.php');
        exit;
    }
}

// Ambil seluruh bahan_baku
$bahanList = [];
$lowStockList = [];
$nilaiInventori = 0;
$qBahan = mysqli_query($koneksi, "SELECT * FROM bahan_baku ORDER BY (stok <= stok_minimum) DESC, nama_bahan ASC");
if ($qBahan) {
    while ($b = mysqli_fetch_assoc($qBahan)) {
        $bahanList[] = $b;
        $nilaiInventori += ((float)$b['stok'] * (int)$b['harga_per_satuan']);
        if ((float)$b['stok'] <= (float)$b['stok_minimum']) {
            $lowStockList[] = $b;
        }
    }
}

// Ambil 25 log mutasi stok terbaru
$stokLogs = [];
$qLogs = mysqli_query($koneksi, "SELECT l.*, b.nama_bahan, b.satuan FROM stok_log l JOIN bahan_baku b ON b.id = l.bahan_id ORDER BY l.id DESC LIMIT 25");
if ($qLogs) {
    while ($lg = mysqli_fetch_assoc($qLogs)) {
        $stokLogs[] = $lg;
    }
}

$activePage = 'bahan_baku';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok Bahan Baku (BOM) - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">
    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-boxes" style="color: var(--primary); margin-right: 10px;"></i> Manajemen Stok Bahan Baku (BOM)</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Stok berkurang otomatis setiap penjualan kasir dan mengubah status menu ke "Habis" bila bahan kosong</p>
        </div>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <?php if ($flashMsg !== ''): ?>
        <div style="background: #f0fff4; border: 1px solid #9ae6b4; color: #22543d; padding: 12px 16px; border-radius: 10px; font-weight: 600; margin-bottom: 18px;">
            <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($flashMsg); ?>
        </div>
    <?php endif; ?>

    <?php if (count($lowStockList) > 0): ?>
        <div style="background: #fff5f5; border: 1px solid #feb2b2; color: #c53030; padding: 14px 18px; border-radius: 12px; margin-bottom: 22px; font-size: 14px;">
            <strong><i class="fas fa-exclamation-triangle"></i> Peringatan Stok Menipis (<?php echo count($lowStockList); ?> bahan):</strong>
            <?php
            $names = array_map(function($x) {
                return htmlspecialchars($x['nama_bahan']) . ' (' . rtrim(rtrim(number_format((float)$x['stok'], 2, '.', ''), '0'), '.') . ' ' . htmlspecialchars($x['satuan']) . ')';
            }, $lowStockList);
            echo implode(', ', $names);
            ?>
        </div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="card-container" style="grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); margin-bottom: 24px;">
        <div class="card card-blue">
            <div class="card-info">
                <h3>Jenis Bahan Baku</h3>
                <p><?php echo count($bahanList); ?></p>
                <div class="card-subtitle">Terdaftar di gudang BOM</div>
            </div>
            <div class="card-icon"><i class="fas fa-cubes"></i></div>
        </div>
        <div class="card card-red">
            <div class="card-info">
                <h3>Stok Menipis / Habis</h3>
                <p><?php echo count($lowStockList); ?></p>
                <div class="card-subtitle">Perlu segera restok</div>
            </div>
            <div class="card-icon"><i class="fas fa-exclamation-triangle"></i></div>
        </div>
        <div class="card card-green">
            <div class="card-info">
                <h3>Nilai Aset Bahan</h3>
                <p style="font-size: 24px;">Rp <?php echo number_format($nilaiInventori, 0, ',', '.'); ?></p>
                <div class="card-subtitle">Estimasi nilai stok aktif</div>
            </div>
            <div class="card-icon"><i class="fas fa-coins"></i></div>
        </div>
    </div>

    <!-- Form Tambah Bahan Baru -->
    <div class="dashboard-panel" style="margin-bottom: 24px;">
        <div class="panel-header">
            <h2><i class="fas fa-plus-circle" style="color: var(--primary);"></i> Tambah Bahan Baku Baru</h2>
            <a href="resep.php" style="font-size: 13px; color: var(--primary); font-weight: 700; text-decoration: none;">Atur Resep Menu (BOM) &rarr;</a>
        </div>
        <form method="POST" style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr 1.2fr auto; gap: 12px; align-items: end;">
            <div>
                <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 5px;">Nama Bahan</label>
                <input type="text" name="nama_bahan" placeholder="Contoh: Tepung Krispi" required style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 8px;">
            </div>
            <div>
                <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 5px;">Satuan</label>
                <input type="text" name="satuan" placeholder="gram / pcs" required style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 8px;">
            </div>
            <div>
                <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 5px;">Stok Awal</label>
                <input type="number" step="0.5" min="0" name="stok" value="50" required style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 8px;">
            </div>
            <div>
                <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 5px;">Batas Min.</label>
                <input type="number" step="0.5" min="0" name="stok_minimum" value="10" required style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 8px;">
            </div>
            <div>
                <label style="display: block; font-size: 12px; font-weight: 600; margin-bottom: 5px;">Harga/Satuan (Rp)</label>
                <input type="number" min="0" name="harga_per_satuan" value="1000" required style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 8px;">
            </div>
            <button type="submit" name="tambah_bahan" class="btn-filter" style="background: var(--primary); padding: 11px 18px;">
                <i class="fas fa-plus"></i> Tambah
            </button>
        </form>
    </div>

    <!-- Tabel Stok Bahan Baku -->
    <div class="table-container" style="margin-bottom: 24px;">
        <h2 style="font-size: 16px; font-weight: 700; margin-bottom: 12px;"><i class="fas fa-warehouse" style="color: var(--primary);"></i> Daftar Stok Bahan Baku</h2>
        <table>
            <thead>
                <tr>
                    <th>Bahan Baku</th>
                    <th>Stok Saat Ini</th>
                    <th>Batas Min.</th>
                    <th>Harga/Satuan</th>
                    <th>Status</th>
                    <th>Restok Cepat (+)</th>
                    <th style="text-align: center;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bahanList as $b): ?>
                    <?php
                        $stokVal = (float) $b['stok'];
                        $minVal = (float) $b['stok_minimum'];
                        $isEmpty = ($stokVal <= 0);
                        $isLow = ($stokVal > 0 && $stokVal <= $minVal);
                    ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($b['nama_bahan']); ?></strong></td>
                        <td style="font-weight: 700; font-size: 15px;">
                            <?php echo rtrim(rtrim(number_format($stokVal, 2, '.', ''), '0'), '.'); ?>
                            <span style="color: var(--text-muted); font-size: 12px;"><?php echo htmlspecialchars($b['satuan']); ?></span>
                        </td>
                        <td><?php echo rtrim(rtrim(number_format($minVal, 2, '.', ''), '0'), '.'); ?> <?php echo htmlspecialchars($b['satuan']); ?></td>
                        <td>Rp <?php echo number_format((int)$b['harga_per_satuan'], 0, ',', '.'); ?></td>
                        <td>
                            <?php if ($isEmpty): ?>
                                <span style="background: #fed7d7; color: #c53030; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 700;">Habis</span>
                            <?php elseif ($isLow): ?>
                                <span style="background: #feebc8; color: #c05621; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 700;">Menipis</span>
                            <?php else: ?>
                                <span style="background: #c6f6d5; color: #22543d; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 700;">Aman</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="POST" style="display: flex; gap: 6px; align-items: center;">
                                <input type="hidden" name="bahan_id" value="<?php echo (int)$b['id']; ?>">
                                <input type="number" step="1" min="1" name="tambah_qty" placeholder="+Qty" required style="width: 75px; padding: 6px 8px; border: 1px solid #cbd5e0; border-radius: 6px; font-size: 12px;">
                                <button type="submit" name="restok_bahan" style="background: #38a169; color: white; border: none; padding: 6px 10px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer;">
                                    + Restok
                                </button>
                            </form>
                        </td>
                        <td style="text-align: center; white-space: nowrap;">
                            <a href="bahan_baku.php?hapus=<?php echo (int)$b['id']; ?>" onclick="return confirm('Hapus bahan baku ini? Resep terkait juga akan terhapus.')" style="background: #ffe5e5; color: #e53e3e; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600;">
                                <i class="fas fa-trash"></i> Hapus
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Log Mutasi Stok Terbaru -->
    <div class="table-container">
        <h2 style="font-size: 16px; font-weight: 700; margin-bottom: 12px;"><i class="fas fa-history" style="color: var(--primary);"></i> Riwayat Mutasi Stok Terbaru (Auto-Deduction &amp; Restok)</h2>
        <table>
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Bahan Baku</th>
                    <th>Tipe</th>
                    <th>Jumlah</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($stokLogs) === 0): ?>
                    <tr><td colspan="5" style="text-align: center; padding: 24px; color: var(--text-muted);">Belum ada riwayat mutasi stok.</td></tr>
                <?php else: ?>
                    <?php foreach ($stokLogs as $lg): ?>
                        <tr>
                            <td style="font-size: 12.5px; color: var(--text-muted);"><?php echo date('d M Y, H:i', strtotime($lg['created_at'])); ?></td>
                            <td><strong><?php echo htmlspecialchars($lg['nama_bahan']); ?></strong></td>
                            <td>
                                <?php if ($lg['tipe'] === 'keluar'): ?>
                                    <span style="background: #fed7d7; color: #c53030; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700;">Keluar (-)</span>
                                <?php elseif ($lg['tipe'] === 'masuk'): ?>
                                    <span style="background: #c6f6d5; color: #22543d; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700;">Masuk (+)</span>
                                <?php else: ?>
                                    <span style="background: #ebf8ff; color: #2b6cb0; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700;">Penyesuaian</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight: 700;">
                                <?php echo rtrim(rtrim(number_format((float)$lg['jumlah'], 2, '.', ''), '0'), '.'); ?> <?php echo htmlspecialchars($lg['satuan']); ?>
                            </td>
                            <td style="font-size: 13px;"><?php echo htmlspecialchars($lg['keterangan']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
