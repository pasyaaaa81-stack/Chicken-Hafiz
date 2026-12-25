<?php
session_start();
include 'config/koneksi.php';
include 'includes/auth.php';

$currentUser = require_login($koneksi, 'admin/login.php');
$userId = (int) $currentUser['id'];
$kasirNama = $currentUser['nama_lengkap'];
$isOwner = ($currentUser['role'] === 'owner');

$cart_count = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
$flashMsg = '';
$flashType = 'success';

// Handle Buka Shift
if (isset($_POST['buka_shift'])) {
    $existing = get_active_shift($koneksi, $userId);
    if ($existing) {
        $flashMsg = 'Anda sudah memiliki shift aktif.';
        $flashType = 'error';
    } else {
        $modalAwal = max(0, intval($_POST['modal_awal'] ?? 0));
        $waktuBuka = date('Y-m-d H:i:s');
        $stmt = mysqli_prepare($koneksi, "INSERT INTO shifts (user_id, kasir_nama, waktu_buka, modal_awal, status) VALUES (?, ?, ?, ?, 'buka')");
        mysqli_stmt_bind_param($stmt, 'issi', $userId, $kasirNama, $waktuBuka, $modalAwal);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $flashMsg = 'Shift kasir berhasil dibuka dengan modal awal Rp ' . number_format($modalAwal, 0, ',', '.') . '.';
    }
}

// Handle Tutup Shift
$closedSummary = null;
if (isset($_POST['tutup_shift'])) {
    $shiftId = intval($_POST['shift_id'] ?? 0);
    $uangFisik = max(0, intval($_POST['uang_fisik_akhir'] ?? 0));
    $catatan = trim($_POST['catatan_tutup'] ?? '');

    $stmtGet = mysqli_prepare($koneksi, "SELECT * FROM shifts WHERE id = ? AND user_id = ? AND status = 'buka' LIMIT 1");
    mysqli_stmt_bind_param($stmtGet, 'ii', $shiftId, $userId);
    mysqli_stmt_execute($stmtGet);
    $resGet = mysqli_stmt_get_result($stmtGet);
    $shiftRow = mysqli_fetch_assoc($resGet);
    mysqli_stmt_close($stmtGet);

    if ($shiftRow) {
        $stmtAgg = mysqli_prepare(
            $koneksi,
            "SELECT
                COUNT(*) AS jml_trx,
                COALESCE(SUM(CASE WHEN metode_bayar = 'Tunai' THEN total ELSE 0 END), 0) AS total_tunai,
                COALESCE(SUM(CASE WHEN metode_bayar <> 'Tunai' THEN total ELSE 0 END), 0) AS total_nontunai
             FROM orders
             WHERE shift_id = ?"
        );
        mysqli_stmt_bind_param($stmtAgg, 'i', $shiftId);
        mysqli_stmt_execute($stmtAgg);
        $aggRes = mysqli_stmt_get_result($stmtAgg);
        $agg = mysqli_fetch_assoc($aggRes);
        mysqli_stmt_close($stmtAgg);

        $jmlTrx = (int) ($agg['jml_trx'] ?? 0);
        $totalTunai = (int) ($agg['total_tunai'] ?? 0);
        $totalNonTunai = (int) ($agg['total_nontunai'] ?? 0);
        $ekspektasiKas = (int) $shiftRow['modal_awal'] + $totalTunai;
        $selisih = $uangFisik - $ekspektasiKas;
        $waktuTutup = date('Y-m-d H:i:s');

        $stmtUpd = mysqli_prepare(
            $koneksi,
            "UPDATE shifts SET waktu_tutup = ?, total_tunai_sistem = ?, total_nontunai_sistem = ?, total_transaksi = ?, uang_fisik_akhir = ?, selisih = ?, catatan_tutup = ?, status = 'tutup' WHERE id = ?"
        );
        mysqli_stmt_bind_param($stmtUpd, 'siiiiisi', $waktuTutup, $totalTunai, $totalNonTunai, $jmlTrx, $uangFisik, $selisih, $catatan, $shiftId);
        mysqli_stmt_execute($stmtUpd);
        mysqli_stmt_close($stmtUpd);

        $closedSummary = [
            'id' => $shiftId,
            'modal_awal' => (int) $shiftRow['modal_awal'],
            'total_tunai' => $totalTunai,
            'total_nontunai' => $totalNonTunai,
            'total_transaksi' => $jmlTrx,
            'ekspektasi_kas' => $ekspektasiKas,
            'uang_fisik' => $uangFisik,
            'selisih' => $selisih
        ];
        $flashMsg = 'Shift #' . $shiftId . ' berhasil ditutup dan direkonsiliasi.';
    }
}

$activeShift = get_active_shift($koneksi, $userId);
$shiftOrders = [];
$shiftLiveStats = ['jml_trx' => 0, 'total_tunai' => 0, 'total_nontunai' => 0, 'total_omzet' => 0];

if ($activeShift) {
    $sid = (int) $activeShift['id'];
    $stmtStats = mysqli_prepare(
        $koneksi,
        "SELECT
            COUNT(*) AS jml_trx,
            COALESCE(SUM(total), 0) AS total_omzet,
            COALESCE(SUM(CASE WHEN metode_bayar = 'Tunai' THEN total ELSE 0 END), 0) AS total_tunai,
            COALESCE(SUM(CASE WHEN metode_bayar <> 'Tunai' THEN total ELSE 0 END), 0) AS total_nontunai
         FROM orders WHERE shift_id = ?"
    );
    mysqli_stmt_bind_param($stmtStats, 'i', $sid);
    mysqli_stmt_execute($stmtStats);
    $stRes = mysqli_stmt_get_result($stmtStats);
    $shiftLiveStats = mysqli_fetch_assoc($stRes) ?: $shiftLiveStats;
    mysqli_stmt_close($stmtStats);

    $stmtOrd = mysqli_prepare($koneksi, "SELECT id, kode_transaksi, nama_pembeli, metode_bayar, tipe_pesanan, total, tanggal FROM orders WHERE shift_id = ? ORDER BY id DESC LIMIT 20");
    mysqli_stmt_bind_param($stmtOrd, 'i', $sid);
    mysqli_stmt_execute($stmtOrd);
    $oRes = mysqli_stmt_get_result($stmtOrd);
    while ($or = mysqli_fetch_assoc($oRes)) {
        $shiftOrders[] = $or;
    }
    mysqli_stmt_close($stmtOrd);
}

// Riwayat Shift
$historyShifts = [];
if ($isOwner) {
    $qHist = mysqli_query($koneksi, "SELECT * FROM shifts ORDER BY id DESC LIMIT 15");
    if ($qHist) {
        while ($hr = mysqli_fetch_assoc($qHist)) $historyShifts[] = $hr;
    }
} else {
    $stmtHist = mysqli_prepare($koneksi, "SELECT * FROM shifts WHERE user_id = ? ORDER BY id DESC LIMIT 15");
    mysqli_stmt_bind_param($stmtHist, 'i', $userId);
    mysqli_stmt_execute($stmtHist);
    $hRes = mysqli_stmt_get_result($stmtHist);
    while ($hr = mysqli_fetch_assoc($hRes)) $historyShifts[] = $hr;
    mysqli_stmt_close($stmtHist);
}

$posPage = 'shift';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($storeSettings['nama_toko']); ?> POS - Shift Kasir</title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings)); ?>">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .shift-grid {
            display: grid;
            grid-template-columns: 1.15fr 1fr;
            gap: 24px;
            margin-bottom: 24px;
        }
        @media (max-width: 960px) {
            .shift-grid { grid-template-columns: 1fr; }
        }
        .shift-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
            border: 1px solid var(--border-color);
            position: relative;
            z-index: 1;
        }
        .shift-card h3 {
            font-size: 17px;
            font-weight: 700;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .shift-kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        .shift-kpi {
            background: #f8fafc;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 14px;
        }
        .shift-kpi-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 4px;
        }
        .shift-kpi-val {
            font-size: 18px;
            font-weight: 800;
            color: var(--text-main);
        }
        .flash-banner {
            padding: 13px 18px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 20px;
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .flash-banner.success { background: #f0fff4; border: 1px solid #9ae6b4; color: #22543d; }
        .flash-banner.error { background: #fff5f5; border: 1px solid #feb2b2; color: #c53030; }
        .selisih-box {
            padding: 12px 15px;
            border-radius: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 700;
            margin-bottom: 16px;
        }
        .selisih-box.ok { background: #f0fff4; border: 1px solid #9ae6b4; color: #22543d; }
        .selisih-box.minus { background: #fff5f5; border: 1px solid #feb2b2; color: #c53030; }
    </style>
</head>
<body>

<div class="pos-layout">
    <?php include 'includes/pos_sidebar.php'; ?>

    <div class="pos-main">
        <div class="pos-header">
            <h2>Manajemen Shift Kasir</h2>
            <div class="pos-header-actions">
                <a href="index.php" class="pos-btn"><i class="fas fa-hamburger"></i> Kembali ke Menu</a>
            </div>
        </div>

        <div class="pos-content">
            <?php if ($flashMsg !== ''): ?>
                <div class="flash-banner <?php echo $flashType; ?>">
                    <i class="fas <?php echo $flashType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                    <span><?php echo htmlspecialchars($flashMsg); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($closedSummary !== null): ?>
                <div class="shift-card" style="margin-bottom: 24px; border-left: 5px solid #38a169;">
                    <h3><i class="fas fa-clipboard-check" style="color: #38a169;"></i> Ringkasan Penutupan Shift #<?php echo $closedSummary['id']; ?></h3>
                    <div class="shift-kpi-grid">
                        <div class="shift-kpi">
                            <div class="shift-kpi-label">Modal Awal</div>
                            <div class="shift-kpi-val">Rp <?php echo number_format($closedSummary['modal_awal'], 0, ',', '.'); ?></div>
                        </div>
                        <div class="shift-kpi">
                            <div class="shift-kpi-label">Penjualan Tunai</div>
                            <div class="shift-kpi-val">Rp <?php echo number_format($closedSummary['total_tunai'], 0, ',', '.'); ?></div>
                        </div>
                        <div class="shift-kpi">
                            <div class="shift-kpi-label">Non-Tunai (QRIS/TF)</div>
                            <div class="shift-kpi-val">Rp <?php echo number_format($closedSummary['total_nontunai'], 0, ',', '.'); ?></div>
                        </div>
                        <div class="shift-kpi">
                            <div class="shift-kpi-label">Ekspektasi Kas Laci</div>
                            <div class="shift-kpi-val" style="color: #2b6cb0;">Rp <?php echo number_format($closedSummary['ekspektasi_kas'], 0, ',', '.'); ?></div>
                        </div>
                        <div class="shift-kpi">
                            <div class="shift-kpi-label">Uang Fisik Akhir</div>
                            <div class="shift-kpi-val">Rp <?php echo number_format($closedSummary['uang_fisik'], 0, ',', '.'); ?></div>
                        </div>
                        <div class="shift-kpi">
                            <div class="shift-kpi-label">Selisih Laci</div>
                            <div class="shift-kpi-val" style="color: <?php echo $closedSummary['selisih'] >= 0 ? '#276749' : '#c53030'; ?>;">
                                <?php echo ($closedSummary['selisih'] >= 0 ? '+' : '-') . ' Rp ' . number_format(abs($closedSummary['selisih']), 0, ',', '.'); ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!$activeShift): ?>
                <!-- Form Buka Shift -->
                <div class="shift-card" style="max-width: 560px; margin-bottom: 24px;">
                    <h3><i class="fas fa-door-open" style="color: var(--primary);"></i> Buka Shift Kasir Baru</h3>
                    <p style="font-size: 14px; color: var(--text-muted); margin-bottom: 18px;">
                        Masukkan saldo modal awal laci kasir sebelum memulai transaksi. Semua pesanan yang diproses selama shift terbuka akan tercatat otomatis pada rekap shift ini.
                    </p>
                    <form method="POST">
                        <div class="form-group">
                            <label>Petugas Kasir</label>
                            <input type="text" value="<?php echo htmlspecialchars($kasirNama); ?>" readonly style="background: #edf2f7;">
                        </div>
                        <div class="form-group">
                            <label for="modalAwalInput">Modal Awal Laci Kasir (Rp)</label>
                            <input type="number" name="modal_awal" id="modalAwalInput" min="0" step="1000" value="100000" required>
                        </div>
                        <button type="submit" name="buka_shift" class="btn-checkout">
                            <i class="fas fa-play-circle"></i> Mulai & Buka Shift
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <?php
                    $modalAwal = (int) $activeShift['modal_awal'];
                    $tunaiSys = (int) $shiftLiveStats['total_tunai'];
                    $nonTunaiSys = (int) $shiftLiveStats['total_nontunai'];
                    $omzetSys = (int) $shiftLiveStats['total_omzet'];
                    $jmlTrxSys = (int) $shiftLiveStats['jml_trx'];
                    $ekspektasiKas = $modalAwal + $tunaiSys;
                ?>
                <div class="shift-grid">
                    <!-- Status Shift & Transaksi -->
                    <div class="shift-card">
                        <h3><i class="fas fa-broadcast-tower" style="color: #38a169;"></i> Shift Aktif #<?php echo (int) $activeShift['id']; ?> (Sejak <?php echo date('d M H:i', strtotime($activeShift['waktu_buka'])); ?>)</h3>
                        <div class="shift-kpi-grid">
                            <div class="shift-kpi">
                                <div class="shift-kpi-label">Modal Awal Laci</div>
                                <div class="shift-kpi-val">Rp <?php echo number_format($modalAwal, 0, ',', '.'); ?></div>
                            </div>
                            <div class="shift-kpi">
                                <div class="shift-kpi-label">Transaksi Masuk</div>
                                <div class="shift-kpi-val"><?php echo $jmlTrxSys; ?> nota</div>
                            </div>
                            <div class="shift-kpi">
                                <div class="shift-kpi-label">Penjualan Tunai</div>
                                <div class="shift-kpi-val" style="color: #276749;">Rp <?php echo number_format($tunaiSys, 0, ',', '.'); ?></div>
                            </div>
                            <div class="shift-kpi">
                                <div class="shift-kpi-label">Penjualan Non-Tunai</div>
                                <div class="shift-kpi-val" style="color: #2b6cb0;">Rp <?php echo number_format($nonTunaiSys, 0, ',', '.'); ?></div>
                            </div>
                            <div class="shift-kpi" style="grid-column: 1 / -1; background: #fff5f5; border-color: #fed7d7;">
                                <div class="shift-kpi-label">Ekspektasi Uang Tunai di Laci (Modal + Tunai)</div>
                                <div class="shift-kpi-val" style="color: var(--primary); font-size: 22px;">Rp <?php echo number_format($ekspektasiKas, 0, ',', '.'); ?></div>
                            </div>
                        </div>

                        <h4 style="font-size: 14px; font-weight: 700; margin-bottom: 10px;">Transaksi dalam Shift Ini</h4>
                        <?php if (count($shiftOrders) === 0): ?>
                            <p style="font-size: 13px; color: var(--text-muted); padding: 14px 0;">Belum ada transaksi pada shift ini.</p>
                        <?php else: ?>
                            <div style="max-height: 240px; overflow-y: auto;">
                                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                                    <tbody>
                                        <?php foreach ($shiftOrders as $so): ?>
                                            <tr style="border-bottom: 1px solid var(--border-color);">
                                                <td style="padding: 8px 4px;">
                                                    <strong><?php echo htmlspecialchars($so['nama_pembeli']); ?></strong>
                                                    <div style="font-size: 11px; color: var(--text-muted);"><?php echo htmlspecialchars($so['kode_transaksi']); ?> • <?php echo htmlspecialchars($so['metode_bayar']); ?></div>
                                                </td>
                                                <td style="padding: 8px 4px; text-align: right; font-weight: 700; color: var(--primary);">
                                                    Rp <?php echo number_format($so['total'], 0, ',', '.'); ?>
                                                </td>
                                                <td style="padding: 8px 4px; text-align: right;">
                                                    <a href="struk.php?kode=<?php echo urlencode($so['kode_transaksi']); ?>" target="_blank" style="font-size: 12px; color: #2b6cb0; text-decoration: none; font-weight: 600;">Struk</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Form Tutup Shift -->
                    <div class="shift-card" style="align-self: start;">
                        <h3><i class="fas fa-lock" style="color: var(--primary);"></i> Tutup Shift & Rekonsiliasi Laci</h3>
                        <form method="POST" onsubmit="return confirm('Yakin menutup shift sekarang?');">
                            <input type="hidden" name="shift_id" value="<?php echo (int) $activeShift['id']; ?>">
                            <div class="form-group">
                                <label for="uangFisikInput">Total Uang Tunai Fisik di Laci (Rp)</label>
                                <input type="number" name="uang_fisik_akhir" id="uangFisikInput" min="0" step="500" value="<?php echo $ekspektasiKas; ?>" required oninput="hitungSelisihShift()">
                            </div>

                            <div class="selisih-box ok" id="selisihShiftBox">
                                <span id="selisihShiftLabel">Selisih Kas (Pas)</span>
                                <span id="selisihShiftValue">Rp 0</span>
                            </div>

                            <div class="form-group">
                                <label>Catatan Penutupan Shift (Opsional)</label>
                                <textarea name="catatan_tutup" rows="3" placeholder="Contoh: Uang laci lengkap, serah terima ke shift malam."></textarea>
                            </div>

                            <button type="submit" name="tutup_shift" class="btn-checkout">
                                <i class="fas fa-check-double"></i> Tutup Shift Sekarang
                            </button>
                        </form>
                    </div>
                </div>

                <script>
                const EKSPEKTASI_KAS = <?php echo (int) $ekspektasiKas; ?>;
                function hitungSelisihShift() {
                    const inp = document.getElementById('uangFisikInput');
                    const box = document.getElementById('selisihShiftBox');
                    const lbl = document.getElementById('selisihShiftLabel');
                    const valEl = document.getElementById('selisihShiftValue');
                    if (!inp || !box || !lbl || !valEl) return;

                    const fisik = parseInt(inp.value, 10) || 0;
                    const diff = fisik - EKSPEKTASI_KAS;
                    const formatted = 'Rp ' + Math.abs(diff).toLocaleString('id-ID');

                    if (diff === 0) {
                        box.className = 'selisih-box ok';
                        lbl.textContent = 'Selisih Kas (Sesuai / Pas)';
                        valEl.textContent = 'Rp 0';
                    } else if (diff > 0) {
                        box.className = 'selisih-box ok';
                        lbl.textContent = 'Selisih Lebih (+)';
                        valEl.textContent = '+ ' + formatted;
                    } else {
                        box.className = 'selisih-box minus';
                        lbl.textContent = 'Selisih Kurang (-)';
                        valEl.textContent = '- ' + formatted;
                    }
                }
                document.addEventListener('DOMContentLoaded', hitungSelisihShift);
                </script>
            <?php endif; ?>

            <!-- Riwayat Shift -->
            <div class="table-container" style="position: relative; z-index: 1;">
                <h3 style="font-size: 16px; font-weight: 700; margin-bottom: 12px;"><i class="fas fa-history" style="color: var(--primary);"></i> Riwayat Shift Kasir</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Shift</th>
                            <th>Kasir</th>
                            <th>Waktu Buka / Tutup</th>
                            <th>Modal Awal</th>
                            <th>Tunai Sistem</th>
                            <th>Non-Tunai</th>
                            <th>Uang Fisik</th>
                            <th>Selisih</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($historyShifts) === 0): ?>
                            <tr>
                                <td colspan="9" style="text-align: center; padding: 28px; color: var(--text-muted);">Belum ada riwayat shift tercatat.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($historyShifts as $hs): ?>
                                <tr>
                                    <td><strong>#<?php echo (int) $hs['id']; ?></strong></td>
                                    <td><?php echo htmlspecialchars($hs['kasir_nama']); ?></td>
                                    <td style="font-size: 12.5px;">
                                        <div>Buka: <?php echo date('d M H:i', strtotime($hs['waktu_buka'])); ?></div>
                                        <div style="color: var(--text-muted);">Tutup: <?php echo $hs['waktu_tutup'] ? date('d M H:i', strtotime($hs['waktu_tutup'])) : '-'; ?></div>
                                    </td>
                                    <td>Rp <?php echo number_format($hs['modal_awal'], 0, ',', '.'); ?></td>
                                    <td>Rp <?php echo number_format($hs['total_tunai_sistem'], 0, ',', '.'); ?></td>
                                    <td>Rp <?php echo number_format($hs['total_nontunai_sistem'], 0, ',', '.'); ?></td>
                                    <td><?php echo $hs['uang_fisik_akhir'] !== null ? 'Rp ' . number_format($hs['uang_fisik_akhir'], 0, ',', '.') : '-'; ?></td>
                                    <td>
                                        <?php if ($hs['selisih'] === null): ?>
                                            -
                                        <?php else: ?>
                                            <?php $sl = (int)$hs['selisih']; ?>
                                            <span style="font-weight: 700; color: <?php echo $sl >= 0 ? '#276749' : '#c53030'; ?>;">
                                                <?php echo ($sl > 0 ? '+' : ($sl < 0 ? '-' : '')) . ' Rp ' . number_format(abs($sl), 0, ',', '.'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($hs['status'] === 'buka'): ?>
                                            <span style="background:#c6f6d5;color:#22543d;padding:4px 10px;border-radius:12px;font-size:12px;font-weight:700;">Buka</span>
                                        <?php else: ?>
                                            <span style="background:#edf2f7;color:#4a5568;padding:4px 10px;border-radius:12px;font-size:12px;font-weight:700;">Tutup</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/pos_bottom_nav.php'; ?>
</body>
</html>
