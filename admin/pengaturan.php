<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';
include 'menu_upload_helper.php';

$currentUser = require_owner($koneksi);
$activePage = 'pengaturan';

$flashMsg = '';
$flashType = 'success';

if (isset($_POST['simpan_pengaturan'])) {
    $namaToko = trim($_POST['nama_toko'] ?? '');
    $slogan = trim($_POST['slogan'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $telepon = trim($_POST['telepon'] ?? '');
    $footerStruk = trim($_POST['footer_struk'] ?? '');

    $logoBaru = $storeSettings['logo'] ?? 'geprek.png';
    $qrisBaru = $storeSettings['qris_image'] ?? '';
    $uploadErr = '';

    if (isset($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $upLogo = handle_menu_image_upload($_FILES['logo'], dirname(__DIR__) . '/assets/img', $uploadErr);
        if ($upLogo !== null) {
            $logoBaru = $upLogo;
        }
    }

    if (isset($_POST['hapus_qris']) && $_POST['hapus_qris'] === '1') {
        $qrisBaru = '';
    } elseif ($uploadErr === '' && isset($_FILES['qris_image']) && $_FILES['qris_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $upQris = handle_menu_image_upload($_FILES['qris_image'], dirname(__DIR__) . '/assets/img', $uploadErr);
        if ($upQris !== null) {
            $qrisBaru = $upQris;
        }
    }

    if ($namaToko === '') {
        $flashMsg = 'Nama toko tidak boleh kosong.';
        $flashType = 'error';
    } elseif ($uploadErr !== '') {
        $flashMsg = $uploadErr;
        $flashType = 'error';
    } else {
        $qrisDbVal = ($qrisBaru !== '') ? $qrisBaru : null;
        $stmt = mysqli_prepare(
            $koneksi,
            "UPDATE store_settings SET nama_toko = ?, slogan = ?, alamat = ?, telepon = ?, logo = ?, qris_image = ?, footer_struk = ? WHERE id = 1"
        );
        mysqli_stmt_bind_param($stmt, 'sssssss', $namaToko, $slogan, $alamat, $telepon, $logoBaru, $qrisDbVal, $footerStruk);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $storeSettings = get_store_settings($koneksi, true);
        $flashMsg = 'Pengaturan toko & branding berhasil disimpan.';
    }
}

$logoSrc = store_logo_path($storeSettings, '../');
$qrisFile = !empty($storeSettings['qris_image']) ? '../assets/img/' . $storeSettings['qris_image'] : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Toko - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars($logoSrc); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .settings-grid {
            display: grid;
            grid-template-columns: 1.35fr 1fr;
            gap: 24px;
            align-items: start;
        }
        @media (max-width: 960px) {
            .settings-grid { grid-template-columns: 1fr; }
        }
        .preview-receipt {
            background: #ffffff;
            border: 1px dashed #cbd5e0;
            border-radius: 12px;
            padding: 22px 18px;
            font-family: 'Courier New', monospace;
            text-align: center;
            max-width: 340px;
            margin: 0 auto;
        }
        .preview-receipt img {
            width: 64px;
            height: 64px;
            object-fit: contain;
            margin: 0 auto 8px;
            display: block;
        }
        .preview-receipt h4 {
            font-size: 19px;
            font-weight: 800;
            margin-bottom: 4px;
        }
        .preview-receipt p {
            font-size: 12px;
            color: #4a5568;
            margin-bottom: 3px;
        }
        .preview-divider {
            border-top: 1px dashed #4a5568;
            margin: 12px 0;
        }
    </style>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">
    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-sliders-h" style="color: var(--primary); margin-right: 10px;"></i> Pengaturan Toko &amp; Branding</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Kelola nama usaha, logo, slogan, alamat, QRIS pembayaran, dan catatan kaki Struk Digital</p>
        </div>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <?php if ($flashMsg !== ''): ?>
        <div style="padding: 12px 16px; border-radius: 10px; font-weight: 600; margin-bottom: 18px; <?php echo $flashType === 'success' ? 'background:#f0fff4;border:1px solid #9ae6b4;color:#22543d;' : 'background:#fff5f5;border:1px solid #feb2b2;color:#c53030;'; ?>">
            <i class="fas <?php echo $flashType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
            <?php echo htmlspecialchars($flashMsg); ?>
        </div>
    <?php endif; ?>

    <div class="settings-grid">
        <!-- Form Pengaturan -->
        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-store" style="color: var(--primary);"></i> Identitas Usaha &amp; Struk</h2>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="inputNamaToko">Nama Toko / Usaha</label>
                    <input type="text" name="nama_toko" id="inputNamaToko" value="<?php echo htmlspecialchars($storeSettings['nama_toko']); ?>" required oninput="syncPreview()">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="inputSlogan">Slogan / Tagline</label>
                    <input type="text" name="slogan" id="inputSlogan" value="<?php echo htmlspecialchars($storeSettings['slogan']); ?>" oninput="syncPreview()">
                </div>

                <div class="form-group" style="display: grid; grid-template-columns: 1.4fr 1fr; gap: 14px; margin-bottom: 15px;">
                    <div>
                        <label for="inputAlamat">Alamat Toko</label>
                        <input type="text" name="alamat" id="inputAlamat" value="<?php echo htmlspecialchars($storeSettings['alamat']); ?>" oninput="syncPreview()">
                    </div>
                    <div>
                        <label for="inputTelepon">No. Telepon / WhatsApp</label>
                        <input type="text" name="telepon" id="inputTelepon" value="<?php echo htmlspecialchars($storeSettings['telepon']); ?>" oninput="syncPreview()">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="inputFooter">Teks Footer Struk Digital</label>
                    <input type="text" name="footer_struk" id="inputFooter" value="<?php echo htmlspecialchars($storeSettings['footer_struk']); ?>" oninput="syncPreview()">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Logo Toko (Opsional — JPG/PNG/WEBP)</label>
                    <input type="file" name="logo" accept="image/*" style="padding: 10px; background: white;" onchange="previewFile(this, 'prevLogo')">
                    <div style="font-size: 12px; color: var(--text-muted); margin-top: 5px;">Logo aktif: <code><?php echo htmlspecialchars($storeSettings['logo']); ?></code></div>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Gambar QRIS Pembayaran (Opsional — tampil saat kasir memilih metode QRIS)</label>
                    <input type="file" name="qris_image" accept="image/*" style="padding: 10px; background: white;" onchange="previewFile(this, 'prevQris')">
                    <?php if ($qrisFile !== ''): ?>
                        <div style="margin-top: 8px; display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="hapus_qris" id="hapusQris" value="1" style="width: auto;">
                            <label for="hapusQris" style="margin: 0; font-size: 12.5px; color: #c53030; cursor: pointer;">Hapus gambar QRIS saat ini</label>
                        </div>
                    <?php endif; ?>
                </div>

                <button type="submit" name="simpan_pengaturan" class="btn-checkout" style="padding: 14px; font-size: 15px;">
                    <i class="fas fa-save"></i> Simpan Pengaturan Toko
                </button>
            </form>
        </div>

        <!-- Live Preview Struk & QRIS -->
        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-eye" style="color: var(--primary);"></i> Pratinjau Struk Digital</h2>
                <span class="panel-badge">Live Preview</span>
            </div>

            <div class="preview-receipt">
                <img id="prevLogo" src="<?php echo htmlspecialchars($logoSrc); ?>" onerror="this.onerror=null; this.src='../assets/img/logo.jpg';" alt="Preview Logo">
                <h4 id="prevNama"><?php echo htmlspecialchars($storeSettings['nama_toko']); ?></h4>
                <p id="prevSlogan"><?php echo htmlspecialchars($storeSettings['slogan']); ?></p>
                <p id="prevAlamat"><?php echo htmlspecialchars($storeSettings['alamat']); ?></p>
                <p id="prevTelepon">Telp/WA: <?php echo htmlspecialchars($storeSettings['telepon']); ?></p>

                <div class="preview-divider"></div>
                <p style="font-size: 11px; color: #718096;">[ Rincian Pesanan &amp; Pembayaran ]</p>
                <div class="preview-divider"></div>

                <p id="prevFooter" style="font-weight: 700;"><?php echo htmlspecialchars($storeSettings['footer_struk']); ?></p>
            </div>

            <div style="margin-top: 22px; text-align: center;">
                <h3 style="font-size: 14px; font-weight: 700; margin-bottom: 10px; color: var(--text-main);">Pratinjau QRIS Kasir</h3>
                <?php if ($qrisFile !== ''): ?>
                    <img id="prevQris" src="<?php echo htmlspecialchars($qrisFile); ?>" alt="QRIS Toko" style="max-width: 190px; max-height: 190px; border-radius: 10px; border: 1px solid var(--border-color); padding: 6px; background: white;">
                <?php else: ?>
                    <img id="prevQris" src="" alt="QRIS Toko" style="display: none; max-width: 190px; max-height: 190px; border-radius: 10px; border: 1px solid var(--border-color); padding: 6px; background: white; margin: 0 auto;">
                    <p id="prevQrisEmpty" style="font-size: 12.5px; color: var(--text-muted); background: #f8fafc; padding: 14px; border-radius: 8px; border: 1px dashed var(--border-color);">
                        Belum ada gambar QRIS diunggah.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function syncPreview() {
    const nama = document.getElementById('inputNamaToko').value.trim() || 'CHICKEN HAFIZ';
    const slogan = document.getElementById('inputSlogan').value.trim();
    const alamat = document.getElementById('inputAlamat').value.trim();
    const telp = document.getElementById('inputTelepon').value.trim();
    const footer = document.getElementById('inputFooter').value.trim();

    document.getElementById('prevNama').textContent = nama;
    document.getElementById('prevSlogan').textContent = slogan;
    document.getElementById('prevAlamat').textContent = alamat;
    document.getElementById('prevTelepon').textContent = telp ? ('Telp/WA: ' + telp) : '';
    document.getElementById('prevFooter').textContent = footer;
}

function previewFile(input, targetImgId) {
    const img = document.getElementById(targetImgId);
    const emptyMsg = document.getElementById('prevQrisEmpty');
    if (input.files && input.files[0] && img) {
        const reader = new FileReader();
        reader.onload = function(e) {
            img.src = e.target.result;
            img.style.display = 'block';
            if (targetImgId === 'prevQris' && emptyMsg) {
                emptyMsg.style.display = 'none';
            }
        };
        reader.readAsDataURL(input.files[0]);
    }
}
</script>

</body>
</html>
