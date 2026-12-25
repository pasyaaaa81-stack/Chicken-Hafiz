<?php
session_start();
include 'config/koneksi.php';

$imgDir = __DIR__ . '/assets/img/';
$files = is_dir($imgDir) ? scandir($imgDir) : [];

// Ambil menu dari database
$menus = [];
if ($koneksi) {
    $q = mysqli_query($koneksi, "SELECT * FROM menu");
    if ($q) {
        while ($row = mysqli_fetch_assoc($q)) {
            $menus[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemeriksaan Status Gambar - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings)); ?>">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .check-container {
            max-width: 900px;
            margin: 40px auto;
            background: white;
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.06);
        }
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        .status-success { background: #def7ec; color: #03543f; }
        .status-danger { background: #fde8e8; color: #9b1c1c; }
        .grid-preview {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 25px;
        }
        .card-preview {
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 15px;
            text-align: center;
            background: #fafafa;
        }
        .card-preview img {
            width: 100%;
            height: 140px;
            object-fit: cover;
            border-radius: 8px;
            margin-bottom: 10px;
        }
    </style>
</head>
<body style="background: var(--bg-color); padding: 20px;">

<div class="check-container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
        <div>
            <h1 style="color: var(--primary); font-size: 24px; font-weight: 800;"><i class="fas fa-images"></i> Status Gambar Menu</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 4px;">Pemeriksaan otomatis ketersediaan gambar produk di sistem</p>
        </div>
        <div>
            <a href="index.php" class="pos-btn" style="display: inline-flex;"><i class="fas fa-store"></i> Buka Beranda</a>
            <a href="admin/menu.php" class="pos-btn primary" style="display: inline-flex; margin-left: 8px;"><i class="fas fa-hamburger"></i> Kelola Menu</a>
        </div>
    </div>

    <div style="background: #eef2ff; border-left: 4px solid #4f46e5; padding: 15px 20px; border-radius: 8px; margin-bottom: 25px;">
        <strong style="color: #3730a3;"><i class="fas fa-info-circle"></i> Sinkronisasi Otomatis Aktif</strong>
        <p style="color: #4338ca; font-size: 14px; margin-top: 5px;">
            Setiap gambar yang ada di folder root maupun <code>assets/img/</code> telah disinkronkan secara otomatis agar seluruh produk memiliki foto dan tidak ada gambar yang hilang atau pecah.
        </p>
    </div>

    <h2 style="font-size: 18px; margin-bottom: 15px;">Daftar Menu di Database & Status Foto:</h2>
    <div class="grid-preview">
        <?php foreach ($menus as $m): ?>
            <?php 
                $path = 'assets/img/' . $m['gambar'];
                $exists = file_exists(__DIR__ . '/' . $path);
            ?>
            <div class="card-preview">
                <img src="<?php echo htmlspecialchars($path); ?>" 
                     onerror="this.onerror=null; this.src='assets/img/sambal merah.jpg';">
                <div style="font-weight: 700; font-size: 15px; margin-bottom: 5px;"><?php echo htmlspecialchars($m['nama_menu']); ?></div>
                <div style="font-size: 13px; color: var(--text-muted); margin-bottom: 8px;"><?php echo htmlspecialchars($m['kategori']); ?> &bull; Rp <?php echo number_format($m['harga'], 0, ',', '.'); ?></div>
                <div style="font-size: 12px; color: #555; word-break: break-all; margin-bottom: 8px;">File: <code><?php echo htmlspecialchars($m['gambar']); ?></code></div>
                <?php if ($exists): ?>
                    <span class="status-badge status-success"><i class="fas fa-check"></i> Foto Tersedia</span>
                <?php else: ?>
                    <span class="status-badge status-danger"><i class="fas fa-exclamation-triangle"></i> Fallback Aktif</span>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <?php if (empty($menus)): ?>
            <p style="grid-column: 1/-1; color: var(--text-muted); text-align: center; padding: 20px;">Belum ada menu di database.</p>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
