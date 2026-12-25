<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';
include 'menu_upload_helper.php';

$currentUser = require_owner($koneksi);
$activePage = 'menu';

$errorMsg = '';

if (isset($_POST['submit'])) {
    $nama_menu = trim($_POST['nama_menu'] ?? '');
    $kategori = in_array($_POST['kategori'] ?? '', ['Makanan', 'Minuman'], true) ? $_POST['kategori'] : 'Makanan';
    $harga = max(0, intval($_POST['harga'] ?? 0));
    $harga_modal = max(0, intval($_POST['harga_modal'] ?? 0));
    $status = in_array($_POST['status'] ?? '', ['tersedia', 'habis'], true) ? $_POST['status'] : 'tersedia';

    $uploadError = '';
    $gambar_nama = handle_menu_image_upload($_FILES['gambar'] ?? null, dirname(__DIR__) . '/assets/img', $uploadError);

    if ($uploadError !== '') {
        $errorMsg = $uploadError;
    } elseif ($nama_menu === '') {
        $errorMsg = 'Nama menu tidak boleh kosong.';
    } else {
        if (empty($gambar_nama)) {
            $gambar_nama = ($kategori === 'Minuman') ? 'esteh.jpg' : 'sambal merah.jpg';
        }
        if ($harga_modal === 0 && $harga > 0) {
            $harga_modal = (int) round($harga * 0.60, -2);
        }

        $stmt = mysqli_prepare($koneksi, "INSERT INTO menu (nama_menu, kategori, harga, harga_modal, gambar, status) VALUES (?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'ssiiss', $nama_menu, $kategori, $harga, $harga_modal, $gambar_nama, $status);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        header('Location: menu.php');
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Menu - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .form-container {
            background: white;
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            max-width: 600px;
        }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-main); }
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-family: 'Inter', sans-serif;
            font-size: 15px;
            transition: all 0.3s;
            background: #f8fafc;
        }
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            background: white;
            box-shadow: 0 0 0 3px rgba(196, 0, 0, 0.1);
        }
        .btn-simpan {
            background: var(--primary);
            color: white;
            padding: 15px 25px;
            border: none;
            cursor: pointer;
            border-radius: 8px;
            font-weight: 700;
            font-size: 16px;
            width: 100%;
            transition: all 0.3s;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .btn-simpan i { margin-right: 10px; }
        .btn-simpan:hover { background: var(--primary-hover); transform: translateY(-2px); box-shadow: 0 6px 15px rgba(196, 0, 0, 0.3); }
        .btn-batal { display: block; text-align: center; margin-top: 15px; color: var(--text-muted); text-decoration: none; font-weight: 600; }
        .btn-batal:hover { color: var(--primary); }
        .alert-error {
            background: #fff5f5;
            border: 1px solid #feb2b2;
            color: #c53030;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 14px;
            font-weight: 600;
        }
    </style>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">

    <div class="dashboard-header">
        <h1><i class="fas fa-plus-circle"></i> Tambah Menu Baru</h1>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <div class="form-container">
        <?php if ($errorMsg !== ''): ?>
            <div class="alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($errorMsg); ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
                <label>Nama Menu</label>
                <input type="text" name="nama_menu" placeholder="Masukkan nama menu" required>
            </div>
            
            <div class="form-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div>
                    <label>Kategori</label>
                    <select name="kategori" required>
                        <option value="" disabled selected>Pilih Kategori</option>
                        <option value="Makanan">Makanan</option>
                        <option value="Minuman">Minuman</option>
                    </select>
                </div>
                <div>
                    <label>Status Awal</label>
                    <select name="status" required>
                        <option value="tersedia" selected>Tersedia</option>
                        <option value="habis">Stok Habis</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div>
                    <label>Harga Jual (Rp)</label>
                    <input type="number" name="harga" min="0" placeholder="Contoh: 15000" required>
                </div>
                <div>
                    <label>HPP / Harga Modal (Rp)</label>
                    <input type="number" name="harga_modal" min="0" placeholder="Opsional (default 60%)">
                </div>
            </div>
            
            <div class="form-group">
                <label>Gambar Menu (Opsional, format JPG/PNG/WEBP)</label>
                <input type="file" name="gambar" id="gambarInput" accept="image/*" style="padding: 10px; background: white;" onchange="previewGambar(this)">
                <div id="previewBox" style="display: none; margin-top: 15px; text-align: center; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px dashed var(--border-color);">
                    <img id="previewImg" src="" style="max-width: 150px; max-height: 150px; border-radius: 8px; object-fit: cover; box-shadow: 0 4px 10px rgba(0,0,0,0.1);">
                    <p style="font-size: 13px; color: var(--text-muted); margin-top: 8px;"><i class="fas fa-check-circle" style="color: #48bb78;"></i> Gambar siap diupload</p>
                </div>
            </div>
            
            <button type="submit" name="submit" class="btn-simpan">
                <i class="fas fa-save"></i> Simpan Menu
            </button>
            <a href="menu.php" class="btn-batal">Batal</a>
        </form>
    </div>

</div>

<script>
function previewGambar(input) {
    var preview = document.getElementById('previewImg');
    var box = document.getElementById('previewBox');
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            preview.src = e.target.result;
            box.style.display = 'block';
        }
        reader.readAsDataURL(input.files[0]);
    } else {
        box.style.display = 'none';
    }
}
</script>

</body>
</html>
