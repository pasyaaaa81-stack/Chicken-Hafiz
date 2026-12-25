<?php
session_start();
include 'config/koneksi.php';

$order = null;
$kodeParam = trim($_GET['kode'] ?? '');

if ($kodeParam !== '') {
    // 1. Cari di tabel orders + order_items (skema ter-normalisasi)
    $stmtOrd = mysqli_prepare(
        $koneksi,
        "SELECT id, kode_transaksi, nama_pembeli, pesan, tipe_pesanan, metode_bayar, total, uang_bayar, kembalian, kasir_nama, tanggal FROM orders WHERE kode_transaksi = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($stmtOrd, 's', $kodeParam);
    mysqli_stmt_execute($stmtOrd);
    $resOrd = mysqli_stmt_get_result($stmtOrd);
    $ordRow = mysqli_fetch_assoc($resOrd);
    mysqli_stmt_close($stmtOrd);

    if ($ordRow) {
        $stmtItems = mysqli_prepare(
            $koneksi,
            "SELECT nama_menu, harga_satuan, jumlah, subtotal FROM order_items WHERE order_id = ? ORDER BY id ASC"
        );
        mysqli_stmt_bind_param($stmtItems, 'i', $ordRow['id']);
        mysqli_stmt_execute($stmtItems);
        $resItems = mysqli_stmt_get_result($stmtItems);
        $dbItems = [];
        while ($it = mysqli_fetch_assoc($resItems)) {
            $dbItems[] = [
                'nama_menu' => $it['nama_menu'],
                'jumlah' => (int) $it['jumlah'],
                'harga' => (int) $it['harga_satuan'],
                'total' => (int) $it['subtotal']
            ];
        }
        mysqli_stmt_close($stmtItems);

        $order = [
            'kode_transaksi' => $ordRow['kode_transaksi'],
            'nama' => $ordRow['nama_pembeli'],
            'pesan' => $ordRow['pesan'],
            'tipe_pesanan' => !empty($ordRow['tipe_pesanan']) ? $ordRow['tipe_pesanan'] : 'Dine-In',
            'metode_bayar' => !empty($ordRow['metode_bayar']) ? $ordRow['metode_bayar'] : 'Tunai',
            'uang_bayar' => ((int) $ordRow['uang_bayar'] > 0) ? (int) $ordRow['uang_bayar'] : (int) $ordRow['total'],
            'kembalian' => (int) $ordRow['kembalian'],
            'kasir_nama' => !empty($ordRow['kasir_nama']) ? $ordRow['kasir_nama'] : 'Kasir',
            'tanggal' => date('d-m-Y H:i:s', strtotime($ordRow['tanggal'])),
            'items' => $dbItems,
            'total' => (int) $ordRow['total']
        ];
    } else {
        // Fallback ke tabel transaksi lama jika masih ada
        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT kode_transaksi, nama_pembeli, pesan, nama_menu, jumlah, total, tipe_pesanan, metode_bayar, uang_bayar, kembalian, tanggal FROM transaksi WHERE kode_transaksi = ? ORDER BY id ASC"
        );
        mysqli_stmt_bind_param($stmt, 's', $kodeParam);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $dbItems = [];
        $firstRow = null;
        $grandTotal = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            if ($firstRow === null) {
                $firstRow = $r;
            }
            $qty = max(1, (int) $r['jumlah']);
            $sub = (int) $r['total'];
            $hargaSatuan = (int) round($sub / $qty);
            $grandTotal += $sub;
            $dbItems[] = [
                'nama_menu' => $r['nama_menu'],
                'jumlah' => $qty,
                'harga' => $hargaSatuan,
                'total' => $sub
            ];
        }
        mysqli_stmt_close($stmt);

        if ($firstRow !== null) {
            $metode = !empty($firstRow['metode_bayar']) ? $firstRow['metode_bayar'] : 'Tunai';
            $uangBayar = ((int) $firstRow['uang_bayar'] > 0) ? (int) $firstRow['uang_bayar'] : $grandTotal;
            $kembalian = (int) $firstRow['kembalian'];
            $order = [
                'kode_transaksi' => $firstRow['kode_transaksi'],
                'nama' => $firstRow['nama_pembeli'],
                'pesan' => $firstRow['pesan'],
                'tipe_pesanan' => !empty($firstRow['tipe_pesanan']) ? $firstRow['tipe_pesanan'] : 'Dine-In',
                'metode_bayar' => $metode,
                'uang_bayar' => $uangBayar,
                'kembalian' => $kembalian,
                'kasir_nama' => 'Kasir',
                'tanggal' => date('d-m-Y H:i:s', strtotime($firstRow['tanggal'])),
                'items' => $dbItems,
                'total' => $grandTotal
            ];
        }
    }
}

if ($order === null && isset($_SESSION['last_order'])) {
    $order = $_SESSION['last_order'];
}

if ($order === null) {
    header('Location: index.php');
    exit;
}

$kodeStruk = $order['kode_transaksi'] ?? ('INV-' . date('Ymd'));
$tipePesanan = $order['tipe_pesanan'] ?? 'Dine-In';
$metodeBayar = $order['metode_bayar'] ?? 'Tunai';
$uangBayar = isset($order['uang_bayar']) ? (int) $order['uang_bayar'] : (int) $order['total'];
$kembalian = isset($order['kembalian']) ? (int) $order['kembalian'] : max(0, $uangBayar - (int) $order['total']);
$kasirNama = $order['kasir_nama'] ?? 'Kasir';

$namaToko = $storeSettings['nama_toko'] ?? 'CHICKEN HAFIZ';
$sloganToko = $storeSettings['slogan'] ?? 'Krispi Juara, Sambal Menggoda';
$alamatToko = $storeSettings['alamat'] ?? '';
$teleponToko = $storeSettings['telepon'] ?? '';
$footerToko = $storeSettings['footer_struk'] ?? 'Terima Kasih, Silakan Datang Kembali';
$logoToko = store_logo_path($storeSettings);

// Susun teks struk polos untuk fitur Kirim WhatsApp
$waLines = [
    "*STRUK DIGITAL - " . strtoupper($namaToko) . "*",
];
if ($alamatToko !== '') $waLines[] = $alamatToko;
if ($teleponToko !== '') $waLines[] = "Telp/WA: " . $teleponToko;
$waLines[] = "No. Struk: " . $kodeStruk;
$waLines[] = "Tanggal  : " . $order['tanggal'];
$waLines[] = "Kasir    : " . $kasirNama;
$waLines[] = "Pelanggan: " . $order['nama'];
$waLines[] = "Tipe     : " . $tipePesanan;
$waLines[] = "--------------------------------";
foreach ($order['items'] as $it) {
    $waLines[] = $it['nama_menu'] . " (" . $it['jumlah'] . "x " . number_format($it['harga'], 0, ',', '.') . ") = Rp " . number_format($it['total'], 0, ',', '.');
}
$waLines[] = "--------------------------------";
$waLines[] = "*TOTAL   : Rp " . number_format($order['total'], 0, ',', '.') . "*";
$waLines[] = "Metode   : " . $metodeBayar;
$waLines[] = "Bayar    : Rp " . number_format($uangBayar, 0, ',', '.');
$waLines[] = "Kembali  : Rp " . number_format($kembalian, 0, ',', '.');
if (!empty($order['pesan'])) {
    $waLines[] = "Catatan  : " . $order['pesan'];
}
$waLines[] = "";
$waLines[] = $footerToko . " (" . $namaToko . ")";
$waText = implode("\n", $waLines);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Digital - <?php echo htmlspecialchars($namaToko); ?> POS</title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars($logoToko); ?>">
    <link href="https://fonts.googleapis.com/css2?family=Courier+Prime:ital,wght@0,400;0,700;1,400&family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            background-color: #f4f6f8;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 30px 16px 50px;
            font-family: 'Inter', sans-serif;
            color: #1a202c;
        }
        .struk-container {
            background-color: #fff;
            width: 100%;
            max-width: 360px; /* Lebar kartu Struk Digital */
            padding: 24px 22px;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.08);
            position: relative;
            overflow: hidden;
            font-family: 'Courier Prime', monospace;
        }
        /* Latar belakang watermark logo pada struk digital */
        .struk-container::before {
            content: "";
            position: absolute;
            top: 55%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 210px;
            height: 210px;
            background-image: url('<?php echo htmlspecialchars($logoToko); ?>');
            background-repeat: no-repeat;
            background-position: center;
            background-size: contain;
            opacity: 0.08;
            pointer-events: none;
            z-index: 0;
        }
        .struk-container > * {
            position: relative;
            z-index: 1;
        }
        .struk-logo {
            width: 72px;
            height: 72px;
            object-fit: contain;
            display: block;
            margin: 0 auto 8px;
        }
        .header {
            text-align: center;
            margin-bottom: 16px;
            border-bottom: 1px dashed #333;
            padding-bottom: 12px;
        }
        .header h1 {
            font-size: 22px;
            margin-bottom: 4px;
            letter-spacing: 0.5px;
        }
        .header p {
            font-size: 12px;
            color: #4a5568;
        }
        .badge-digital {
            display: inline-block;
            margin-top: 6px;
            padding: 2px 10px;
            border-radius: 12px;
            background: #edf2f7;
            font-family: 'Inter', sans-serif;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.6px;
            color: #2d3748;
            text-transform: uppercase;
        }
        .info {
            font-size: 12.5px;
            margin-bottom: 14px;
            border-bottom: 1px dashed #333;
            padding-bottom: 10px;
        }
        .info div {
            display: flex;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 4px;
        }
        .items {
            margin-bottom: 14px;
            border-bottom: 1px dashed #333;
            padding-bottom: 10px;
        }
        .item {
            font-size: 13px;
            margin-bottom: 8px;
        }
        .item-name {
            display: block;
            font-weight: 700;
            margin-bottom: 2px;
        }
        .item-details {
            display: flex;
            justify-content: space-between;
        }
        .total-section {
            font-size: 15px;
            font-weight: bold;
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .payment-summary {
            font-size: 12.5px;
            border-top: 1px dashed #cbd5e0;
            padding-top: 8px;
            margin-bottom: 14px;
        }
        .payment-summary div {
            display: flex;
            justify-content: space-between;
            margin-bottom: 3px;
        }
        .footer {
            text-align: center;
            font-size: 12px;
            border-top: 1px dashed #333;
            padding-top: 12px;
        }
        .actions-wrapper {
            width: 100%;
            max-width: 360px;
            margin-top: 18px;
        }
        .actions {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 11px 12px;
            background-color: #c40000;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-family: 'Inter', sans-serif;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            transition: opacity 0.2s, transform 0.1s;
        }
        .btn:hover { opacity: 0.92; transform: translateY(-1px); }
        .btn-wa { background-color: #25D366; color: #ffffff; }
        .btn-png { background-color: #2b6cb0; color: #ffffff; }
        .btn-secondary { background-color: #4a5568; color: #ffffff; }
        .btn-full { grid-column: 1 / -1; }

        .wa-box {
            margin-top: 12px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            display: none;
        }
        .wa-box label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 6px;
            color: #4a5568;
        }
        .wa-input-row {
            display: flex;
            gap: 8px;
        }
        .wa-input-row input {
            flex: 1;
            padding: 9px 11px;
            border: 1px solid #cbd5e0;
            border-radius: 8px;
            font-size: 13px;
            font-family: 'Inter', sans-serif;
        }

        /* Mode Cetak / Simpan PDF Manual */
        @media print {
            body {
                background-color: #fff;
                padding: 0;
            }
            .struk-container {
                box-shadow: none;
                border-radius: 0;
                margin: 0 auto;
                padding: 10px;
                max-width: 100%;
                width: 320px;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>

<div class="struk-container" id="strukCapture">
    
    <div class="header">
        <img src="<?php echo htmlspecialchars($logoToko); ?>" alt="Logo <?php echo htmlspecialchars($namaToko); ?>" class="struk-logo" onerror="this.onerror=null; this.src='assets/img/logo.jpg';">
        <h1><?php echo htmlspecialchars($namaToko); ?></h1>
        <?php if ($sloganToko !== ''): ?><p><?php echo htmlspecialchars($sloganToko); ?></p><?php endif; ?>
        <?php if ($alamatToko !== ''): ?><p style="margin-top: 2px;"><?php echo htmlspecialchars($alamatToko); ?></p><?php endif; ?>
        <?php if ($teleponToko !== ''): ?><p>Telp/WA: <?php echo htmlspecialchars($teleponToko); ?></p><?php endif; ?>
        <span class="badge-digital">Struk Digital</span>
    </div>

    <div class="info">
        <div>
            <span>No. Struk:</span>
            <span><strong><?php echo htmlspecialchars($kodeStruk); ?></strong></span>
        </div>
        <div>
            <span>Tanggal:</span>
            <span><?php echo htmlspecialchars($order['tanggal']); ?></span>
        </div>
        <div>
            <span>Kasir:</span>
            <span><?php echo htmlspecialchars($kasirNama); ?></span>
        </div>
        <div>
            <span>Pelanggan:</span>
            <span><?php echo htmlspecialchars($order['nama']); ?></span>
        </div>
        <div>
            <span>Tipe:</span>
            <span><?php echo htmlspecialchars($tipePesanan); ?></span>
        </div>
    </div>

    <div class="items">
        <?php foreach($order['items'] as $item): ?>
        <div class="item">
            <span class="item-name"><?php echo htmlspecialchars($item['nama_menu']); ?></span>
            <div class="item-details">
                <span><?php echo (int)$item['jumlah']; ?> x <?php echo number_format($item['harga'], 0, ',', '.'); ?></span>
                <span>Rp <?php echo number_format($item['total'], 0, ',', '.'); ?></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="total-section">
        <span>TOTAL BELANJA</span>
        <span>Rp <?php echo number_format($order['total'], 0, ',', '.'); ?></span>
    </div>

    <div class="payment-summary">
        <div>
            <span>Metode Bayar:</span>
            <span><strong><?php echo htmlspecialchars($metodeBayar); ?></strong></span>
        </div>
        <div>
            <span>Uang Diterima:</span>
            <span>Rp <?php echo number_format($uangBayar, 0, ',', '.'); ?></span>
        </div>
        <div>
            <span>Kembalian:</span>
            <span><strong>Rp <?php echo number_format($kembalian, 0, ',', '.'); ?></strong></span>
        </div>
    </div>

    <?php if(!empty($order['pesan'])): ?>
    <div style="font-size: 12px; margin-bottom: 14px; padding: 9px; border: 1px dashed #cbd5e0; border-radius: 6px;">
        <strong>Catatan:</strong><br>
        <?php echo htmlspecialchars($order['pesan']); ?>
    </div>
    <?php endif; ?>

    <div class="footer">
        <p><?php echo htmlspecialchars($footerToko); ?></p>
    </div>

</div>

<!-- Tombol Aksi Struk Digital (Tidak ikut tercetak/ter-capture) -->
<div class="actions-wrapper no-print">
    <div class="actions">
        <button type="button" onclick="toggleWaBox()" class="btn btn-wa">
            <i class="fab fa-whatsapp"></i> Kirim WhatsApp
        </button>
        <button type="button" onclick="downloadStrukPng()" class="btn btn-png">
            <i class="fas fa-image"></i> Simpan PNG
        </button>
        <button type="button" onclick="window.print()" class="btn btn-secondary">
            <i class="fas fa-file-pdf"></i> Cetak / PDF
        </button>
        <a href="index.php" class="btn">
            <i class="fas fa-plus-circle"></i> Transaksi Baru
        </a>
    </div>

    <div class="wa-box" id="waBox">
        <label for="waPhoneInput">Nomor WhatsApp Pelanggan (opsional, contoh: 081234567890)</label>
        <div class="wa-input-row">
            <input type="tel" id="waPhoneInput" placeholder="Kosongkan untuk pilih kontak di WA">
            <button type="button" onclick="sendWhatsApp()" class="btn btn-wa" style="padding: 9px 14px;">
                <i class="fas fa-paper-plane"></i> Kirim
            </button>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script>
const WA_TEXT = <?php echo json_encode($waText); ?>;
const STRUK_KODE = <?php echo json_encode(preg_replace('/[^a-zA-Z0-9_-]/', '_', $kodeStruk)); ?>;

function toggleWaBox() {
    const box = document.getElementById('waBox');
    if (!box) return;
    const isVisible = box.style.display === 'block';
    box.style.display = isVisible ? 'none' : 'block';
    if (!isVisible) {
        const inp = document.getElementById('waPhoneInput');
        if (inp) inp.focus();
    }
}

function sendWhatsApp() {
    const inp = document.getElementById('waPhoneInput');
    let phone = inp ? inp.value.replace(/[^0-9]/g, '') : '';
    if (phone.startsWith('0')) {
        phone = '62' + phone.substring(1);
    }
    const encoded = encodeURIComponent(WA_TEXT);
    const url = phone ? `https://wa.me/${phone}?text=${encoded}` : `https://wa.me/?text=${encoded}`;
    window.open(url, '_blank');
}

function downloadStrukPng() {
    const target = document.getElementById('strukCapture');
    if (!target || typeof html2canvas !== 'function') {
        alert('Fitur simpan gambar sedang memuat atau tidak tersedia offline. Gunakan Cetak / PDF.');
        return;
    }
    html2canvas(target, { scale: 2, backgroundColor: '#ffffff' }).then(canvas => {
        const link = document.createElement('a');
        link.download = 'Struk_' + STRUK_KODE + '.png';
        link.href = canvas.toDataURL('image/png');
        link.click();
    }).catch(() => {
        alert('Gagal menyimpan gambar struk.');
    });
}
</script>

</body>
</html>
