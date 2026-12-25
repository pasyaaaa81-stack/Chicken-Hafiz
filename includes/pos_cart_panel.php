<?php
// Hitung data awal keranjang agar render SSR langsung sinkron sebelum JS berjalan
$pos_cart_raw = (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) ? $_SESSION['cart'] : [];
$pos_cart_counts = array_count_values(array_column($pos_cart_raw, 'id'));
$pos_distinct = [];
foreach ($pos_cart_raw as $cItem) {
    if (isset($cItem['id']) && !isset($pos_distinct[$cItem['id']])) {
        $pos_distinct[$cItem['id']] = $cItem;
    }
}
$pos_cart_total = 0;
foreach ($pos_cart_counts as $cid => $cqty) {
    if (isset($pos_distinct[$cid])) {
        $pos_cart_total += ((int)$pos_distinct[$cid]['harga']) * ((int)$cqty);
    }
}
?>
<!-- Panel Keranjang Mini Live (Desktop Split-Screen) -->
<aside class="pos-cart-panel" id="posCartPanel">
    <div class="pos-cart-header">
        <h3>
            <i class="fas fa-shopping-basket" style="color: var(--primary);"></i>
            Pesanan Saat Ini
            <span class="pos-cart-count-pill" id="miniCartCountPill"><?php echo $cart_count; ?></span>
        </h3>
        <button type="button" class="mini-cart-clear-btn" id="miniCartClearBtn" onclick="clearCart()" style="<?php echo $cart_count > 0 ? '' : 'display:none;'; ?>">
            <i class="fas fa-trash-alt"></i> Kosongkan
        </button>
    </div>

    <div class="mini-cart-items" id="miniCartItems">
        <?php if ($cart_count > 0): ?>
            <?php foreach ($pos_cart_counts as $cid => $cqty): ?>
                <?php if (!isset($pos_distinct[$cid])) continue; ?>
                <?php $cRow = $pos_distinct[$cid]; $cSub = ((int)$cRow['harga']) * ((int)$cqty); ?>
                <div class="mini-cart-item">
                    <div class="mini-cart-item-info">
                        <div class="mini-cart-item-name"><?php echo htmlspecialchars($cRow['nama_menu']); ?></div>
                        <div class="mini-cart-item-sub">Rp <?php echo number_format($cSub, 0, ',', '.'); ?></div>
                    </div>
                    <div class="mini-cart-qty">
                        <button type="button" class="mini-qty-btn minus" onclick="updateCart('minus', <?php echo (int)$cid; ?>)"><i class="fas fa-minus"></i></button>
                        <span class="mini-qty-val"><?php echo (int)$cqty; ?></span>
                        <button type="button" class="mini-qty-btn plus" onclick="updateCart('add', <?php echo (int)$cid; ?>)"><i class="fas fa-plus"></i></button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="mini-cart-empty">
                <i class="fas fa-receipt"></i>
                <p>Belum ada pesanan</p>
                <span>Klik tombol "+ Tambah" pada menu untuk mulai mencatat pesanan.</span>
            </div>
        <?php endif; ?>
    </div>

    <div class="mini-cart-footer" id="miniCartFooter" style="<?php echo $cart_count > 0 ? '' : 'display:none;'; ?>">
        <div class="mini-cart-total-row">
            <span>Total</span>
            <span id="miniCartTotal">Rp <?php echo number_format($pos_cart_total, 0, ',', '.'); ?></span>
        </div>
        <div class="mini-cart-actions">
            <a href="checkout.php" class="mini-cart-checkout-btn">
                <i class="fas fa-cash-register"></i> Lanjut Pembayaran
            </a>
            <a href="keranjang.php" class="mini-cart-ticket-link">Buka Halaman Order Ticket</a>
        </div>
    </div>
</aside>

<!-- Floating Bar Ringkas (Tablet / HP) -->
<a href="checkout.php" class="pos-floating-cart <?php echo $cart_count > 0 ? '' : 'is-hidden'; ?>" id="posFloatingCart">
    <div class="pos-floating-cart-info">
        <span class="pos-floating-cart-count" id="floatingCartCount"><?php echo $cart_count; ?> item dipilih</span>
        <span class="pos-floating-cart-total" id="floatingCartTotal">Rp <?php echo number_format($pos_cart_total, 0, ',', '.'); ?></span>
    </div>
    <span class="pos-floating-cart-cta">
        Bayar <i class="fas fa-arrow-right"></i>
    </span>
</a>

<!-- Toast Feedback -->
<div class="pos-toast" id="posToast" role="status" aria-live="polite"></div>
