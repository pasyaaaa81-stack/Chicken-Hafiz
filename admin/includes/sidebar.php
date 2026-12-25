<?php
$activePage = $activePage ?? '';
if (!isset($storeSettings) && function_exists('get_store_settings')) {
    $storeSettings = get_store_settings($koneksi ?? null);
}
$brandName = $storeSettings['nama_toko'] ?? 'CHICKEN HAFIZ';
$brandLogo = function_exists('store_logo_path') ? store_logo_path($storeSettings, '../') : '../assets/img/geprek.png';

$sidebarItems = [
    ['key' => 'dashboard',   'href' => 'dashboard.php',   'icon' => 'fa-chart-line',          'label' => 'Dashboard Analitik'],
    ['key' => 'laporan',     'href' => 'laporan.php',     'icon' => 'fa-file-invoice-dollar', 'label' => 'Laporan & Laba Bersih'],
    ['key' => 'transaksi',   'href' => 'transaksi.php',   'icon' => 'fa-receipt',             'label' => 'Data Transaksi'],
    ['key' => 'pengeluaran', 'href' => 'pengeluaran.php', 'icon' => 'fa-wallet',              'label' => 'Pengeluaran Harian'],
    ['key' => 'bahan_baku',  'href' => 'bahan_baku.php',  'icon' => 'fa-boxes',               'label' => 'Stok Bahan Baku (BOM)'],
    ['key' => 'resep',       'href' => 'resep.php',       'icon' => 'fa-blender',             'label' => 'Resep & HPP Menu'],
    ['key' => 'menu',        'href' => 'menu.php',        'icon' => 'fa-hamburger',           'label' => 'Kelola Menu'],
    ['key' => 'shifts',      'href' => 'shifts.php',      'icon' => 'fa-user-clock',          'label' => 'Rekap Shift Kasir'],
    ['key' => 'users',       'href' => 'users.php',       'icon' => 'fa-users-cog',           'label' => 'Kelola Pengguna'],
    ['key' => 'pengaturan',  'href' => 'pengaturan.php',  'icon' => 'fa-sliders-h',           'label' => 'Pengaturan Toko'],
];
?>
<div class="sidebar">
    <div class="admin-brand">
        <img src="<?php echo htmlspecialchars($brandLogo); ?>" alt="Logo" class="admin-brand-logo" onerror="this.onerror=null; this.src='../assets/img/logo.jpg';">
        <h2><?php echo htmlspecialchars($brandName); ?></h2>
    </div>
    <?php foreach ($sidebarItems as $item): ?>
        <?php $isActive = ($activePage === $item['key']); ?>
        <a href="<?php echo $item['href']; ?>" <?php echo $isActive ? 'style="background: rgba(255,255,255,0.08); border-left: 4px solid var(--primary); color: white;"' : ''; ?>>
            <i class="fas <?php echo $item['icon']; ?>" style="margin-right: 10px; width: 20px;"></i> <?php echo $item['label']; ?>
        </a>
    <?php endforeach; ?>
    <a href="../index.php"><i class="fas fa-cash-register" style="margin-right: 10px; width: 20px;"></i> Buka Kasir POS</a>
    <a href="logout.php"><i class="fas fa-sign-out-alt" style="margin-right: 10px; width: 20px;"></i> Logout</a>
</div>
