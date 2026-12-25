<?php
session_start();
include 'config/koneksi.php';
include 'includes/auth.php';

$currentUser = require_login($koneksi, 'admin/login.php');
$activeShift = get_active_shift($koneksi, (int) $currentUser['id']);

if(!isset($_SESSION['cart'])){
    $_SESSION['cart'] = [];
}

if(isset($_GET['tambah'])){
    $id = intval($_GET['tambah']);
    if ($id > 0) {
        $stmt = mysqli_prepare($koneksi, "SELECT id, nama_menu, kategori, harga, harga_modal, gambar, status FROM menu WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $data = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($data && (!isset($data['status']) || $data['status'] !== 'habis')) {
            $_SESSION['cart'][] = $data;
        }
    }
    header('Location: keranjang.php');
    exit;
}

if(isset($_GET['kurang'])){
    $id = intval($_GET['kurang']);
    foreach($_SESSION['cart'] as $key => $item){
        if((int)$item['id'] === $id){
            unset($_SESSION['cart'][$key]);
            break; // Hanya hapus satu item
        }
    }
    // Reindex array setelah unset
    $_SESSION['cart'] = array_values($_SESSION['cart']);
    header('Location: keranjang.php');
    exit;
}

if(isset($_GET['kosongkan'])){
    $_SESSION['cart'] = [];
    header('Location: keranjang.php');
    exit;
}

$total = 0;
// Menghitung jumlah item di keranjang
$cart_count = count($_SESSION['cart']);

// Group items for display
$cart_counts = array_count_values(array_column($_SESSION['cart'], 'id'));
$distinct_items = [];
foreach($_SESSION['cart'] as $item) {
    if(!isset($distinct_items[$item['id']])) {
        $distinct_items[$item['id']] = $item;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($storeSettings['nama_toko']); ?> POS - Keranjang</title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings)); ?>">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .qty-control {
            display: flex;
            align-items: center;
            margin-top: 8px;
        }
        .qty-btn {
            width: 28px;
            height: 28px;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
            font-size: 16px;
            transition: all 0.2s;
        }
        .qty-btn.minus {
            background: #e2e8f0;
            color: #4a5568;
        }
        .qty-btn.minus:hover {
            background: #cbd5e0;
        }
        .qty-btn.plus {
            background: var(--primary);
            color: white;
        }
        .qty-btn.plus:hover {
            background: var(--primary-hover);
            transform: scale(1.05);
        }
        .qty-value {
            margin: 0 12px;
            font-weight: 700;
            font-size: 15px;
            color: var(--text-main);
            min-width: 20px;
            text-align: center;
        }
    </style>
</head>
<body>

<div class="pos-layout">
    <?php $posPage = 'keranjang'; include 'includes/pos_sidebar.php'; ?>

    <!-- Main Content -->
    <div class="pos-main">
        <div class="pos-header">
            <h2>Order Ticket (Keranjang)</h2>
            <div class="pos-header-actions">
                <?php if($cart_count > 0): ?>
                <a href="keranjang.php?kosongkan=1" class="pos-btn" style="color: #e53e3e;">
                    <i class="fas fa-trash"></i> Kosongkan
                </a>
                <?php endif; ?>
                <a href="index.php" class="pos-btn">
                    <i class="fas fa-plus"></i> Tambah Menu
                </a>
            </div>
        </div>
        
        <div class="pos-content">
            <?php if($cart_count > 0): ?>
            <div class="ticket-container">
                <div class="ticket-header">
                    <h2><i class="fas fa-receipt"></i> STRUK PESANAN</h2>
                    <p>Pesanan Saat Ini</p>
                </div>
                
                <div class="ticket-items">
                    <?php foreach($cart_counts as $id => $jumlah): ?>
                    <?php 
                        $item = $distinct_items[$id]; 
                        $subtotal = $item['harga'] * $jumlah;
                        $total += $subtotal;
                    ?>
                    <div class="ticket-item">
                        <div class="ticket-item-info">
                            <img src="assets/img/<?php echo htmlspecialchars($item['gambar']); ?>" 
                                 onerror="this.onerror=null; this.src='assets/img/sambal merah.jpg';" 
                                 class="ticket-item-img" 
                                 alt="<?php echo htmlspecialchars($item['nama_menu']); ?>">
                            <div>
                                <div class="ticket-item-name"><?php echo htmlspecialchars($item['nama_menu']); ?></div>
                                <div class="ticket-item-price">Rp <?php echo number_format($item['harga'], 0, ',', '.'); ?> / porsi</div>
                                <div class="qty-control">
                                    <a href="keranjang.php?kurang=<?php echo $id; ?>" class="qty-btn minus"><i class="fas fa-minus" style="font-size: 12px;"></i></a>
                                    <span class="qty-value"><?php echo $jumlah; ?></span>
                                    <a href="keranjang.php?tambah=<?php echo $id; ?>" class="qty-btn plus"><i class="fas fa-plus" style="font-size: 12px;"></i></a>
                                </div>
                            </div>
                        </div>
                        <div class="ticket-item-total" style="display:flex; align-items:center;">
                            Rp <?php echo number_format($subtotal, 0, ',', '.'); ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="ticket-summary">
                    <div class="ticket-total">
                        <span>Total:</span>
                        <span>Rp <?php echo number_format($total, 0, ',', '.'); ?></span>
                    </div>
                    <a href="checkout.php" class="btn-checkout">
                        <i class="fas fa-arrow-right"></i> Lanjut Pembayaran
                    </a>
                </div>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-shopping-basket"></i>
                <h2>Keranjang Kosong</h2>
                <p>Belum ada menu yang ditambahkan ke pesanan.</p>
                <br>
                <a href="index.php" class="pos-btn primary" style="display:inline-flex; width:auto; padding: 12px 30px;">
                    Mulai Pesanan Baru
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php include 'includes/pos_bottom_nav.php'; ?>

</body>
</html>