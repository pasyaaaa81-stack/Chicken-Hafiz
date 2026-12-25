<?php
session_start();
include __DIR__ . '/../config/koneksi.php';
include __DIR__ . '/../includes/auth.php';

$currentUser = require_owner($koneksi);
$activePage = 'laporan';

// 1. FILTER PERIODE TANGGAL
$preset = $_GET['preset'] ?? '';
$tgl_mulai = $_GET['tgl_mulai'] ?? '';
$tgl_selesai = $_GET['tgl_selesai'] ?? '';

if ($preset === 'hari_ini') {
    $tgl_mulai = date('Y-m-d');
    $tgl_selesai = date('Y-m-d');
} elseif ($preset === 'kemarin') {
    $tgl_mulai = date('Y-m-d', strtotime('-1 day'));
    $tgl_selesai = date('Y-m-d', strtotime('-1 day'));
} elseif ($preset === '7hari') {
    $tgl_mulai = date('Y-m-d', strtotime('-6 days'));
    $tgl_selesai = date('Y-m-d');
} elseif ($preset === 'bulan_ini') {
    $tgl_mulai = date('Y-m-01');
    $tgl_selesai = date('Y-m-d');
} elseif ($preset === 'semua') {
    $tgl_mulai = '2020-01-01';
    $tgl_selesai = date('Y-m-d');
} else {
    if (empty($tgl_mulai)) $tgl_mulai = date('Y-m-01');
    if (empty($tgl_selesai)) $tgl_selesai = date('Y-m-d');
}

$sql_mulai = mysqli_real_escape_string($koneksi, $tgl_mulai . " 00:00:00");
$sql_selesai = mysqli_real_escape_string($koneksi, $tgl_selesai . " 23:59:59");
$where_orders = "WHERE o.tanggal BETWEEN '$sql_mulai' AND '$sql_selesai'";
$sql_tgl_mulai = mysqli_real_escape_string($koneksi, $tgl_mulai);
$sql_tgl_selesai = mysqli_real_escape_string($koneksi, $tgl_selesai);
$where_pengeluaran = "WHERE tanggal BETWEEN '$sql_tgl_mulai' AND '$sql_tgl_selesai'";

// 2. REKAP FINANSIAL (OMZET, HPP, PENGELUARAN, LABA BERSIH)
$qRekap = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COUNT(*) AS total_transaksi, COALESCE(SUM(o.total), 0) AS total_omzet, COALESCE(SUM(o.total_hpp), 0) AS total_hpp
     FROM orders o $where_orders"
));
$totalTrxPeriod = (int) ($qRekap['total_transaksi'] ?? 0);
$totalOmzetPeriod = (int) ($qRekap['total_omzet'] ?? 0);
$totalHppPeriod = (int) ($qRekap['total_hpp'] ?? 0);

$qPorsi = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COALESCE(SUM(oi.jumlah), 0) AS total_porsi
     FROM order_items oi JOIN orders o ON o.id = oi.order_id $where_orders"
));
$totalPorsiPeriod = (int) ($qPorsi['total_porsi'] ?? 0);

$qPeng = mysqli_fetch_assoc(mysqli_query(
    $koneksi,
    "SELECT COALESCE(SUM(nominal), 0) AS total_pengeluaran FROM pengeluaran $where_pengeluaran"
));
$totalPengeluaranPeriod = (int) ($qPeng['total_pengeluaran'] ?? 0);

$labaKotorPeriod = $totalOmzetPeriod - $totalHppPeriod;
$labaBersihPeriod = $labaKotorPeriod - $totalPengeluaranPeriod;
$marginPct = ($totalOmzetPeriod > 0) ? round(($labaBersihPeriod / $totalOmzetPeriod) * 100, 1) : 0;

// 3. EKSPOR EXCEL / CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $brandSlug = preg_replace('/[^a-zA-Z0-9]+/', '_', trim($storeSettings['nama_toko'] ?? 'Chicken_Hafiz'));
    $brandSlug = trim($brandSlug, '_') ?: 'Chicken_Hafiz';
    $filename = "Laporan_Keuangan_" . $brandSlug . "_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($output, ['No', 'Kode Nota', 'Tanggal', 'Jam', 'Pelanggan', 'Tipe', 'Metode Bayar', 'Kasir', 'Rincian Menu', 'Omzet (Rp)', 'HPP (Rp)', 'Laba Kotor (Rp)']);

    $qExport = mysqli_query(
        $koneksi,
        "SELECT o.*, COALESCE(GROUP_CONCAT(CONCAT(oi.nama_menu, ' x', oi.jumlah) ORDER BY oi.id ASC SEPARATOR '; '), '-') AS items_txt
         FROM orders o
         LEFT JOIN order_items oi ON oi.order_id = o.id
         $where_orders
         GROUP BY o.id
         ORDER BY o.id ASC"
    );
    $no = 1;
    while ($row = mysqli_fetch_assoc($qExport)) {
        $labaKotorRow = (int)$row['total'] - (int)$row['total_hpp'];
        fputcsv($output, [
            $no++,
            $row['kode_transaksi'],
            date('d-m-Y', strtotime($row['tanggal'])),
            date('H:i:s', strtotime($row['tanggal'])),
            $row['nama_pembeli'],
            $row['tipe_pesanan'],
            $row['metode_bayar'],
            $row['kasir_nama'],
            $row['items_txt'],
            $row['total'],
            $row['total_hpp'],
            $labaKotorRow
        ]);
    }
    fputcsv($output, []);
    fputcsv($output, ['RINGKASAN FINANSIAL PERIODE', '', '', '', '', '', '', '', '', 'Nominal (Rp)']);
    fputcsv($output, ['Total Omzet Penjualan', '', '', '', '', '', '', '', '', $totalOmzetPeriod]);
    fputcsv($output, ['Total HPP (Harga Pokok Penjualan)', '', '', '', '', '', '', '', '', $totalHppPeriod]);
    fputcsv($output, ['Laba Kotor (Omzet - HPP)', '', '', '', '', '', '', '', '', $labaKotorPeriod]);
    fputcsv($output, ['Total Pengeluaran Operasional', '', '', '', '', '', '', '', '', $totalPengeluaranPeriod]);
    fputcsv($output, ['ESTIMASI LABA BERSIH', '', '', '', '', '', '', '', '', $labaBersihPeriod]);
    fclose($output);
    exit;
}

// Breakdown Metode Bayar
$methodStats = ['Tunai' => ['cnt' => 0, 'omzet' => 0], 'QRIS' => ['cnt' => 0, 'omzet' => 0], 'Transfer' => ['cnt' => 0, 'omzet' => 0]];
$qMethods = mysqli_query($koneksi, "SELECT o.metode_bayar, COUNT(*) AS cnt, COALESCE(SUM(o.total), 0) AS omzet FROM orders o $where_orders GROUP BY o.metode_bayar");
if ($qMethods) {
    while ($mr = mysqli_fetch_assoc($qMethods)) {
        $mKey = $mr['metode_bayar'];
        $methodStats[$mKey] = ['cnt' => (int)$mr['cnt'], 'omzet' => (int)$mr['omzet']];
    }
}

// Tab 1: Rekap Per Menu & Margin
$qRekapMenu = mysqli_query(
    $koneksi,
    "SELECT oi.nama_menu, SUM(oi.jumlah) AS total_porsi, SUM(oi.subtotal) AS total_omzet, SUM(oi.subtotal_hpp) AS total_hpp
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     $where_orders
     GROUP BY oi.nama_menu
     ORDER BY total_porsi DESC"
);

// Tab 2: Log Nota Transaksi
$dataOrders = mysqli_query(
    $koneksi,
    "SELECT o.*, COALESCE(GROUP_CONCAT(CONCAT(oi.nama_menu, ' x', oi.jumlah) ORDER BY oi.id ASC SEPARATOR ', '), '-') AS daftar_item
     FROM orders o
     LEFT JOIN order_items oi ON oi.order_id = o.id
     $where_orders
     GROUP BY o.id
     ORDER BY o.id DESC"
);

// Tab 3: Daftar Pengeluaran
$dataPengeluaran = mysqli_query($koneksi, "SELECT * FROM pengeluaran $where_pengeluaran ORDER BY tanggal DESC, id DESC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuangan & Laba Bersih - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .report-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid var(--border-color);
            padding-bottom: 1px;
        }
        .report-tab-btn {
            background: none;
            border: none;
            padding: 10px 18px;
            font-size: 14px;
            font-weight: 700;
            color: var(--text-muted);
            cursor: pointer;
            border-bottom: 3px solid transparent;
            margin-bottom: -3px;
            transition: all 0.2s;
        }
        .report-tab-btn:hover { color: var(--primary); }
        .report-tab-btn.active { color: var(--primary); border-bottom-color: var(--primary); }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        .method-strip {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-bottom: 24px;
        }
        @media (max-width: 768px) {
            .method-strip { grid-template-columns: 1fr; }
        }
        .method-pill-card {
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
    </style>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">

    <!-- Header Cetak -->
    <div class="print-only-header">
        <h1><?php echo htmlspecialchars($storeSettings['nama_toko']); ?></h1>
        <?php if (!empty($storeSettings['alamat'])): ?><p><?php echo htmlspecialchars($storeSettings['alamat']); ?></p><?php endif; ?>
        <p><strong>LAPORAN KEUANGAN, HPP &amp; LABA BERSIH</strong></p>
        <p>Periode: <?php echo date('d/m/Y', strtotime($tgl_mulai)); ?> s/d <?php echo date('d/m/Y', strtotime($tgl_selesai)); ?></p>
        <p style="font-size: 11px; margin-top: 5px;">Dicetak pada: <?php echo date('d-m-Y H:i:s'); ?> | Petugas: <?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></p>
    </div>

    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-file-invoice-dollar" style="color: var(--primary); margin-right: 10px;"></i> Laporan Keuangan &amp; Laba Bersih</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Analisis omzet, HPP modal menu, pengeluaran operasional, dan laba bersih periode terpilih</p>
        </div>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <!-- TOOLBAR FILTER -->
    <div class="report-toolbar">
        <form method="GET" class="report-filter-form">
            <label style="font-size: 13px; font-weight: 600;">Periode:</label>
            <input type="date" name="tgl_mulai" value="<?php echo htmlspecialchars($tgl_mulai); ?>" required>
            <span>s/d</span>
            <input type="date" name="tgl_selesai" value="<?php echo htmlspecialchars($tgl_selesai); ?>" required>
            <button type="submit" class="btn-filter"><i class="fas fa-filter"></i> Tampilkan</button>
        </form>

        <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
            <a href="laporan.php?preset=hari_ini" class="btn-quick-date <?php echo ($preset == 'hari_ini') ? 'active' : ''; ?>">Hari Ini</a>
            <a href="laporan.php?preset=kemarin" class="btn-quick-date <?php echo ($preset == 'kemarin') ? 'active' : ''; ?>">Kemarin</a>
            <a href="laporan.php?preset=7hari" class="btn-quick-date <?php echo ($preset == '7hari') ? 'active' : ''; ?>">7 Hari</a>
            <a href="laporan.php?preset=bulan_ini" class="btn-quick-date <?php echo ($preset == 'bulan_ini' || empty($preset)) ? 'active' : ''; ?>">Bulan Ini</a>
            <a href="laporan.php?preset=semua" class="btn-quick-date <?php echo ($preset == 'semua') ? 'active' : ''; ?>">Semua</a>
        </div>

        <div class="report-actions">
            <a href="laporan.php?export=csv&tgl_mulai=<?php echo urlencode($tgl_mulai); ?>&tgl_selesai=<?php echo urlencode($tgl_selesai); ?>" class="btn-report-action btn-report-excel">
                <i class="fas fa-file-excel"></i> Unduh Excel (CSV)
            </a>
            <button onclick="window.print()" class="btn-report-action btn-report-print">
                <i class="fas fa-print"></i> Cetak / PDF
            </button>
        </div>
    </div>

    <!-- 4 KARTU RINGKASAN LABA RUGI -->
    <div class="card-container" style="grid-template-columns: repeat(auto-fill, minmax(225px, 1fr)); margin-bottom: 20px;">
        <div class="card card-blue">
            <div class="card-info">
                <h3>Total Omzet</h3>
                <p style="font-size: 24px;">Rp <?php echo number_format($totalOmzetPeriod, 0, ',', '.'); ?></p>
                <div class="card-subtitle"><?php echo $totalTrxPeriod; ?> nota (<?php echo $totalPorsiPeriod; ?> porsi)</div>
            </div>
            <div class="card-icon"><i class="fas fa-coins"></i></div>
        </div>

        <div class="card card-amber">
            <div class="card-info">
                <h3>Total HPP (Modal)</h3>
                <p style="font-size: 24px;">Rp <?php echo number_format($totalHppPeriod, 0, ',', '.'); ?></p>
                <div class="card-subtitle">Laba Kotor: Rp <?php echo number_format($labaKotorPeriod, 0, ',', '.'); ?></div>
            </div>
            <div class="card-icon"><i class="fas fa-boxes"></i></div>
        </div>

        <div class="card card-red">
            <div class="card-info">
                <h3>Pengeluaran Harian</h3>
                <p style="font-size: 24px;">Rp <?php echo number_format($totalPengeluaranPeriod, 0, ',', '.'); ?></p>
                <div class="card-subtitle"><a href="pengeluaran.php" style="color: var(--primary); text-decoration: none; font-weight: 600;">+ Catat Pengeluaran</a></div>
            </div>
            <div class="card-icon"><i class="fas fa-wallet"></i></div>
        </div>

        <div class="card card-green">
            <div class="card-info">
                <h3>Estimasi Laba Bersih</h3>
                <p style="font-size: 24px; color: <?php echo $labaBersihPeriod >= 0 ? '#276749' : '#c53030'; ?>;">
                    Rp <?php echo number_format($labaBersihPeriod, 0, ',', '.'); ?>
                </p>
                <div class="card-subtitle">Net Margin: <strong><?php echo $marginPct; ?>%</strong></div>
            </div>
            <div class="card-icon"><i class="fas fa-chart-line"></i></div>
        </div>
    </div>

    <!-- Breakdown Metode Pembayaran -->
    <div class="method-strip">
        <?php foreach (['Tunai' => 'fa-money-bill-wave', 'QRIS' => 'fa-qrcode', 'Transfer' => 'fa-university'] as $mName => $mIcon): ?>
            <?php $ms = $methodStats[$mName] ?? ['cnt' => 0, 'omzet' => 0]; ?>
            <div class="method-pill-card">
                <div>
                    <div style="font-size: 12px; color: var(--text-muted); font-weight: 600;"><i class="fas <?php echo $mIcon; ?>"></i> Pembayaran <?php echo $mName; ?></div>
                    <div style="font-size: 17px; font-weight: 800; color: var(--text-main); margin-top: 2px;">Rp <?php echo number_format($ms['omzet'], 0, ',', '.'); ?></div>
                </div>
                <span class="badge" style="background: #edf2f7; color: #4a5568; font-weight: 700;"><?php echo $ms['cnt']; ?> nota</span>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- TAB PILIHAN -->
    <div class="report-tabs">
        <button class="report-tab-btn active" onclick="switchReportTab('tab-menu', this)">
            <i class="fas fa-chart-pie"></i> Rekap Menu &amp; Margin
        </button>
        <button class="report-tab-btn" onclick="switchReportTab('tab-transaksi', this)">
            <i class="fas fa-receipt"></i> Log Nota Transaksi (<?php echo $totalTrxPeriod; ?>)
        </button>
        <button class="report-tab-btn" onclick="switchReportTab('tab-pengeluaran', this)">
            <i class="fas fa-wallet"></i> Pengeluaran Operasional
        </button>
    </div>

    <!-- TAB 1: REKAP MENU & MARGIN -->
    <div id="tab-menu" class="tab-content active">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Menu</th>
                        <th style="text-align: center;">Porsi</th>
                        <th style="text-align: right;">Omzet (Rp)</th>
                        <th style="text-align: right;">HPP (Rp)</th>
                        <th style="text-align: right;">Laba Kotor</th>
                        <th style="text-align: right;">% Kontribusi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $noMenu = 1;
                    $jmlMenuRow = 0;
                    if ($qRekapMenu):
                    while ($m = mysqli_fetch_assoc($qRekapMenu)):
                        $jmlMenuRow++;
                        $mOmzet = (int) $m['total_omzet'];
                        $mHpp = (int) $m['total_hpp'];
                        $mLaba = $mOmzet - $mHpp;
                        $pctOmzet = ($totalOmzetPeriod > 0) ? round(($mOmzet / $totalOmzetPeriod) * 100, 1) : 0;
                    ?>
                    <tr>
                        <td><span class="badge"><?php echo $noMenu++; ?></span></td>
                        <td><strong><?php echo htmlspecialchars($m['nama_menu']); ?></strong></td>
                        <td style="text-align: center;">
                            <span class="badge" style="background:#fed7d7; color:#c53030; font-weight: 700;"><?php echo number_format((int)$m['total_porsi'], 0, ',', '.'); ?> porsi</span>
                        </td>
                        <td style="text-align: right; font-weight: 700; color: var(--primary);">Rp <?php echo number_format($mOmzet, 0, ',', '.'); ?></td>
                        <td style="text-align: right; color: var(--text-muted);">Rp <?php echo number_format($mHpp, 0, ',', '.'); ?></td>
                        <td style="text-align: right; font-weight: 700; color: #276749;">Rp <?php echo number_format($mLaba, 0, ',', '.'); ?></td>
                        <td style="text-align: right; font-weight: 600;"><?php echo $pctOmzet; ?>%</td>
                    </tr>
                    <?php endwhile; endif; ?>

                    <?php if($jmlMenuRow === 0): ?>
                    <tr><td colspan="7" style="text-align: center; padding: 35px; color: var(--text-muted);">Belum ada penjualan menu pada periode ini.</td></tr>
                    <?php else: ?>
                    <tr style="background: #f8fafc; font-weight: 800;">
                        <td colspan="2" style="text-align: right;">TOTAL</td>
                        <td style="text-align: center; color: #c53030;"><?php echo number_format($totalPorsiPeriod, 0, ',', '.'); ?> porsi</td>
                        <td style="text-align: right; color: var(--primary);">Rp <?php echo number_format($totalOmzetPeriod, 0, ',', '.'); ?></td>
                        <td style="text-align: right;">Rp <?php echo number_format($totalHppPeriod, 0, ',', '.'); ?></td>
                        <td style="text-align: right; color: #276749;">Rp <?php echo number_format($labaKotorPeriod, 0, ',', '.'); ?></td>
                        <td style="text-align: right;">100%</td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: LOG NOTA TRANSAKSI -->
    <div id="tab-transaksi" class="tab-content">
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode &amp; Waktu</th>
                        <th>Pelanggan &amp; Kasir</th>
                        <th>Menu Dipesan</th>
                        <th>Metode</th>
                        <th style="text-align: right;">Omzet</th>
                        <th style="text-align: right;">Laba Kotor</th>
                        <th style="text-align: center;">Struk</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $no = 1;
                    $ordCount = 0;
                    if ($dataOrders):
                    while ($d = mysqli_fetch_assoc($dataOrders)):
                        $ordCount++;
                        $labaOrd = (int)$d['total'] - (int)$d['total_hpp'];
                    ?>
                    <tr>
                        <td><span class="badge"><?php echo $no++; ?></span></td>
                        <td>
                            <div style="font-size: 12px; font-family: monospace;"><?php echo htmlspecialchars($d['kode_transaksi']); ?></div>
                            <div style="font-size: 11px; color: var(--text-muted);"><?php echo date('d/m/Y H:i', strtotime($d['tanggal'])); ?></div>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars($d['nama_pembeli']); ?></strong>
                            <div style="font-size: 11px; color: var(--text-muted);">Kasir: <?php echo htmlspecialchars($d['kasir_nama']); ?></div>
                        </td>
                        <td style="font-size: 12.5px; max-width: 240px;"><?php echo htmlspecialchars($d['daftar_item']); ?></td>
                        <td><span class="badge" style="background: #f0fff4; color: #276749;"><?php echo htmlspecialchars($d['metode_bayar']); ?></span></td>
                        <td style="text-align: right; font-weight: 700; color: var(--primary);">Rp <?php echo number_format((int)$d['total'], 0, ',', '.'); ?></td>
                        <td style="text-align: right; font-weight: 700; color: #276749;">Rp <?php echo number_format($labaOrd, 0, ',', '.'); ?></td>
                        <td style="text-align: center;">
                            <a href="../struk.php?kode=<?php echo urlencode($d['kode_transaksi']); ?>" target="_blank" style="background: #ebf8ff; color: #2b6cb0; padding: 5px 9px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600;">Struk</a>
                        </td>
                    </tr>
                    <?php endwhile; endif; ?>

                    <?php if($ordCount === 0): ?>
                    <tr><td colspan="8" style="text-align: center; padding: 35px; color: var(--text-muted);">Tidak ada transaksi ditemukan pada rentang tanggal ini.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 3: PENGELUARAN OPERASIONAL -->
    <div id="tab-pengeluaran" class="tab-content">
        <div class="table-container">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                <h2 style="font-size: 16px; font-weight: 700;">Rincian Pengeluaran Periode Terpilih</h2>
                <a href="pengeluaran.php" style="font-size: 13px; color: var(--primary); font-weight: 700; text-decoration: none;">+ Kelola Pengeluaran &rarr;</a>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Kategori</th>
                        <th>Keterangan</th>
                        <th>Dicatat Oleh</th>
                        <th style="text-align: right;">Nominal (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $pengCount = 0;
                    if ($dataPengeluaran):
                    while ($pg = mysqli_fetch_assoc($dataPengeluaran)):
                        $pengCount++;
                    ?>
                    <tr>
                        <td><?php echo date('d/m/Y', strtotime($pg['tanggal'])); ?></td>
                        <td><span class="badge"><?php echo htmlspecialchars($pg['kategori']); ?></span></td>
                        <td><strong><?php echo htmlspecialchars($pg['keterangan']); ?></strong></td>
                        <td><?php echo htmlspecialchars($pg['dicatat_oleh']); ?></td>
                        <td style="text-align: right; font-weight: 700; color: #c53030;">Rp <?php echo number_format((int)$pg['nominal'], 0, ',', '.'); ?></td>
                    </tr>
                    <?php endwhile; endif; ?>
                    <?php if ($pengCount === 0): ?>
                        <tr><td colspan="5" style="text-align: center; padding: 30px; color: var(--text-muted);">Belum ada pengeluaran tercatat pada periode ini.</td></tr>
                    <?php else: ?>
                        <tr style="background: #f8fafc; font-weight: 800;">
                            <td colspan="4" style="text-align: right;">TOTAL PENGELUARAN</td>
                            <td style="text-align: right; color: #c53030;">Rp <?php echo number_format($totalPengeluaranPeriod, 0, ',', '.'); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
function switchReportTab(tabId, element) {
    document.querySelectorAll('.report-tab-btn').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
    element.classList.add('active');
    const target = document.getElementById(tabId);
    if (target) target.classList.add('active');
}
</script>

</body>
</html>
