<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

$currentUser = require_owner($koneksi);
$flashMsg = '';

// Filter tanggal (default bulan ini)
$tgl_mulai = $_GET['tgl_mulai'] ?? date('Y-m-01');
$tgl_selesai = $_GET['tgl_selesai'] ?? date('Y-m-d');

// Tambah Pengeluaran
if (isset($_POST['tambah_pengeluaran'])) {
    $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
    $kategori = trim($_POST['kategori'] ?? 'Bahan Baku');
    $keterangan = trim($_POST['keterangan'] ?? '');
    $nominal = max(0, intval($_POST['nominal'] ?? 0));
    $dicatatOleh = $currentUser['nama_lengkap'];

    if ($keterangan !== '' && $nominal > 0) {
        $stmt = mysqli_prepare($koneksi, "INSERT INTO pengeluaran (tanggal, kategori, keterangan, nominal, dicatat_oleh) VALUES (?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'sssis', $tanggal, $kategori, $keterangan, $nominal, $dicatatOleh);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $flashMsg = 'Pengeluaran berhasil dicatat.';
    }
}

// Hapus Pengeluaran
if (isset($_GET['hapus'])) {
    $hapusId = intval($_GET['hapus']);
    if ($hapusId > 0) {
        $stmtDel = mysqli_prepare($koneksi, "DELETE FROM pengeluaran WHERE id = ?");
        mysqli_stmt_bind_param($stmtDel, 'i', $hapusId);
        mysqli_stmt_execute($stmtDel);
        mysqli_stmt_close($stmtDel);
        header('Location: pengeluaran.php?tgl_mulai=' . urlencode($tgl_mulai) . '&tgl_selesai=' . urlencode($tgl_selesai));
        exit;
    }
}

// Query Pengeluaran periode terpilih
$stmtList = mysqli_prepare($koneksi, "SELECT * FROM pengeluaran WHERE tanggal BETWEEN ? AND ? ORDER BY tanggal DESC, id DESC");
mysqli_stmt_bind_param($stmtList, 'ss', $tgl_mulai, $tgl_selesai);
mysqli_stmt_execute($stmtList);
$resList = mysqli_stmt_get_result($stmtList);
$rows = [];
$totalPengeluaran = 0;
while ($r = mysqli_fetch_assoc($resList)) {
    $rows[] = $r;
    $totalPengeluaran += (int) $r['nominal'];
}
mysqli_stmt_close($stmtList);

$activePage = 'pengeluaran';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengeluaran Harian - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">
    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-wallet" style="color: var(--primary); margin-right: 10px;"></i> Pengeluaran Operasional Harian</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Catat belanja bahan baku, gas, minyak, listrik, dan operasional untuk menghitung Laba Bersih</p>
        </div>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <?php if ($flashMsg !== ''): ?>
        <div style="background: #f0fff4; border: 1px solid #9ae6b4; color: #22543d; padding: 12px 16px; border-radius: 10px; font-weight: 600; margin-bottom: 20px;">
            <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($flashMsg); ?>
        </div>
    <?php endif; ?>

    <!-- Filter & KPI -->
    <div class="report-toolbar">
        <form method="GET" class="report-filter-form">
            <label style="font-size: 13px; font-weight: 600;">Periode:</label>
            <input type="date" name="tgl_mulai" value="<?php echo htmlspecialchars($tgl_mulai); ?>" required>
            <span>s/d</span>
            <input type="date" name="tgl_selesai" value="<?php echo htmlspecialchars($tgl_selesai); ?>" required>
            <button type="submit" class="btn-filter"><i class="fas fa-filter"></i> Filter</button>
        </form>
        <div style="font-size: 15px; font-weight: 800; color: #c53030;">
            Total Pengeluaran Periode: Rp <?php echo number_format($totalPengeluaran, 0, ',', '.'); ?>
        </div>
    </div>

    <div class="dashboard-grid-2" style="grid-template-columns: 1fr 1.6fr; align-items: start;">
        <!-- Form Tambah Pengeluaran -->
        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-plus-circle" style="color: var(--primary);"></i> Catat Pengeluaran</h2>
            </div>
            <form method="POST">
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Tanggal</label>
                    <input type="date" name="tanggal" value="<?php echo date('Y-m-d'); ?>" required style="padding: 10px 12px;">
                </div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Kategori</label>
                    <select name="kategori" required style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 10px; background: #f8fafc;">
                        <option value="Bahan Baku">Bahan Baku (Ayam, Cabai, Beras)</option>
                        <option value="Gas & Listrik">Gas &amp; Listrik</option>
                        <option value="Kemasan & Plastik">Kemasan &amp; Plastik</option>
                        <option value="Gaji Karyawan">Gaji / Upah Karyawan</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Keterangan</label>
                    <input type="text" name="keterangan" placeholder="Contoh: Beli 10kg ayam potong & minyak" required style="padding: 10px 12px;">
                </div>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Nominal (Rp)</label>
                    <input type="number" name="nominal" min="500" step="500" placeholder="Contoh: 250000" required style="padding: 10px 12px;">
                </div>
                <button type="submit" name="tambah_pengeluaran" class="btn-checkout" style="padding: 13px; font-size: 14px;">
                    <i class="fas fa-save"></i> Simpan Pengeluaran
                </button>
            </form>
        </div>

        <!-- Daftar Pengeluaran -->
        <div class="table-container">
            <h2 style="font-size: 16px; font-weight: 700; margin-bottom: 10px;"><i class="fas fa-list" style="color: var(--primary);"></i> Riwayat Pengeluaran (<?php echo count($rows); ?> data)</h2>
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Kategori</th>
                        <th>Keterangan</th>
                        <th style="text-align: right;">Nominal</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($rows) === 0): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 30px; color: var(--text-muted);">Belum ada pengeluaran tercatat pada periode ini.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?php echo date('d M Y', strtotime($row['tanggal'])); ?></td>
                                <td><span style="background: #edf2f7; color: #4a5568; padding: 4px 10px; border-radius: 14px; font-size: 12px; font-weight: 600;"><?php echo htmlspecialchars($row['kategori']); ?></span></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['keterangan']); ?></strong>
                                    <div style="font-size: 11px; color: var(--text-muted);">Dicatat: <?php echo htmlspecialchars($row['dicatat_oleh']); ?></div>
                                </td>
                                <td style="text-align: right; font-weight: 700; color: #c53030;">
                                    Rp <?php echo number_format($row['nominal'], 0, ',', '.'); ?>
                                </td>
                                <td style="text-align: center;">
                                    <a href="pengeluaran.php?hapus=<?php echo (int)$row['id']; ?>&tgl_mulai=<?php echo urlencode($tgl_mulai); ?>&tgl_selesai=<?php echo urlencode($tgl_selesai); ?>"
                                       onclick="return confirm('Hapus catatan pengeluaran ini?')"
                                       style="background: #ffe5e5; color: #e53e3e; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600;">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
