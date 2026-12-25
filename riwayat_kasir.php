<?php
session_start();
include 'config/koneksi.php';
include 'includes/auth.php';

$currentUser = require_login($koneksi, 'admin/login.php');
$userId = (int) $currentUser['id'];
$isOwner = ($currentUser['role'] === 'owner');
$activeShift = get_active_shift($koneksi, $userId);

$cart_count = (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) ? count($_SESSION['cart']) : 0;
$posPage = 'riwayat';

// Query transaksi hari ini (Owner melihat semua transaksi hari ini; Kasir melihat transaksi miliknya hari ini)
if ($isOwner) {
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT o.*, COALESCE(GROUP_CONCAT(CONCAT(oi.nama_menu, ' (x', oi.jumlah, ')') ORDER BY oi.id ASC SEPARATOR ', '), '-') AS daftar_item
         FROM orders o
         LEFT JOIN order_items oi ON oi.order_id = o.id
         WHERE DATE(o.tanggal) = CURDATE()
         GROUP BY o.id
         ORDER BY o.id DESC"
    );
} else {
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT o.*, COALESCE(GROUP_CONCAT(CONCAT(oi.nama_menu, ' (x', oi.jumlah, ')') ORDER BY oi.id ASC SEPARATOR ', '), '-') AS daftar_item
         FROM orders o
         LEFT JOIN order_items oi ON oi.order_id = o.id
         WHERE DATE(o.tanggal) = CURDATE() AND o.kasir_id = ?
         GROUP BY o.id
         ORDER BY o.id DESC"
    );
    mysqli_stmt_bind_param($stmt, 'i', $userId);
}

$todayOrders = [];
$totalNota = 0;
$totalOmzet = 0;
$totalTunai = 0;
$totalNonTunai = 0;

if ($stmt) {
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $todayOrders[] = $row;
        $totalNota++;
        $nom = (int) $row['total'];
        $totalOmzet += $nom;
        if (($row['metode_bayar'] ?? 'Tunai') === 'Tunai') {
            $totalTunai += $nom;
        } else {
            $totalNonTunai += $nom;
        }
    }
    mysqli_stmt_close($stmt);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($storeSettings['nama_toko']); ?> POS - Riwayat Hari Ini</title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings)); ?>">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .riwayat-kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(195px, 1fr));
            gap: 14px;
            margin-bottom: 22px;
            position: relative;
            z-index: 1;
        }
        .riwayat-kpi {
            background: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 16px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.03);
        }
        .riwayat-kpi-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 5px;
        }
        .riwayat-kpi-val {
            font-size: 20px;
            font-weight: 800;
            color: var(--text-main);
        }
    </style>
</head>
<body>

<div class="pos-layout">
    <?php include 'includes/pos_sidebar.php'; ?>

    <div class="pos-main">
        <div class="pos-header">
            <h2>Riwayat Transaksi Hari Ini (<?php echo date('d M Y'); ?>)</h2>
            <div class="pos-header-actions">
                <a href="index.php" class="pos-btn primary"><i class="fas fa-plus"></i> Pesanan Baru</a>
            </div>
        </div>

        <div class="pos-content">
            <!-- KPI Hari Ini -->
            <div class="riwayat-kpi-grid">
                <div class="riwayat-kpi">
                    <div class="riwayat-kpi-label"><i class="fas fa-receipt"></i> Jumlah Nota</div>
                    <div class="riwayat-kpi-val"><?php echo $totalNota; ?> nota</div>
                </div>
                <div class="riwayat-kpi">
                    <div class="riwayat-kpi-label"><i class="fas fa-coins"></i> Total Omzet Hari Ini</div>
                    <div class="riwayat-kpi-val" style="color: var(--primary);">Rp <?php echo number_format($totalOmzet, 0, ',', '.'); ?></div>
                </div>
                <div class="riwayat-kpi">
                    <div class="riwayat-kpi-label"><i class="fas fa-money-bill-wave"></i> Pembayaran Tunai</div>
                    <div class="riwayat-kpi-val" style="color: #276749;">Rp <?php echo number_format($totalTunai, 0, ',', '.'); ?></div>
                </div>
                <div class="riwayat-kpi">
                    <div class="riwayat-kpi-label"><i class="fas fa-qrcode"></i> Non-Tunai (QRIS/TF)</div>
                    <div class="riwayat-kpi-val" style="color: #2b6cb0;">Rp <?php echo number_format($totalNonTunai, 0, ',', '.'); ?></div>
                </div>
            </div>

            <!-- Tabel Riwayat -->
            <div class="table-container" style="position: relative; z-index: 1;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px;">
                    <h3 style="font-size: 16px; font-weight: 700;">
                        <i class="fas fa-history" style="color: var(--primary);"></i>
                        Daftar Nota (<?php echo $isOwner ? 'Semua Kasir' : htmlspecialchars($currentUser['nama_lengkap']); ?>)
                    </h3>
                    <div class="search-box" style="min-width: 240px;">
                        <i class="fas fa-search"></i>
                        <input type="text" id="riwayatSearch" placeholder="Cari nama pelanggan / no. struk..." onkeyup="filterRiwayat(this.value)">
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Jam &amp; No. Struk</th>
                            <th>Pelanggan</th>
                            <th>Detail Menu</th>
                            <th>Metode</th>
                            <th style="text-align: right;">Total</th>
                            <th style="text-align: center;">Struk Digital</th>
                        </tr>
                    </thead>
                    <tbody id="riwayatBody">
                        <?php if (count($todayOrders) === 0): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 36px; color: var(--text-muted);">
                                    <i class="fas fa-inbox" style="font-size: 36px; display: block; margin-bottom: 10px; color: #cbd5e0;"></i>
                                    Belum ada transaksi tercatat hari ini.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($todayOrders as $ord): ?>
                                <?php $searchText = strtolower($ord['nama_pembeli'] . ' ' . $ord['kode_transaksi'] . ' ' . $ord['daftar_item']); ?>
                                <tr class="riwayat-row" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                    <td>
                                        <div style="font-weight: 700;"><?php echo date('H:i', strtotime($ord['tanggal'])); ?> WIB</div>
                                        <div style="font-size: 11px; color: var(--text-muted); font-family: monospace;"><?php echo htmlspecialchars($ord['kode_transaksi']); ?></div>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($ord['nama_pembeli']); ?></strong>
                                        <div style="font-size: 11px; color: var(--text-muted);">
                                            <?php echo htmlspecialchars($ord['tipe_pesanan']); ?>
                                            <?php if ($isOwner): ?> • <?php echo htmlspecialchars($ord['kasir_nama']); ?><?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="font-size: 13px; max-width: 280px;"><?php echo htmlspecialchars($ord['daftar_item']); ?></td>
                                    <td>
                                        <span style="background: #f0fff4; color: #276749; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 700;">
                                            <?php echo htmlspecialchars($ord['metode_bayar']); ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right; font-weight: 700; color: var(--primary);">
                                        Rp <?php echo number_format((int)$ord['total'], 0, ',', '.'); ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <a href="struk.php?kode=<?php echo urlencode($ord['kode_transaksi']); ?>" target="_blank" style="display: inline-flex; align-items: center; gap: 5px; background: #ebf8ff; color: #2b6cb0; padding: 7px 12px; border-radius: 8px; text-decoration: none; font-size: 12px; font-weight: 700;">
                                            <i class="fas fa-receipt"></i> Buka Struk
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
</div>

<script>
function filterRiwayat(query) {
    const q = query.toLowerCase().trim();
    document.querySelectorAll('#riwayatBody .riwayat-row').forEach(row => {
        const txt = row.getAttribute('data-search') || '';
        row.style.display = (q === '' || txt.includes(q)) ? '' : 'none';
    });
}
</script>

<?php include 'includes/pos_bottom_nav.php'; ?>
</body>
</html>
