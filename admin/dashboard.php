<?php
session_start();
include __DIR__ . '/../config/koneksi.php';
include __DIR__ . '/../includes/auth.php';

$currentUser = require_owner($koneksi);
$activePage = 'dashboard';

/**
 * Render badge persentase perbandingan (vs kemarin / vs bulan lalu).
 */
function render_delta_badge($current, $previous, $periodLabel) {
    $current = (int) $current;
    $previous = (int) $previous;

    if ($previous === 0) {
        if ($current > 0) {
            return '<span class="delta-badge up"><i class="fas fa-arrow-up"></i> Baru ' . htmlspecialchars($periodLabel) . '</span>';
        }
        return '<span class="delta-badge flat"><i class="fas fa-minus"></i> 0% ' . htmlspecialchars($periodLabel) . '</span>';
    }

    $diff = $current - $previous;
    $pct = round(($diff / abs($previous)) * 100, 1);

    if ($pct > 0) {
        return '<span class="delta-badge up"><i class="fas fa-arrow-up"></i> +' . $pct . '% ' . htmlspecialchars($periodLabel) . '</span>';
    } elseif ($pct < 0) {
        return '<span class="delta-badge down"><i class="fas fa-arrow-down"></i> ' . $pct . '% ' . htmlspecialchars($periodLabel) . '</span>';
    }
    return '<span class="delta-badge flat"><i class="fas fa-minus"></i> 0% ' . htmlspecialchars($periodLabel) . '</span>';
}

// 1. KPI Finansial Utama dari tabel ter-normalisasi (orders + order_items + pengeluaran)
$qAll = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COUNT(*) AS total_transaksi, COALESCE(SUM(total), 0) AS total_pendapatan FROM orders"
));
$totalTransaksi = (int) ($qAll['total_transaksi'] ?? 0);
$totalPendapatan = (int) ($qAll['total_pendapatan'] ?? 0);

// Hari Ini
$qHariIni = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT
        COUNT(*) AS trx,
        COALESCE(SUM(total), 0) AS omzet,
        COALESCE(SUM(total_hpp), 0) AS hpp,
        COALESCE((SELECT SUM(oi.jumlah) FROM order_items oi JOIN orders o2 ON o2.id = oi.order_id WHERE DATE(o2.tanggal) = CURDATE()), 0) AS porsi
     FROM orders WHERE DATE(tanggal) = CURDATE()"
));
$omzetHariIni = (int) ($qHariIni['omzet'] ?? 0);
$hppHariIni = (int) ($qHariIni['hpp'] ?? 0);
$trxHariIni = (int) ($qHariIni['trx'] ?? 0);
$porsiHariIni = (int) ($qHariIni['porsi'] ?? 0);

$qPengHariIni = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COALESCE(SUM(nominal), 0) AS biaya FROM pengeluaran WHERE tanggal = CURDATE()"
));
$pengeluaranHariIni = (int) ($qPengHariIni['biaya'] ?? 0);
$labaBersihHariIni = $omzetHariIni - $hppHariIni - $pengeluaranHariIni;

// Kemarin (untuk perbandingan)
$qKemarin = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT
        COUNT(*) AS trx,
        COALESCE(SUM(total), 0) AS omzet,
        COALESCE(SUM(total_hpp), 0) AS hpp
     FROM orders WHERE DATE(tanggal) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)"
));
$omzetKemarin = (int) ($qKemarin['omzet'] ?? 0);
$hppKemarin = (int) ($qKemarin['hpp'] ?? 0);
$trxKemarin = (int) ($qKemarin['trx'] ?? 0);

$qPengKemarin = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COALESCE(SUM(nominal), 0) AS biaya FROM pengeluaran WHERE tanggal = DATE_SUB(CURDATE(), INTERVAL 1 DAY)"
));
$pengeluaranKemarin = (int) ($qPengKemarin['biaya'] ?? 0);
$labaBersihKemarin = $omzetKemarin - $hppKemarin - $pengeluaranKemarin;

// Bulan Ini
$qBulanIni = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COUNT(*) AS trx, COALESCE(SUM(total), 0) AS omzet, COALESCE(SUM(total_hpp), 0) AS hpp
     FROM orders WHERE MONTH(tanggal) = MONTH(CURDATE()) AND YEAR(tanggal) = YEAR(CURDATE())"
));
$omzetBulanIni = (int) ($qBulanIni['omzet'] ?? 0);
$hppBulanIni = (int) ($qBulanIni['hpp'] ?? 0);
$trxBulanIni = (int) ($qBulanIni['trx'] ?? 0);

$qPengBulan = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COALESCE(SUM(nominal), 0) AS total_pengeluaran FROM pengeluaran WHERE MONTH(tanggal) = MONTH(CURDATE()) AND YEAR(tanggal) = YEAR(CURDATE())"
));
$pengeluaranBulanIni = (int) ($qPengBulan['total_pengeluaran'] ?? 0);
$labaBersihBulanIni = $omzetBulanIni - $hppBulanIni - $pengeluaranBulanIni;
$marginBulanIni = ($omzetBulanIni > 0) ? round(($labaBersihBulanIni / $omzetBulanIni) * 100, 1) : 0;

// Bulan Lalu (untuk perbandingan)
$qBulanLalu = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COALESCE(SUM(total), 0) AS omzet, COALESCE(SUM(total_hpp), 0) AS hpp
     FROM orders WHERE MONTH(tanggal) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND YEAR(tanggal) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))"
));
$omzetBulanLalu = (int) ($qBulanLalu['omzet'] ?? 0);
$hppBulanLalu = (int) ($qBulanLalu['hpp'] ?? 0);

$qPengBulanLalu = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COALESCE(SUM(nominal), 0) AS total_pengeluaran FROM pengeluaran WHERE MONTH(tanggal) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH)) AND YEAR(tanggal) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))"
));
$pengeluaranBulanLalu = (int) ($qPengBulanLalu['total_pengeluaran'] ?? 0);
$labaBersihBulanLalu = $omzetBulanLalu - $hppBulanLalu - $pengeluaranBulanLalu;

// Average Order Value (AOV akurat per nota dari orders)
$aov = ($totalTransaksi > 0) ? round($totalPendapatan / $totalTransaksi) : 0;
$aovHariIni = ($trxHariIni > 0) ? round($omzetHariIni / $trxHariIni) : 0;
$aovKemarin = ($trxKemarin > 0) ? round($omzetKemarin / $trxKemarin) : 0;

// 2. Cek Stok Bahan Baku Menipis (BOM Alert)
$lowStockBahan = [];
$qLowBahan = mysqli_query($koneksi, "SELECT nama_bahan, stok, stok_minimum, satuan FROM bahan_baku WHERE stok <= stok_minimum ORDER BY stok ASC");
if ($qLowBahan) {
    while ($lb = mysqli_fetch_assoc($qLowBahan)) {
        $lowStockBahan[] = $lb;
    }
}

// 3. Data Penjualan & Laba vs Omzet 7 Hari Terakhir (Real-Time Charts)
$chartLabels = [];
$chartOmzet = [];
$chartHpp = [];
$chartPengeluaran = [];
$chartLabaBersih = [];
$chartPorsi = [];

for ($i = 6; $i >= 0; $i--) {
    $dateObj = new DateTime("-$i days");
    $sqlDate = $dateObj->format('Y-m-d');
    $chartLabels[] = $dateObj->format('d M');

    $qDay = mysqli_fetch_assoc(mysqli_query(
        $koneksi,
        "SELECT
            COALESCE(SUM(total), 0) AS omzet,
            COALESCE(SUM(total_hpp), 0) AS hpp,
            COALESCE((SELECT SUM(oi.jumlah) FROM order_items oi JOIN orders o2 ON o2.id = oi.order_id WHERE DATE(o2.tanggal) = '$sqlDate'), 0) AS porsi
         FROM orders WHERE DATE(tanggal) = '$sqlDate'"
    ));
    $qPengDay = mysqli_fetch_assoc(mysqli_query(
        $koneksi,
        "SELECT COALESCE(SUM(nominal), 0) AS biaya FROM pengeluaran WHERE tanggal = '$sqlDate'"
    ));

    $dayOmzet = (int) ($qDay['omzet'] ?? 0);
    $dayHpp = (int) ($qDay['hpp'] ?? 0);
    $dayBiaya = (int) ($qPengDay['biaya'] ?? 0);
    $dayLaba = $dayOmzet - $dayHpp - $dayBiaya;

    $chartOmzet[] = $dayOmzet;
    $chartHpp[] = $dayHpp;
    $chartPengeluaran[] = $dayBiaya;
    $chartLabaBersih[] = $dayLaba;
    $chartPorsi[] = (int) ($qDay['porsi'] ?? 0);
}

// 4. Komposisi Metode Pembayaran (Bulan Ini)
$payBreakdown = ['Tunai' => 0, 'QRIS' => 0, 'Transfer' => 0];
$payCounts = ['Tunai' => 0, 'QRIS' => 0, 'Transfer' => 0];
$qPay = mysqli_query(
    $koneksi,
    "SELECT metode_bayar, COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS omzet
     FROM orders
     WHERE MONTH(tanggal) = MONTH(CURDATE()) AND YEAR(tanggal) = YEAR(CURDATE())
     GROUP BY metode_bayar"
);
if ($qPay) {
    while ($pr = mysqli_fetch_assoc($qPay)) {
        $m = $pr['metode_bayar'];
        $payBreakdown[$m] = (int) $pr['omzet'];
        $payCounts[$m] = (int) $pr['cnt'];
    }
}

// 5. Top 5 Menu Terlaris (dari order_items)
$qBest = mysqli_query($koneksi, "SELECT nama_menu, SUM(jumlah) AS terjual, SUM(subtotal) AS omzet FROM order_items GROUP BY nama_menu ORDER BY terjual DESC LIMIT 5");
$bestSellers = [];
$maxTerjual = 0;
if ($qBest) {
    while ($row = mysqli_fetch_assoc($qBest)) {
        if ((int)$row['terjual'] > $maxTerjual) {
            $maxTerjual = (int) $row['terjual'];
        }
        $bestSellers[] = $row;
    }
}

// 6. Analisis Jam Ramai (Peak Hours: 08:00 - 22:00 per nota di orders)
$peakHoursLabels = [];
$peakHoursData = [];
for ($h = 8; $h <= 22; $h++) {
    $peakHoursLabels[] = sprintf("%02d:00", $h);
    $qH = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM orders WHERE HOUR(tanggal) = $h"));
    $peakHoursData[] = (int) ($qH['jml'] ?? 0);
}

// 7. 5 Nota Transaksi Terbaru
$qRecent = mysqli_query(
    $koneksi,
    "SELECT o.*, COALESCE(GROUP_CONCAT(CONCAT(oi.nama_menu, ' x', oi.jumlah) ORDER BY oi.id ASC SEPARATOR ', '), '-') AS ringkasan_item
     FROM orders o
     LEFT JOIN order_items oi ON oi.order_id = o.id
     GROUP BY o.id
     ORDER BY o.id DESC
     LIMIT 5"
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Analitik Pemilik - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .delta-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 6px;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
        }
        .delta-badge.up { background: #c6f6d5; color: #22543d; }
        .delta-badge.down { background: #fed7d7; color: #c53030; }
        .delta-badge.flat { background: #edf2f7; color: #4a5568; }
        .pay-legend-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 14px;
        }
        .pay-legend-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 9px 12px;
            background: #f8fafc;
            border-radius: 10px;
            font-size: 13px;
        }
        .pay-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }
    </style>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">

    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-chart-pie" style="color: var(--primary); margin-right: 10px;"></i> Dashboard Eksekutif Pemilik</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Perbandingan omzet, laba bersih, tren harian, dan stok bahan baku <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></p>
        </div>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <?php if (count($lowStockBahan) > 0): ?>
        <div style="background: #fff5f5; border: 1px solid #feb2b2; color: #c53030; padding: 14px 18px; border-radius: 12px; margin-bottom: 22px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="font-size: 13.5px;">
                <strong><i class="fas fa-exclamation-triangle"></i> Peringatan Stok Bahan Baku Menipis (<?php echo count($lowStockBahan); ?>):</strong>
                <?php
                $labelsLow = array_map(function($b) {
                    return htmlspecialchars($b['nama_bahan']) . ' (' . rtrim(rtrim(number_format((float)$b['stok'], 2, '.', ''), '0'), '.') . ' ' . htmlspecialchars($b['satuan']) . ')';
                }, $lowStockBahan);
                echo implode(', ', $labelsLow);
                ?>
            </div>
            <a href="bahan_baku.php" style="background: #c53030; color: white; padding: 7px 13px; border-radius: 8px; text-decoration: none; font-size: 12px; font-weight: 700;">Kelola Stok BOM &rarr;</a>
        </div>
    <?php endif; ?>

    <!-- 4 KARTU KPI FINANSIAL + PERBANDINGAN -->
    <div class="card-container" style="grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));">
        
        <!-- Omzet Hari Ini vs Kemarin -->
        <div class="card card-red">
            <div class="card-info">
                <h3>Omzet Hari Ini</h3>
                <p>Rp <?php echo number_format($omzetHariIni, 0, ',', '.'); ?></p>
                <div class="card-subtitle"><i class="fas fa-shopping-cart"></i> <?php echo $trxHariIni; ?> nota (<?php echo $porsiHariIni; ?> porsi)</div>
                <?php echo render_delta_badge($omzetHariIni, $omzetKemarin, 'vs kemarin'); ?>
            </div>
            <div class="card-icon"><i class="fas fa-calendar-day"></i></div>
        </div>

        <!-- Laba Bersih Hari Ini vs Kemarin -->
        <div class="card card-green">
            <div class="card-info">
                <h3>Laba Bersih Hari Ini</h3>
                <p style="color: <?php echo $labaBersihHariIni >= 0 ? '#276749' : '#c53030'; ?>;">Rp <?php echo number_format($labaBersihHariIni, 0, ',', '.'); ?></p>
                <div class="card-subtitle"><i class="fas fa-coins"></i> HPP: Rp <?php echo number_format($hppHariIni, 0, ',', '.'); ?> | Biaya: Rp <?php echo number_format($pengeluaranHariIni, 0, ',', '.'); ?></div>
                <?php echo render_delta_badge($labaBersihHariIni, $labaBersihKemarin, 'vs kemarin'); ?>
            </div>
            <div class="card-icon"><i class="fas fa-chart-line"></i></div>
        </div>

        <!-- Omzet & Laba Bersih Bulan Ini -->
        <div class="card card-blue">
            <div class="card-info">
                <h3>Omzet Bulan Ini</h3>
                <p>Rp <?php echo number_format($omzetBulanIni, 0, ',', '.'); ?></p>
                <div class="card-subtitle"><i class="fas fa-chart-bar"></i> Laba Bersih: <strong>Rp <?php echo number_format($labaBersihBulanIni, 0, ',', '.'); ?></strong> (<?php echo $marginBulanIni; ?>%)</div>
                <?php echo render_delta_badge($omzetBulanIni, $omzetBulanLalu, 'vs bulan lalu'); ?>
            </div>
            <div class="card-icon"><i class="fas fa-money-bill-wave"></i></div>
        </div>

        <!-- Rata-rata Nilai Order (AOV) -->
        <div class="card card-amber">
            <div class="card-info">
                <h3>Rata-rata Order (AOV)</h3>
                <p>Rp <?php echo number_format($aov, 0, ',', '.'); ?></p>
                <div class="card-subtitle"><i class="fas fa-calculator"></i> Hari ini: Rp <?php echo number_format($aovHariIni, 0, ',', '.'); ?> (<?php echo $totalTransaksi; ?> nota)</div>
                <?php echo render_delta_badge($aovHariIni, $aovKemarin, 'AOV vs kemarin'); ?>
            </div>
            <div class="card-icon"><i class="fas fa-wallet"></i></div>
        </div>

    </div>

    <!-- BARIS 2: GRAFIK LABA VS OMZET (7 HARI) + TOP 5 MENU -->
    <div class="dashboard-grid-2">
        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-balance-scale" style="color: #38a169;"></i> Grafik Laba Bersih vs Omzet &amp; HPP (7 Hari)</h2>
                <span class="panel-badge">Profit vs Revenue</span>
            </div>
            <div style="position: relative; height: 290px;">
                <canvas id="profitVsRevenueChart"></canvas>
            </div>
        </div>

        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-trophy" style="color: #ecc94b;"></i> Top 5 Menu Terlaris</h2>
                <a href="laporan.php" style="font-size: 12px; color: var(--primary); text-decoration: none; font-weight: 600;">Lihat Semua &rarr;</a>
            </div>
            
            <div class="leaderboard-list">
                <?php if(count($bestSellers) > 0): ?>
                    <?php 
                    $rank = 1;
                    foreach($bestSellers as $b): 
                        $pct = ($maxTerjual > 0) ? round(((int)$b['terjual'] / $maxTerjual) * 100) : 0;
                        $rankClass = ($rank == 1) ? 'rank-1' : (($rank == 2) ? 'rank-2' : (($rank == 3) ? 'rank-3' : 'rank-other'));
                    ?>
                    <div class="leaderboard-item">
                        <div class="rank-badge <?php echo $rankClass; ?>"><?php echo $rank++; ?></div>
                        <div class="leaderboard-info">
                            <div class="leaderboard-title">
                                <span><?php echo htmlspecialchars($b['nama_menu']); ?></span>
                                <span style="color: var(--primary); font-weight: 700;"><?php echo (int)$b['terjual']; ?> porsi</span>
                            </div>
                            <div class="leaderboard-bar-bg">
                                <div class="leaderboard-bar-fill" style="width: <?php echo $pct; ?>%;"></div>
                            </div>
                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 3px;">
                                Total Omzet: Rp <?php echo number_format((int)$b['omzet'], 0, ',', '.'); ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 40px 10px; color: var(--text-muted);">
                        <i class="fas fa-drumstick-bite" style="font-size: 36px; margin-bottom: 10px; color: #cbd5e0; display: block;"></i>
                        Belum ada data penjualan tercatat.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- BARIS 3: TREN PENJUALAN & PORSI (7 HARI) + KOMPOSISI PEMBAYARAN -->
    <div class="dashboard-grid-2">
        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-chart-line" style="color: var(--primary);"></i> Tren Penjualan &amp; Porsi 7 Hari Terakhir</h2>
                <span class="panel-badge"><i class="far fa-clock"></i> Data Riil</span>
            </div>
            <div style="position: relative; height: 260px;">
                <canvas id="trendChart"></canvas>
            </div>
        </div>

        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-credit-card" style="color: #805ad5;"></i> Metode Pembayaran (Bulan Ini)</h2>
                <span class="panel-badge"><?php echo $trxBulanIni; ?> nota</span>
            </div>
            <div style="position: relative; height: 170px;">
                <canvas id="paymentMethodChart"></canvas>
            </div>
            <div class="pay-legend-list">
                <div class="pay-legend-item">
                    <span><span class="pay-dot" style="background: #38a169;"></span><strong>Tunai</strong> (<?php echo $payCounts['Tunai']; ?> nota)</span>
                    <strong>Rp <?php echo number_format($payBreakdown['Tunai'], 0, ',', '.'); ?></strong>
                </div>
                <div class="pay-legend-item">
                    <span><span class="pay-dot" style="background: #3182ce;"></span><strong>QRIS</strong> (<?php echo $payCounts['QRIS']; ?> nota)</span>
                    <strong>Rp <?php echo number_format($payBreakdown['QRIS'], 0, ',', '.'); ?></strong>
                </div>
                <div class="pay-legend-item">
                    <span><span class="pay-dot" style="background: #805ad5;"></span><strong>Transfer</strong> (<?php echo $payCounts['Transfer']; ?> nota)</span>
                    <strong>Rp <?php echo number_format($payBreakdown['Transfer'], 0, ',', '.'); ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- BARIS 4: ANALISIS JAM RAMAI & TRANSAKSI TERAKHIR -->
    <div class="dashboard-grid-2">
        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-user-clock" style="color: #3182ce;"></i> Jam Ramai Kasir (Peak Hours)</h2>
                <span class="panel-badge">08:00 - 22:00</span>
            </div>
            <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 15px;">Membantu memperkirakan jam sibuk untuk persiapan stok ayam dan penggorengan.</p>
            <div style="position: relative; height: 220px;">
                <canvas id="peakChart"></canvas>
            </div>
        </div>

        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-receipt" style="color: #38a169;"></i> Transaksi Terakhir</h2>
                <a href="transaksi.php" style="font-size: 12px; color: var(--primary); text-decoration: none; font-weight: 600;">Lihat Semua &rarr;</a>
            </div>

            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 13px;">
                    <tbody>
                        <?php 
                        $hasRecent = false;
                        if ($qRecent):
                        while($trx = mysqli_fetch_assoc($qRecent)):
                            $hasRecent = true;
                        ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 10px 0;">
                                <div style="font-weight: 700; color: var(--text-main);"><?php echo htmlspecialchars($trx['nama_pembeli']); ?></div>
                                <div style="font-size: 11px; color: var(--text-muted);">
                                    <i class="far fa-clock"></i> <?php echo date('H:i - d M', strtotime($trx['tanggal'])); ?> • <?php echo htmlspecialchars($trx['kasir_nama']); ?>
                                </div>
                            </td>
                            <td style="padding: 10px 6px; max-width: 170px;">
                                <div style="font-weight: 500; font-size: 12px;"><?php echo htmlspecialchars($trx['ringkasan_item']); ?></div>
                                <span class="badge" style="background:#edf2f7; color:#4a5568; font-size: 10.5px;"><?php echo htmlspecialchars($trx['metode_bayar']); ?></span>
                            </td>
                            <td style="padding: 10px 0; text-align: right; font-weight: 700; color: var(--primary); white-space: nowrap;">
                                Rp <?php echo number_format((int)$trx['total'], 0, ',', '.'); ?>
                                <div>
                                    <a href="../struk.php?kode=<?php echo urlencode($trx['kode_transaksi']); ?>" target="_blank" style="font-size: 11px; color: #2b6cb0; text-decoration: none; font-weight: 600;">Struk</a>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; endif; ?>

                        <?php if(!$hasRecent): ?>
                        <tr>
                            <td colspan="3" style="text-align: center; padding: 30px; color: var(--text-muted);">
                                Belum ada transaksi masuk.
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
// 1. Grafik Laba Bersih vs Omzet & HPP (7 Hari Terakhir)
const ctxProfit = document.getElementById('profitVsRevenueChart').getContext('2d');
new Chart(ctxProfit, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($chartLabels); ?>,
        datasets: [
            {
                label: 'Omzet (Rp)',
                data: <?php echo json_encode($chartOmzet); ?>,
                backgroundColor: '#3182ce',
                borderRadius: 5
            },
            {
                label: 'HPP / Modal (Rp)',
                data: <?php echo json_encode($chartHpp); ?>,
                backgroundColor: '#ed8936',
                borderRadius: 5
            },
            {
                label: 'Laba Bersih (Rp)',
                data: <?php echo json_encode($chartLabaBersih); ?>,
                backgroundColor: '#38a169',
                borderRadius: 5
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            tooltip: {
                callbacks: {
                    label: function(ctx) {
                        return ctx.dataset.label + ': Rp ' + Number(ctx.parsed.y || 0).toLocaleString('id-ID');
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: { callback: v => 'Rp ' + (v / 1000).toLocaleString('id-ID') + 'k' },
                grid: { color: '#edf2f7' }
            },
            x: { grid: { display: false } }
        }
    }
});

// 2. Grafik Tren Omzet & Porsi (7 Hari Terakhir)
const ctxTrend = document.getElementById('trendChart').getContext('2d');
const gradientTrend = ctxTrend.createLinearGradient(0, 0, 0, 260);
gradientTrend.addColorStop(0, 'rgba(196, 0, 0, 0.35)');
gradientTrend.addColorStop(1, 'rgba(196, 0, 0, 0.0)');

new Chart(ctxTrend, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($chartLabels); ?>,
        datasets: [
            {
                label: 'Omzet (Rp)',
                data: <?php echo json_encode($chartOmzet); ?>,
                borderColor: '#c40000',
                backgroundColor: gradientTrend,
                borderWidth: 3,
                fill: true,
                tension: 0.35,
                yAxisID: 'yOmzet',
                pointBackgroundColor: '#fff',
                pointBorderColor: '#c40000',
                pointBorderWidth: 2,
                pointRadius: 4
            },
            {
                label: 'Porsi Terjual',
                data: <?php echo json_encode($chartPorsi); ?>,
                borderColor: '#dd6b20',
                backgroundColor: 'rgba(221, 107, 32, 0.22)',
                borderWidth: 2,
                type: 'bar',
                yAxisID: 'yPorsi',
                borderRadius: 4
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        scales: {
            yOmzet: {
                type: 'linear', display: true, position: 'left', beginAtZero: true,
                ticks: { callback: v => 'Rp ' + (v / 1000).toLocaleString('id-ID') + 'k' },
                grid: { color: '#edf2f7' }
            },
            yPorsi: {
                type: 'linear', display: true, position: 'right', beginAtZero: true,
                grid: { drawOnChartArea: false },
                ticks: { precision: 0 }
            },
            x: { grid: { display: false } }
        }
    }
});

// 3. Komposisi Metode Pembayaran (Donut Chart)
const ctxPay = document.getElementById('paymentMethodChart').getContext('2d');
const payData = <?php echo json_encode([$payBreakdown['Tunai'], $payBreakdown['QRIS'], $payBreakdown['Transfer']]); ?>;
const hasPayData = payData.some(v => v > 0);
new Chart(ctxPay, {
    type: 'doughnut',
    data: {
        labels: ['Tunai', 'QRIS', 'Transfer'],
        datasets: [{
            data: hasPayData ? payData : [1, 0, 0],
            backgroundColor: hasPayData ? ['#38a169', '#3182ce', '#805ad5'] : ['#e2e8f0', '#e2e8f0', '#e2e8f0'],
            borderWidth: 2,
            borderColor: '#ffffff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '66%',
        plugins: {
            legend: { display: false },
            tooltip: {
                enabled: hasPayData,
                callbacks: {
                    label: ctx => ctx.label + ': Rp ' + Number(ctx.parsed || 0).toLocaleString('id-ID')
                }
            }
        }
    }
});

// 4. Grafik Jam Ramai (Peak Hours)
const ctxPeak = document.getElementById('peakChart').getContext('2d');
new Chart(ctxPeak, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($peakHoursLabels); ?>,
        datasets: [{ label: 'Jumlah Nota', data: <?php echo json_encode($peakHoursData); ?>, backgroundColor: '#4299e1', borderRadius: 6 }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#edf2f7' } }, x: { grid: { display: false } } }
    }
});
</script>

</body>
</html>
