<?php
$posPage = $posPage ?? 'kasir';
$cart_count = $cart_count ?? 0;
$currentUser = $currentUser ?? ['role' => 'kasir'];
$isOwner = (($currentUser['role'] ?? '') === 'owner');
$isKasirPage = in_array($posPage, ['kasir', 'makanan', 'minuman'], true);
?>
<!-- Mobile Bottom Navigation (Tampil hanya di HP) -->
<nav class="pos-bottom-nav">
    <a href="index.php" class="<?php echo $isKasirPage ? 'active' : ''; ?>">
        <i class="fas fa-th-large"></i>
        <span>Kasir</span>
    </a>
    <a href="keranjang.php" id="bottomNavOrderLink" class="<?php echo $posPage === 'keranjang' ? 'active' : ''; ?>">
        <i class="fas fa-receipt"></i>
        <span>Pesanan</span>
        <?php if ($cart_count > 0): ?>
            <span class="nav-badge"><?php echo $cart_count; ?></span>
        <?php endif; ?>
    </a>
    <a href="riwayat_kasir.php" class="<?php echo $posPage === 'riwayat' ? 'active' : ''; ?>">
        <i class="fas fa-history"></i>
        <span>Riwayat</span>
    </a>
    <a href="shift.php" class="<?php echo $posPage === 'shift' ? 'active' : ''; ?>">
        <i class="fas fa-cash-register"></i>
        <span>Shift</span>
    </a>
    <?php if ($isOwner): ?>
        <a href="admin/dashboard.php">
            <i class="fas fa-cog"></i>
            <span>Owner</span>
        </a>
    <?php else: ?>
        <a href="admin/logout.php">
            <i class="fas fa-sign-out-alt"></i>
            <span>Keluar</span>
        </a>
    <?php endif; ?>
</nav>
