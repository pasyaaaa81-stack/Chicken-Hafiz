<?php
$posPage = $posPage ?? 'kasir';
$cart_count = $cart_count ?? 0;
$currentUser = $currentUser ?? ['nama_lengkap' => 'Kasir', 'role' => 'kasir'];
$activeShift = $activeShift ?? null;
$isOwner = (($currentUser['role'] ?? '') === 'owner');
$isKasirPage = in_array($posPage, ['kasir', 'makanan', 'minuman'], true);
if (!isset($storeSettings) && function_exists('get_store_settings')) {
    $storeSettings = get_store_settings($koneksi ?? null);
}
$brandName = $storeSettings['nama_toko'] ?? 'CHICKEN HAFIZ';
$brandLogo = function_exists('store_logo_path') ? store_logo_path($storeSettings) : 'assets/img/geprek.png';
?>
<!-- Mobile Topbar (Tampil hanya di HP) -->
<div class="pos-mobile-topbar">
    <a href="index.php" class="pos-mobile-brand">
        <img src="<?php echo htmlspecialchars($brandLogo); ?>" alt="Logo <?php echo htmlspecialchars($brandName); ?>" onerror="this.onerror=null; this.src='assets/img/logo.jpg';">
        <div>
            <div class="pos-mobile-brand-title"><?php echo htmlspecialchars($brandName); ?></div>
            <div class="pos-mobile-brand-subtitle">
                <?php echo htmlspecialchars($currentUser['nama_lengkap']); ?>
                (<?php echo $isOwner ? 'Owner' : 'Kasir'; ?>)
            </div>
        </div>
    </a>
    <div class="pos-mobile-actions" style="display: flex; align-items: center; gap: 6px;">
        <a href="shift.php" style="text-decoration: none; font-size: 11px; font-weight: 700; padding: 5px 9px; border-radius: 14px; <?php echo $activeShift ? 'background:#c6f6d5;color:#22543d;' : 'background:#feebc8;color:#c05621;'; ?>">
            <?php echo $activeShift ? 'Shift Buka' : 'Buka Shift'; ?>
        </a>
        <a href="keranjang.php" class="pos-mobile-cart-btn">
            <i class="fas fa-shopping-cart"></i>
            <span id="mobileTopCartCount"><?php echo $cart_count; ?></span>
        </a>
    </div>
</div>

<!-- Sidebar Desktop -->
<div class="pos-sidebar">
    <div class="pos-brand">
        <img src="<?php echo htmlspecialchars($brandLogo); ?>" alt="Logo <?php echo htmlspecialchars($brandName); ?>" class="pos-brand-img" onerror="this.onerror=null; this.src='assets/img/logo.jpg';">
        <h1><?php echo htmlspecialchars($brandName); ?></h1>
        <p>Kasir Point of Sale</p>
        <div style="margin-top: 10px; display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 14px; font-size: 11px; font-weight: 700; background: <?php echo $isOwner ? '#ebf8ff' : '#f0fff4'; ?>; color: <?php echo $isOwner ? '#2b6cb0' : '#276749'; ?>;">
            <i class="fas <?php echo $isOwner ? 'fa-user-shield' : 'fa-user-tag'; ?>"></i>
            <span><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?> (<?php echo $isOwner ? 'Owner' : 'Kasir'; ?>)</span>
        </div>
        <div style="margin-top: 6px;">
            <a href="shift.php" style="display: inline-block; text-decoration: none; font-size: 11px; font-weight: 700; padding: 3px 10px; border-radius: 12px; <?php echo $activeShift ? 'background:#c6f6d5; color:#22543d;' : 'background:#feebc8; color:#c05621;'; ?>">
                <i class="fas fa-clock"></i> <?php echo $activeShift ? 'Shift Aktif (#' . (int)$activeShift['id'] . ')' : 'Shift Belum Dibuka'; ?>
            </a>
        </div>
    </div>
    <div class="pos-nav">
        <a href="index.php" class="<?php echo $isKasirPage ? 'active' : ''; ?>"><i class="fas fa-th-large"></i> Kasir (Menu)</a>
        <a href="keranjang.php" id="sidebarOrderLink" class="<?php echo $posPage === 'keranjang' ? 'active' : ''; ?>"><i class="fas fa-receipt"></i> Order Ticket<?php if ($cart_count > 0) echo " ($cart_count)"; ?></a>
        <a href="riwayat_kasir.php" class="<?php echo $posPage === 'riwayat' ? 'active' : ''; ?>"><i class="fas fa-history"></i> Riwayat Hari Ini</a>
        <a href="shift.php" class="<?php echo $posPage === 'shift' ? 'active' : ''; ?>"><i class="fas fa-cash-register"></i> Shift Kasir</a>
    </div>
    <div class="pos-nav-footer" style="display: flex; flex-direction: column; gap: 10px;">
        <?php if ($isOwner): ?>
            <a href="admin/dashboard.php"><i class="fas fa-chart-line"></i> Panel Owner</a>
        <?php endif; ?>
        <a href="admin/logout.php" style="color: #e53e3e;"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</div>
