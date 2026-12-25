<?php
session_start();
include 'config/koneksi.php';
include 'includes/auth.php';
include 'includes/bom_helper.php';

$currentUser = require_login($koneksi, 'admin/login.php');
$activeShift = get_active_shift($koneksi, (int) $currentUser['id']);

if (empty($_SESSION['cart'])) {
    header('Location: index.php');
    exit;
}

// Hitung ringkasan keranjang dengan lookup harga & HPP terbaru dari database
$cart_counts = array_count_values(array_column($_SESSION['cart'], 'id'));
$distinct_items = [];
$stmtMenu = mysqli_prepare($koneksi, "SELECT id, nama_menu, harga, harga_modal FROM menu WHERE id = ? LIMIT 1");
foreach (array_keys($cart_counts) as $cid) {
    $cidInt = intval($cid);
    mysqli_stmt_bind_param($stmtMenu, 'i', $cidInt);
    mysqli_stmt_execute($stmtMenu);
    $mRes = mysqli_stmt_get_result($stmtMenu);
    if ($mRow = mysqli_fetch_assoc($mRes)) {
        $distinct_items[$cidInt] = $mRow;
    }
}
mysqli_stmt_close($stmtMenu);

$total_belanja = 0;
$total_hpp = 0;
foreach ($cart_counts as $id => $jumlah) {
    $cidInt = intval($id);
    if (!isset($distinct_items[$cidInt])) continue;
    $qty = (int) $jumlah;
    $harga = (int) $distinct_items[$cidInt]['harga'];
    $hpp = ((int) $distinct_items[$cidInt]['harga_modal'] > 0)
        ? (int) $distinct_items[$cidInt]['harga_modal']
        : (int) round($harga * 0.60, -2);
    $distinct_items[$cidInt]['hpp_resolved'] = $hpp;
    $total_belanja += $harga * $qty;
    $total_hpp += $hpp * $qty;
}
$cart_count = count($_SESSION['cart']);

$checkout_error = '';
$old_nama = $_POST['nama'] ?? '';
$old_pesan = $_POST['pesan'] ?? '';
$old_tipe = in_array($_POST['tipe_pesanan'] ?? '', ['Dine-In', 'Takeaway'], true) ? $_POST['tipe_pesanan'] : 'Dine-In';
$old_metode = in_array($_POST['metode_bayar'] ?? '', ['Tunai', 'QRIS', 'Transfer'], true) ? $_POST['metode_bayar'] : 'Tunai';
$old_uang = isset($_POST['uang_bayar']) ? intval($_POST['uang_bayar']) : $total_belanja;

if (isset($_POST['checkout'])) {
    $nama = trim($_POST['nama'] ?? '');
    $pesan = trim($_POST['pesan'] ?? '');
    $tipe_pesanan = in_array($_POST['tipe_pesanan'] ?? '', ['Dine-In', 'Takeaway'], true) ? $_POST['tipe_pesanan'] : 'Dine-In';
    $metode_bayar = in_array($_POST['metode_bayar'] ?? '', ['Tunai', 'QRIS', 'Transfer'], true) ? $_POST['metode_bayar'] : 'Tunai';
    $uang_bayar = intval($_POST['uang_bayar'] ?? 0);

    if ($nama === '') {
        $checkout_error = 'Nama pelanggan atau nomor meja wajib diisi.';
    } elseif ($metode_bayar !== 'Tunai') {
        $uang_bayar = $total_belanja;
        $kembalian = 0;
    } else {
        if ($uang_bayar < $total_belanja) {
            $kurang = $total_belanja - $uang_bayar;
            $checkout_error = 'Uang tunai kurang Rp ' . number_format($kurang, 0, ',', '.') . ' dari total belanja.';
        } else {
            $kembalian = $uang_bayar - $total_belanja;
        }
    }

    if ($checkout_error === '') {
        $kode_transaksi = 'INV-' . date('Ymd-His') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $kasirId = (int) $currentUser['id'];
        $kasirNama = $currentUser['nama_lengkap'];
        $shiftId = $activeShift ? (int) $activeShift['id'] : null;

        $items_for_receipt = [];
        $items_for_bom = [];

        mysqli_begin_transaction($koneksi);
        try {
            $stmtOrder = mysqli_prepare(
                $koneksi,
                "INSERT INTO orders (kode_transaksi, nama_pembeli, pesan, tipe_pesanan, metode_bayar, total, total_hpp, uang_bayar, kembalian, kasir_id, kasir_nama, shift_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param(
                $stmtOrder,
                'sssssiiiiisi',
                $kode_transaksi,
                $nama,
                $pesan,
                $tipe_pesanan,
                $metode_bayar,
                $total_belanja,
                $total_hpp,
                $uang_bayar,
                $kembalian,
                $kasirId,
                $kasirNama,
                $shiftId
            );
            if (!mysqli_stmt_execute($stmtOrder)) {
                throw new Exception('Gagal menyimpan header pesanan.');
            }
            $orderId = mysqli_insert_id($koneksi);
            mysqli_stmt_close($stmtOrder);

            $stmtItem = mysqli_prepare(
                $koneksi,
                "INSERT INTO order_items (order_id, menu_id, nama_menu, harga_satuan, hpp_satuan, jumlah, subtotal, subtotal_hpp) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );

            foreach ($cart_counts as $id => $jumlah) {
                $cidInt = intval($id);
                if (!isset($distinct_items[$cidInt])) continue;

                $item = $distinct_items[$cidInt];
                $nama_menu = $item['nama_menu'];
                $harga_satuan = (int) $item['harga'];
                $hpp_satuan = (int) $item['hpp_resolved'];
                $qty = (int) $jumlah;
                $subtotal = $harga_satuan * $qty;
                $subtotal_hpp = $hpp_satuan * $qty;

                mysqli_stmt_bind_param(
                    $stmtItem,
                    'iisiiiii',
                    $orderId,
                    $cidInt,
                    $nama_menu,
                    $harga_satuan,
                    $hpp_satuan,
                    $qty,
                    $subtotal,
                    $subtotal_hpp
                );
                if (!mysqli_stmt_execute($stmtItem)) {
                    throw new Exception('Gagal menyimpan item pesanan.');
                }

                $items_for_receipt[] = [
                    'nama_menu' => $nama_menu,
                    'jumlah' => $qty,
                    'harga' => $harga_satuan,
                    'total' => $subtotal
                ];

                $items_for_bom[] = [
                    'menu_id' => $cidInt,
                    'nama_menu' => $nama_menu,
                    'jumlah' => $qty
                ];
            }
            mysqli_stmt_close($stmtItem);

            // Potong stok bahan baku otomatis (Smart Recipe / BOM) & sinkronkan status menu
            deductStockForOrder($koneksi, $kode_transaksi, $items_for_bom);

            mysqli_commit($koneksi);

            $_SESSION['last_order'] = [
                'kode_transaksi' => $kode_transaksi,
                'nama' => $nama,
                'pesan' => $pesan,
                'tipe_pesanan' => $tipe_pesanan,
                'metode_bayar' => $metode_bayar,
                'uang_bayar' => $uang_bayar,
                'kembalian' => $kembalian,
                'kasir_nama' => $kasirNama,
                'tanggal' => date('d-m-Y H:i:s'),
                'items' => $items_for_receipt,
                'total' => $total_belanja
            ];

            $_SESSION['cart'] = [];
            header('Location: struk.php?kode=' . urlencode($kode_transaksi));
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($koneksi);
            $checkout_error = 'Terjadi kesalahan saat menyimpan transaksi. Silakan coba lagi.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($storeSettings['nama_toko']); ?> POS - Pembayaran</title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings)); ?>">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .checkout-grid {
            display: grid;
            grid-template-columns: 1fr 360px;
            gap: 28px;
            max-width: 1050px;
            margin: 0 auto;
        }
        @media (max-width: 900px) {
            .checkout-grid {
                grid-template-columns: 1fr;
            }
        }
        .checkout-panel {
            background: var(--card-bg);
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
            padding: 28px;
        }
        .checkout-panel h3 {
            font-size: 18px;
            font-weight: 700;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 12px;
            color: var(--text-main);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .checkout-alert {
            background: #fff5f5;
            border: 1px solid #feb2b2;
            color: #c53030;
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .shift-warning-banner {
            max-width: 1050px;
            margin: 0 auto 18px;
            background: #fffaf0;
            border: 1px solid #fbd38d;
            color: #975a16;
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            position: relative;
            z-index: 1;
        }
        .shift-warning-banner a {
            background: #dd6b20;
            color: #ffffff;
            padding: 6px 12px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 12px;
            white-space: nowrap;
        }
        .segmented-options {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }
        .payment-options {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
        }
        @media (max-width: 520px) {
            .payment-options {
                grid-template-columns: 1fr;
            }
        }
        .option-card {
            position: relative;
        }
        .option-card input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }
        .option-card label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 10px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            background: #f8fafc;
            font-weight: 600;
            font-size: 14px;
            color: var(--text-main);
            cursor: pointer;
            margin-bottom: 0;
            transition: all 0.2s;
        }
        .option-card input[type="radio"]:checked + label {
            border-color: var(--primary);
            background: #fff5f5;
            color: var(--primary);
            box-shadow: 0 3px 10px rgba(196, 0, 0, 0.12);
        }
        .cash-panel {
            background: #f8fafc;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 22px;
        }
        .quick-cash-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 10px;
            margin-bottom: 14px;
        }
        .quick-cash-btn {
            background: #ffffff;
            border: 1px solid #cbd5e0;
            color: var(--text-main);
            padding: 7px 12px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s;
        }
        .quick-cash-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
            background: #fff5f5;
        }
        .quick-cash-btn.exact {
            background: #ebf8ff;
            border-color: #90cdf4;
            color: #2b6cb0;
        }
        .change-box {
            padding: 14px 16px;
            border-radius: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 700;
            font-size: 16px;
        }
        .change-box.ok {
            background: #f0fff4;
            border: 1px solid #9ae6b4;
            color: #276749;
        }
        .change-box.kurang {
            background: #fff5f5;
            border: 1px solid #feb2b2;
            color: #c53030;
        }
        .noncash-info {
            background: #ebf8ff;
            border: 1px solid #bee3f8;
            color: #2c5282;
            padding: 14px 16px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .order-summary-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 14px;
            font-size: 14px;
        }
        .order-summary-item .name { font-weight: 600; }
        .order-summary-item .qty { color: var(--text-muted); font-size: 13px; }
        .order-summary-item .price { font-weight: 600; color: var(--primary); }
        .order-summary-total {
            margin-top: 18px;
            padding-top: 18px;
            border-top: 2px dashed var(--border-color);
            display: flex;
            justify-content: space-between;
            font-size: 20px;
            font-weight: 800;
        }
    </style>
</head>
<body>

<div class="pos-layout">
    <?php $posPage = 'keranjang'; include 'includes/pos_sidebar.php'; ?>

    <!-- Main Content -->
    <div class="pos-main">
        <div class="pos-header">
            <h2>Selesaikan Pembayaran</h2>
            <div class="pos-header-actions">
                <a href="keranjang.php" class="pos-btn">
                    <i class="fas fa-arrow-left"></i> Kembali ke Keranjang
                </a>
            </div>
        </div>
        
        <div class="pos-content">
            <?php if (!$activeShift): ?>
                <div class="shift-warning-banner">
                    <span><i class="fas fa-info-circle"></i> Shift kasir Anda belum dibuka. Transaksi tetap dapat diproses, namun disarankan membuka shift terlebih dahulu agar masuk rekap tutup kasir.</span>
                    <a href="shift.php">Buka Shift</a>
                </div>
            <?php endif; ?>

            <form method="POST" id="checkoutForm" onsubmit="return validateCheckoutForm()">
                <div class="checkout-grid">
                    
                    <!-- Form Input Kasir -->
                    <div class="checkout-panel">
                        <h3><i class="fas fa-user-edit" style="color: var(--primary);"></i> Detail Pelanggan & Pembayaran</h3>

                        <div class="checkout-alert" id="clientErrorAlert" style="<?php echo $checkout_error ? '' : 'display:none;'; ?>">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span id="clientErrorText"><?php echo htmlspecialchars($checkout_error); ?></span>
                        </div>

                        <div class="form-group">
                            <label>Nama Pelanggan / Nomor Meja</label>
                            <input type="text" name="nama" id="inputNama" value="<?php echo htmlspecialchars($old_nama); ?>" placeholder="Contoh: Meja 4 / Bpk Budi" required autocomplete="off">
                        </div>

                        <div class="form-group">
                            <label>Tipe Pesanan</label>
                            <div class="segmented-options">
                                <div class="option-card">
                                    <input type="radio" name="tipe_pesanan" id="tipeDineIn" value="Dine-In" <?php echo $old_tipe === 'Dine-In' ? 'checked' : ''; ?>>
                                    <label for="tipeDineIn"><i class="fas fa-utensils"></i> Dine-In (Makan di Tempat)</label>
                                </div>
                                <div class="option-card">
                                    <input type="radio" name="tipe_pesanan" id="tipeTakeaway" value="Takeaway" <?php echo $old_tipe === 'Takeaway' ? 'checked' : ''; ?>>
                                    <label for="tipeTakeaway"><i class="fas fa-shopping-bag"></i> Takeaway (Bungkus)</label>
                                </div>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Metode Pembayaran</label>
                            <div class="payment-options">
                                <div class="option-card">
                                    <input type="radio" name="metode_bayar" id="metodeTunai" value="Tunai" <?php echo $old_metode === 'Tunai' ? 'checked' : ''; ?> onchange="togglePaymentMethod()">
                                    <label for="metodeTunai"><i class="fas fa-money-bill-wave"></i> Tunai</label>
                                </div>
                                <div class="option-card">
                                    <input type="radio" name="metode_bayar" id="metodeQris" value="QRIS" <?php echo $old_metode === 'QRIS' ? 'checked' : ''; ?> onchange="togglePaymentMethod()">
                                    <label for="metodeQris"><i class="fas fa-qrcode"></i> QRIS</label>
                                </div>
                                <div class="option-card">
                                    <input type="radio" name="metode_bayar" id="metodeTransfer" value="Transfer" <?php echo $old_metode === 'Transfer' ? 'checked' : ''; ?> onchange="togglePaymentMethod()">
                                    <label for="metodeTransfer"><i class="fas fa-university"></i> Transfer</label>
                                </div>
                            </div>
                        </div>

                        <!-- Panel Pembayaran Tunai & Kalkulator Kembalian -->
                        <div class="cash-panel" id="cashPaymentBox">
                            <div class="form-group" style="margin-bottom: 10px;">
                                <label for="uangBayarInput">Uang Tunai Diterima (Rp)</label>
                                <input type="number" name="uang_bayar" id="uangBayarInput" min="0" step="500" value="<?php echo $old_uang; ?>" oninput="calculateChange()" style="background: #ffffff; font-weight: 700; font-size: 16px;">
                            </div>

                            <div class="quick-cash-grid">
                                <button type="button" class="quick-cash-btn exact" onclick="setCashNominal(<?php echo $total_belanja; ?>)">Uang Pas</button>
                                <button type="button" class="quick-cash-btn" onclick="setCashNominal(10000)">Rp 10.000</button>
                                <button type="button" class="quick-cash-btn" onclick="setCashNominal(20000)">Rp 20.000</button>
                                <button type="button" class="quick-cash-btn" onclick="setCashNominal(50000)">Rp 50.000</button>
                                <button type="button" class="quick-cash-btn" onclick="setCashNominal(100000)">Rp 100.000</button>
                            </div>

                            <div class="change-box ok" id="changeBox">
                                <span id="changeLabel">Kembalian</span>
                                <span id="changeValue">Rp 0</span>
                            </div>
                        </div>

                        <!-- Info Non-Tunai -->
                        <div class="noncash-info" id="nonCashInfo" style="display: none; flex-direction: column; align-items: stretch; gap: 12px;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <i class="fas fa-info-circle" style="font-size: 18px;"></i>
                                <span>Pembayaran Non-Tunai: nominal otomatis sesuai total (<strong>Rp <?php echo number_format($total_belanja, 0, ',', '.'); ?></strong>)</span>
                            </div>
                            <?php if (!empty($storeSettings['qris_image'])): ?>
                            <div id="qrisPreviewBox" style="display: none; text-align: center; background: #ffffff; padding: 14px; border-radius: 10px; border: 1px solid #bee3f8;">
                                <div style="font-size: 12px; color: #2d3748; margin-bottom: 8px; font-weight: 700;">Scan QRIS <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></div>
                                <img src="assets/img/<?php echo htmlspecialchars($storeSettings['qris_image']); ?>" alt="QRIS Toko" style="max-width: 190px; max-height: 190px; border-radius: 8px; margin: 0 auto 8px; display: block;">
                                <div style="font-size: 15px; font-weight: 800; color: var(--primary);">Rp <?php echo number_format($total_belanja, 0, ',', '.'); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label>Catatan Pesanan (Opsional)</label>
                            <textarea name="pesan" placeholder="Contoh: Ayam dada, sambal level 3 dipisah, dll" rows="3"><?php echo htmlspecialchars($old_pesan); ?></textarea>
                        </div>
                        
                        <div style="margin-top: 24px;">
                            <button type="submit" name="checkout" class="btn-checkout" style="font-size: 17px; padding: 18px;">
                                <i class="fas fa-check-circle"></i> Proses Pesanan & Terbitkan Struk Digital
                            </button>
                        </div>
                    </div>
                    
                    <!-- Ringkasan Struk -->
                    <div class="checkout-panel" style="align-self: start;">
                        <h3><i class="fas fa-list-alt" style="color: var(--primary);"></i> Ringkasan Pesanan</h3>
                        
                        <?php foreach($cart_counts as $id => $jumlah): ?>
                            <?php $cidInt = intval($id); if (!isset($distinct_items[$cidInt])) continue; ?>
                            <?php $item = $distinct_items[$cidInt]; ?>
                            <div class="order-summary-item">
                                <div>
                                    <div class="name"><?php echo htmlspecialchars($item['nama_menu']); ?></div>
                                    <div class="qty"><?php echo $jumlah; ?>x Rp <?php echo number_format($item['harga'], 0, ',', '.'); ?></div>
                                </div>
                                <div class="price">Rp <?php echo number_format($item['harga'] * $jumlah, 0, ',', '.'); ?></div>
                            </div>
                        <?php endforeach; ?>
                        
                        <div class="order-summary-total">
                            <span>TOTAL</span>
                            <span style="color: var(--primary);">Rp <?php echo number_format($total_belanja, 0, ',', '.'); ?></span>
                        </div>
                    </div>

                </div>
            </form>
        </div>
    </div>

</div>

<script>
const TOTAL_BELANJA = <?php echo (int) $total_belanja; ?>;

function formatRp(val) {
    return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
}

function getSelectedMethod() {
    const checked = document.querySelector('input[name="metode_bayar"]:checked');
    return checked ? checked.value : 'Tunai';
}

function setCashNominal(nominal) {
    const input = document.getElementById('uangBayarInput');
    if (input) {
        input.value = nominal;
        calculateChange();
    }
}

function calculateChange() {
    const input = document.getElementById('uangBayarInput');
    const box = document.getElementById('changeBox');
    const label = document.getElementById('changeLabel');
    const valEl = document.getElementById('changeValue');
    if (!input || !box || !label || !valEl) return;

    const bayar = parseInt(input.value, 10) || 0;
    const selisih = bayar - TOTAL_BELANJA;

    if (selisih >= 0) {
        box.className = 'change-box ok';
        label.textContent = 'Kembalian';
        valEl.textContent = formatRp(selisih);
    } else {
        box.className = 'change-box kurang';
        label.textContent = 'Uang tunai kurang';
        valEl.textContent = formatRp(Math.abs(selisih));
    }
}

function togglePaymentMethod() {
    const method = getSelectedMethod();
    const cashBox = document.getElementById('cashPaymentBox');
    const nonCash = document.getElementById('nonCashInfo');
    const qrisBox = document.getElementById('qrisPreviewBox');
    const errAlert = document.getElementById('clientErrorAlert');

    if (method === 'Tunai') {
        if (cashBox) cashBox.style.display = 'block';
        if (nonCash) nonCash.style.display = 'none';
        if (qrisBox) qrisBox.style.display = 'none';
        calculateChange();
    } else {
        if (cashBox) cashBox.style.display = 'none';
        if (nonCash) nonCash.style.display = 'flex';
        if (qrisBox) qrisBox.style.display = (method === 'QRIS') ? 'block' : 'none';
        if (errAlert) errAlert.style.display = 'none';
    }
}

function validateCheckoutForm() {
    const method = getSelectedMethod();
    const errAlert = document.getElementById('clientErrorAlert');
    const errText = document.getElementById('clientErrorText');

    if (method === 'Tunai') {
        const input = document.getElementById('uangBayarInput');
        const bayar = parseInt(input ? input.value : '0', 10) || 0;
        if (bayar < TOTAL_BELANJA) {
            if (errText) errText.textContent = 'Uang tunai kurang dari total belanja! Minimal ' + formatRp(TOTAL_BELANJA) + '.';
            if (errAlert) errAlert.style.display = 'flex';
            if (input) input.focus();
            return false;
        }
    }
    if (errAlert) errAlert.style.display = 'none';
    return true;
}

document.addEventListener('DOMContentLoaded', function() {
    togglePaymentMethod();
    calculateChange();
});
</script>

<?php include 'includes/pos_bottom_nav.php'; ?>

</body>
</html>
