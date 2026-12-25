<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';
include 'menu_upload_helper.php';

$currentUser = require_owner($koneksi);
$activePage = 'menu';

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: menu.php');
    exit;
}

$stmtGet = mysqli_prepare($koneksi, "SELECT id, nama_menu, kategori, harga, harga_modal, gambar, status FROM menu WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmtGet, 'i', $id);
mysqli_stmt_execute($stmtGet);
$resGet = mysqli_stmt_get_result($stmtGet);
$menu = mysqli_fetch_assoc($resGet);
mysqli_stmt_close($stmtGet);

if (!$menu) {
    header('Location: menu.php');
    exit;
}

$errorMsg = '';

if (isset($_POST['submit'])) {
    $nama_menu = trim($_POST['nama_menu'] ?? '');
    $kategori = in_array($_POST['kategori'] ?? '', ['Makanan', 'Minuman'], true) ? $_POST['kategori'] : 'Makanan';
    $harga = max(0, intval($_POST['harga'] ?? 0));
    $harga_modal = max(0, intval($_POST['harga_modal'] ?? 0));
    $status = in_array($_POST['status'] ?? '', ['tersedia', 'habis'], true) ? $_POST['status'] : 'tersedia';

    $gambar_nama = $menu['gambar'];
    $uploadError = '';
    if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] !== UPLOAD_ERR_NO_FILE) {
        $uploaded = handle_menu_image_upload($_FILES['gambar'], dirname(__DIR__) . '/assets/img', $uploadError);
        if ($uploaded !== null) {
            $gambar_nama = $uploaded;
        } elseif ($uploadError !== '') {
            $errorMsg = $uploadError;
        }
    }

    if ($nama_menu === '') {
        $errorMsg = 'Nama menu tidak boleh kosong.';
    }

    if ($errorMsg === '') {
        $stmtUpd = mysqli_prepare($koneksi, "UPDATE menu SET nama_menu = ?, kategori = ?, harga = ?, harga_modal = ?, gambar = ?, status = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmtUpd, 'ssiissi', $nama_menu, $kategori, $harga, $harga_modal, $gambar_nama, $status, $id);
        mysqli_stmt_execute($stmtUpd);
        mysqli_stmt_close($stmtUpd);

        header('Location: menu.php');
        exit;
    }

    // Pertahankan input user bila terjadi error validasi
    $menu['nama_menu'] = $nama_menu;
    $menu['kategori'] = $kategori;
    $menu['harga'] = $harga;
    $menu['harga_modal'] = $harga_modal;
    $menu['status'] = $status;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Menu - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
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
        <h1><i class="fas fa-edit"></i> Edit Menu</h1>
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
                <input type="text" name="nama_menu" value="<?php echo htmlspecialchars($menu['nama_menu']); ?>" required>
            </div>
            
            <div class="form-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div>
                    <label>Kategori</label>
                    <select name="kategori" required>
                        <option value="Makanan" <?php echo ($menu['kategori'] === 'Makanan') ? 'selected' : ''; ?>>Makanan</option>
                        <option value="Minuman" <?php echo ($menu['kategori'] === 'Minuman') ? 'selected' : ''; ?>>Minuman</option>
                    </select>
                </div>
                <div>
                    <label>Status Ketersediaan</label>
                    <select name="status" required>
                        <option value="tersedia" <?php echo ($menu['status'] !== 'habis') ? 'selected' : ''; ?>>Tersedia</option>
                        <option value="habis" <?php echo ($menu['status'] === 'habis') ? 'selected' : ''; ?>>Stok Habis</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div>
                    <label>Harga Jual (Rp)</label>
                    <input type="number" name="harga" min="0" value="<?php echo (int) $menu['harga']; ?>" required>
                </div>
                <div>
                    <label>HPP / Harga Modal (Rp)</label>
                    <input type="number" name="harga_modal" min="0" value="<?php echo (int) ($menu['harga_modal'] ?? 0); ?>" required>
                </div>
            </div>
            
            <div class="form-group">
                <label>Gambar Menu (Opsional — biarkan kosong jika tidak ingin mengganti)</label>
                <div style="margin-bottom: 12px; display: flex; align-items: center; gap: 14px; background: #f8fafc; padding: 12px; border-radius: 8px; border: 1px solid var(--border-color);">
                    <?php $fallback = ($menu['kategori'] === 'Minuman') ? '../assets/img/esteh.jpg' : '../assets/img/sambal merah.jpg'; ?>
                    <img id="previewImg" src="../assets/img/<?php echo htmlspecialchars($menu['gambar']); ?>" onerror="this.onerror=null; this.src='<?php echo $fallback; ?>';" style="width: 72px; height: 72px; object-fit: cover; border-radius: 8px;">
                    <div style="font-size: 13px; color: var(--text-muted);">
                        <div><strong>Foto saat ini:</strong> <?php echo htmlspecialchars($menu['gambar']); ?></div>
                        <div id="previewText" style="margin-top: 4px;">Pilih file baru jika ingin memperbarui foto.</div>
                    </div>
                </div>
                <input type="file" name="gambar" accept="image/*" style="padding: 10px; background: white;" onchange="previewGambar(this)">
            </div>
            
            <button type="submit" name="submit" class="btn-simpan">
                <i class="fas fa-save"></i> Simpan Perubahan
            </button>
            <a href="menu.php" class="btn-batal">Batal</a>
        </form>
    </div>

</div>

<script>
function previewGambar(input) {
    var preview = document.getElementById('previewImg');
    var txt = document.getElementById('previewText');
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            preview.src = e.target.result;
            if (txt) txt.innerHTML = '<i class="fas fa-check-circle" style="color: #48bb78;"></i> Foto baru siap diunggah';
        };
        reader.readAsDataURL(input.files[0]);
    }
}
</script>

</body>
</html>
