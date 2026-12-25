<?php
session_start();
include 'config/koneksi.php';
include 'includes/auth.php';

$currentUser = require_login($koneksi, 'admin/login.php');
$activeShift = get_active_shift($koneksi, (int) $currentUser['id']);

$data = mysqli_query($koneksi, "SELECT * FROM menu ORDER BY FIELD(kategori, 'Makanan', 'Minuman'), id ASC");

// Menghitung jumlah item & qty per menu di keranjang untuk render SSR
$cartRaw = (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) ? $_SESSION['cart'] : [];
$cart_count = count($cartRaw);
$cartQtyMap = array_count_values(array_column($cartRaw, 'id'));
$posPage = 'kasir';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($storeSettings['nama_toko']); ?> POS - Kasir</title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings)); ?>">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body>

<div class="pos-layout">
    <?php include 'includes/pos_sidebar.php'; ?>

    <!-- Main Content -->
    <div class="pos-main">
        <div class="pos-header">
            <h2>Katalog Kasir (All-in-One)</h2>
            <div class="pos-header-actions">
                <a href="keranjang.php" class="pos-btn primary" id="headerCartBtn">
                    <i class="fas fa-shopping-cart"></i> Lihat Pesanan<?php if ($cart_count > 0) echo " ($cart_count)"; ?>
                </a>
            </div>
        </div>
        
        <div class="pos-content">
            <!-- Filter & Search Toolbar (Ikon FontAwesome seragam) -->
            <div class="filter-container">
                <div class="filter-pills">
                    <button type="button" class="filter-btn active" data-filter="all" onclick="filterMenu('all', this)">
                        Semua (<?php echo mysqli_num_rows($data); ?>)
                    </button>
                    <button type="button" class="filter-btn" data-filter="fried-chicken" onclick="filterMenu('fried-chicken', this)">
                        <i class="fas fa-drumstick-bite"></i> Fried Chicken
                    </button>
                    <button type="button" class="filter-btn" data-filter="geprek-nasi" onclick="filterMenu('geprek-nasi', this)">
                        <i class="fas fa-pepper-hot"></i> Ayam Geprek + Nasi
                    </button>
                    <button type="button" class="filter-btn" data-filter="geprek-aja" onclick="filterMenu('geprek-aja', this)">
                        <i class="fas fa-fire"></i> Ayam Geprek (Aja)
                    </button>
                    <button type="button" class="filter-btn" data-filter="minuman" onclick="filterMenu('minuman', this)">
                        <i class="fas fa-coffee"></i> Minuman
                    </button>
                    <button type="button" class="filter-btn" data-filter="extra" onclick="filterMenu('extra', this)">
                        <i class="fas fa-utensils"></i> Nasi &amp; Ekstra
                    </button>
                </div>
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="menuSearch" placeholder="Cari menu (tekan / untuk fokus)..." onkeyup="searchMenu(this.value)">
                    <button type="button" id="clearSearchBtn" class="search-clear-btn" onclick="clearSearch()" title="Hapus pencarian (Esc)" aria-label="Hapus pencarian">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>

            <div class="menu-grid" id="menuGrid">
                <?php 
                mysqli_data_seek($data, 0);
                while ($d = mysqli_fetch_assoc($data)) {
                    $menuId = (int) $d['id'];
                    $nama = $d['nama_menu'];
                    $kategori = $d['kategori'] ?? 'Makanan';
                    $isHabis = (isset($d['status']) && $d['status'] === 'habis');
                    $qtyInCart = $isHabis ? 0 : (int) ($cartQtyMap[$menuId] ?? 0);

                    if ($kategori === 'Minuman') {
                        $subcat = 'minuman';
                        $badgeText = 'Minuman';
                        $badgeClass = 'badge-minuman';
                        $fallbackImg = 'assets/img/esteh.jpg';
                    } else {
                        $subcat = 'extra';
                        $badgeText = 'Tambahan';
                        $badgeClass = 'badge-extra';
                        $fallbackImg = 'assets/img/sambal merah.jpg';

                        if (in_array($nama, ['Ati Ampela', 'Usus', 'Kepala', 'Ceker'], true)) {
                            $subcat = 'fried-chicken extra';
                            $badgeText = 'Pelengkap';
                            $badgeClass = 'badge-extra';
                        } elseif (stripos($nama, 'Fried Chicken') !== false) {
                            $subcat = 'fried-chicken';
                            $badgeText = 'Fried Chicken';
                            $badgeClass = 'badge-fc';
                        } elseif (stripos($nama, '+ Nasi') !== false || stripos($nama, 'Paket Hemat (Ayam Geprek + Nasi)') !== false) {
                            $subcat = 'geprek-nasi';
                            $badgeText = 'Ayam Geprek + Nasi';
                            $badgeClass = 'badge-geprek-nasi';
                        } elseif (stripos($nama, '(Ayam Aja)') !== false) {
                            $subcat = 'geprek-aja';
                            $badgeText = 'Ayam Geprek (Aja)';
                            $badgeClass = 'badge-geprek-aja';
                        } elseif (stripos($nama, 'Nasi') !== false) {
                            $subcat = 'extra';
                            $badgeText = 'Nasi';
                            $badgeClass = 'badge-extra';
                        }
                    }
                ?>
                <div class="menu-item <?php echo $isHabis ? 'is-habis' : ($qtyInCart > 0 ? 'in-cart' : ''); ?>"
                     data-menu-id="<?php echo $menuId; ?>"
                     data-subcat="<?php echo htmlspecialchars($subcat); ?>"
                     data-name="<?php echo strtolower(htmlspecialchars($nama)); ?>">
                    <?php if ($isHabis): ?>
                        <span class="habis-ribbon">HABIS</span>
                    <?php else: ?>
                        <span class="card-qty-badge" id="cardBadge-<?php echo $menuId; ?>" style="display: <?php echo $qtyInCart > 0 ? 'flex' : 'none'; ?>;">
                            <?php echo $qtyInCart; ?>
                        </span>
                    <?php endif; ?>

                    <img src="assets/img/<?php echo htmlspecialchars($d['gambar']); ?>" 
                         onerror="this.onerror=null; this.src='<?php echo $fallbackImg; ?>';" 
                         class="menu-img" 
                         alt="<?php echo htmlspecialchars($nama); ?>">
                    <div class="menu-details">
                        <span class="item-badge <?php echo $badgeClass; ?>"><?php echo $badgeText; ?></span>
                        <div class="menu-title"><?php echo htmlspecialchars($nama); ?></div>
                        <div class="menu-price">Rp <?php echo number_format((int)$d['harga'], 0, ',', '.'); ?></div>

                        <div class="menu-card-action" id="cardAction-<?php echo $menuId; ?>">
                            <?php if ($isHabis): ?>
                                <button type="button" class="menu-add-btn disabled" disabled>
                                    <i class="fas fa-ban"></i> Stok Habis
                                </button>
                            <?php elseif ($qtyInCart > 0): ?>
                                <div class="card-qty-control">
                                    <button type="button" class="card-qty-btn minus" onclick="updateCart('minus', <?php echo $menuId; ?>)" aria-label="Kurangi"><i class="fas fa-minus"></i></button>
                                    <span class="card-qty-num"><?php echo $qtyInCart; ?></span>
                                    <button type="button" class="card-qty-btn plus" onclick="updateCart('add', <?php echo $menuId; ?>)" aria-label="Tambah"><i class="fas fa-plus"></i></button>
                                </div>
                            <?php else: ?>
                                <button type="button" class="menu-add-btn" onclick="addToCart(<?php echo $menuId; ?>, this)">
                                    <i class="fas fa-plus"></i> Tambah
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php } ?>

                <div id="noResultsMsg" style="display: none; grid-column: 1 / -1; text-align: center; padding: 40px; color: var(--text-muted);">
                    <i class="fas fa-search" style="font-size: 40px; margin-bottom: 15px; display: block; color: #cbd5e0;"></i>
                    Menu tidak ditemukan. Coba gunakan kata kunci pencarian lain.
                </div>
            </div>
        </div>
    </div>

    <?php include 'includes/pos_cart_panel.php'; ?>

</div>

<script src="assets/js/pos_cart.js?v=<?php echo time(); ?>"></script>
<script>
let currentFilter = 'all';

function filterMenu(subcat, element) {
    currentFilter = subcat;
    document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
    if (element) element.classList.add('active');
    
    const searchEl = document.getElementById('menuSearch');
    const query = searchEl ? searchEl.value.toLowerCase().trim() : '';
    applyFilterAndSearch(currentFilter, query);
}

function searchMenu(query) {
    const clearBtn = document.getElementById('clearSearchBtn');
    if (clearBtn) {
        clearBtn.style.display = query.trim().length > 0 ? 'flex' : 'none';
    }
    applyFilterAndSearch(currentFilter, query.toLowerCase().trim());
}

function clearSearch() {
    const searchEl = document.getElementById('menuSearch');
    if (searchEl) {
        searchEl.value = '';
        searchMenu('');
        searchEl.focus();
    }
}

function applyFilterAndSearch(subcat, query) {
    const items = document.querySelectorAll('#menuGrid .menu-item');
    let visibleCount = 0;
    
    items.forEach(item => {
        const itemCat = item.getAttribute('data-subcat') || '';
        const itemName = item.getAttribute('data-name') || '';
        
        const matchesCat = (subcat === 'all' || itemCat.split(' ').indexOf(subcat) !== -1);
        const matchesQuery = (query === '' || itemName.includes(query));
        
        if (matchesCat && matchesQuery) {
            item.style.display = '';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });

    const noResults = document.getElementById('noResultsMsg');
    if (noResults) {
        noResults.style.display = (visibleCount === 0) ? 'block' : 'none';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const params = new URLSearchParams(window.location.search);
    const initialFilter = params.get('filter');
    if (initialFilter) {
        const targetBtn = document.querySelector('.filter-btn[data-filter="' + initialFilter + '"]');
        if (targetBtn) {
            filterMenu(initialFilter, targetBtn);
        }
    }
});

// Shortcut keyboard '/' untuk fokus pencarian dan 'Escape' untuk hapus pencarian
document.addEventListener('keydown', function(e) {
    const searchEl = document.getElementById('menuSearch');
    const activeTag = document.activeElement ? document.activeElement.tagName.toLowerCase() : '';
    if (e.key === '/' && activeTag !== 'input' && activeTag !== 'textarea') {
        e.preventDefault();
        if (searchEl) searchEl.focus();
    } else if (e.key === 'Escape' && document.activeElement === searchEl) {
        clearSearch();
        searchEl.blur();
    }
});
</script>

<?php include 'includes/pos_bottom_nav.php'; ?>

</body>
</html>
