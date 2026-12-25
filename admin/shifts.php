<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

$currentUser = require_owner($koneksi);

$shifts = [];
$qShifts = mysqli_query($koneksi, "SELECT * FROM shifts ORDER BY id DESC");
if ($qShifts) {
    while ($s = mysqli_fetch_assoc($qShifts)) {
        // Jika shift masih buka, hitung live stats dari orders
        if ($s['status'] === 'buka') {
            $sid = (int) $s['id'];
            $st = mysqli_fetch_assoc(mysqli_query(
                $koneksi,
                "SELECT
                    COUNT(*) AS jml_trx,
                    COALESCE(SUM(CASE WHEN metode_bayar='Tunai' THEN total ELSE 0 END), 0) AS total_tunai,
                    COALESCE(SUM(CASE WHEN metode_bayar<>'Tunai' THEN total ELSE 0 END), 0) AS total_nontunai
                 FROM orders WHERE shift_id = $sid"
            ));
            $s['total_transaksi'] = (int) ($st['jml_trx'] ?? 0);
            $s['total_tunai_sistem'] = (int) ($st['total_tunai'] ?? 0);
            $s['total_nontunai_sistem'] = (int) ($st['total_nontunai'] ?? 0);
        }
        $shifts[] = $s;
    }
}

$activePage = 'shifts';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Shift Kasir - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">
    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-user-clock" style="color: var(--primary); margin-right: 10px;"></i> Rekap &amp; Audit Shift Kasir</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Pantau jadwal buka/tutup laci kasir serta perbandingan kas sistem dan uang fisik</p>
        </div>
        <div class="user-info">
            <a href="../shift.php" style="text-decoration: none; color: var(--primary); font-weight: 700; font-size: 13px; margin-right: 14px;">
                <i class="fas fa-cash-register"></i> Buka Halaman Shift POS
            </a>
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Kasir</th>
                    <th>Waktu Buka / Tutup</th>
                    <th>Modal Awal</th>
                    <th>Tunai Sistem</th>
                    <th>Non-Tunai</th>
                    <th>Uang Fisik</th>
                    <th>Selisih</th>
                    <th>Status</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($shifts) === 0): ?>
                    <tr><td colspan="10" style="text-align: center; padding: 30px; color: var(--text-muted);">Belum ada shift kasir tercatat.</td></tr>
                <?php else: ?>
                    <?php foreach ($shifts as $s): ?>
                        <tr>
                            <td><strong>#<?php echo (int)$s['id']; ?></strong><div style="font-size: 11px; color: var(--text-muted);"><?php echo (int)$s['total_transaksi']; ?> nota</div></td>
                            <td><strong><?php echo htmlspecialchars($s['kasir_nama']); ?></strong></td>
                            <td style="font-size: 12.5px;">
                                <div>Buka: <?php echo date('d M Y H:i', strtotime($s['waktu_buka'])); ?></div>
                                <div style="color: var(--text-muted);">Tutup: <?php echo $s['waktu_tutup'] ? date('d M Y H:i', strtotime($s['waktu_tutup'])) : '-'; ?></div>
                            </td>
                            <td>Rp <?php echo number_format((int)$s['modal_awal'], 0, ',', '.'); ?></td>
                            <td style="font-weight: 600; color: #276749;">Rp <?php echo number_format((int)$s['total_tunai_sistem'], 0, ',', '.'); ?></td>
                            <td style="font-weight: 600; color: #2b6cb0;">Rp <?php echo number_format((int)$s['total_nontunai_sistem'], 0, ',', '.'); ?></td>
                            <td><?php echo $s['uang_fisik_akhir'] !== null ? 'Rp ' . number_format((int)$s['uang_fisik_akhir'], 0, ',', '.') : '-'; ?></td>
                            <td>
                                <?php if ($s['selisih'] === null): ?>
                                    -
                                <?php else: ?>
                                    <?php $sl = (int)$s['selisih']; ?>
                                    <span style="font-weight: 700; color: <?php echo $sl >= 0 ? '#276749' : '#c53030'; ?>;">
                                        <?php echo ($sl > 0 ? '+' : ($sl < 0 ? '-' : '')) . ' Rp ' . number_format(abs($sl), 0, ',', '.'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($s['status'] === 'buka'): ?>
                                    <span style="background:#c6f6d5;color:#22543d;padding:4px 10px;border-radius:12px;font-size:12px;font-weight:700;">Buka</span>
                                <?php else: ?>
                                    <span style="background:#edf2f7;color:#4a5568;padding:4px 10px;border-radius:12px;font-size:12px;font-weight:700;">Tutup</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size: 12.5px; color: var(--text-muted);"><?php echo !empty($s['catatan_tutup']) ? htmlspecialchars($s['catatan_tutup']) : '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
