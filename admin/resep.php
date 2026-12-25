<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';
include '../includes/bom_helper.php';

$currentUser = require_owner($koneksi);
$flashMsg = '';

// Ambil daftar menu
$menus = [];
$qMenu = mysqli_query($koneksi, "SELECT id, nama_menu, kategori, harga, harga_modal, status FROM menu ORDER BY kategori ASC, id ASC");
if ($qMenu) {
    while ($m = mysqli_fetch_assoc($qMenu)) {
        $menus[(int)$m['id']] = $m;
    }
}

$selectedMenuId = intval($_GET['menu_id'] ?? $_POST['menu_id'] ?? 0);
if ($selectedMenuId <= 0 && !empty($menus)) {
    $selectedMenuId = (int) array_key_first($menus);
}

// Handle tambah/update bahan dalam resep
if (isset($_POST['simpan_resep']) && $selectedMenuId > 0) {
    $bahanId = intval($_POST['bahan_id'] ?? 0);
    $jumlahPakai = max(0.01, (float) ($_POST['jumlah_pakai'] ?? 1));
    if ($bahanId > 0) {
        $stmt = mysqli_prepare(
            $koneksi,
            "INSERT INTO resep_menu (menu_id, bahan_id, jumlah_pakai) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE jumlah_pakai = VALUES(jumlah_pakai)"
        );
        mysqli_stmt_bind_param($stmt, 'iid', $selectedMenuId, $bahanId, $jumlahPakai);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        syncMenuAvailabilityFromStock($koneksi);
        $flashMsg = 'Komposisi bahan resep berhasil disimpan.';
    }
}

// Handle hapus item resep
if (isset($_GET['hapus_resep']) && $selectedMenuId > 0) {
    $resepId = intval($_GET['hapus_resep']);
    if ($resepId > 0) {
        $stmtDel = mysqli_prepare($koneksi, "DELETE FROM resep_menu WHERE id = ? AND menu_id = ?");
        mysqli_stmt_bind_param($stmtDel, 'ii', $resepId, $selectedMenuId);
        mysqli_stmt_execute($stmtDel);
        mysqli_stmt_close($stmtDel);
        syncMenuAvailabilityFromStock($koneksi);
        header('Location: resep.php?menu_id=' . $selectedMenuId);
        exit;
    }
}

// Handle Terapkan Total Biaya Resep ke HPP Menu
if (isset($_POST['terapkan_hpp']) && $selectedMenuId > 0) {
    $hppBaru = max(0, intval($_POST['estimasi_hpp'] ?? 0));
    $stmtUpd = mysqli_prepare($koneksi, "UPDATE menu SET harga_modal = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmtUpd, 'ii', $hppBaru, $selectedMenuId);
    mysqli_stmt_execute($stmtUpd);
    mysqli_stmt_close($stmtUpd);
    if (isset($menus[$selectedMenuId])) {
        $menus[$selectedMenuId]['harga_modal'] = $hppBaru;
    }
    $flashMsg = 'HPP (Harga Modal) menu diperbarui menjadi Rp ' . number_format($hppBaru, 0, ',', '.') . '.';
}

// Ambil resep untuk menu terpilih
$resepRows = [];
$estimasiHpp = 0;
if ($selectedMenuId > 0) {
    $stmtR = mysqli_prepare(
        $koneksi,
        "SELECT r.id, r.bahan_id, r.jumlah_pakai, b.nama_bahan, b.satuan, b.stok, b.harga_per_satuan
         FROM resep_menu r
         JOIN bahan_baku b ON b.id = r.bahan_id
         WHERE r.menu_id = ?
         ORDER BY b.nama_bahan ASC"
    );
    mysqli_stmt_bind_param($stmtR, 'i', $selectedMenuId);
    mysqli_stmt_execute($stmtR);
    $resR = mysqli_stmt_get_result($stmtR);
    while ($rr = mysqli_fetch_assoc($resR)) {
        $biaya = (float)$rr['jumlah_pakai'] * (int)$rr['harga_per_satuan'];
        $estimasiHpp += $biaya;
        $rr['biaya'] = $biaya;
        $resepRows[] = $rr;
    }
    mysqli_stmt_close($stmtR);
}
$estimasiHppRounded = (int) round($estimasiHpp);

// Daftar bahan baku untuk dropdown
$allBahan = [];
$qAllB = mysqli_query($koneksi, "SELECT id, nama_bahan, satuan, stok FROM bahan_baku ORDER BY nama_bahan ASC");
if ($qAllB) {
    while ($ab = mysqli_fetch_assoc($qAllB)) $allBahan[] = $ab;
}

// Ringkasan jumlah bahan per menu
$resepCountMap = [];
$qCnt = mysqli_query($koneksi, "SELECT menu_id, COUNT(*) AS cnt FROM resep_menu GROUP BY menu_id");
if ($qCnt) {
    while ($rc = mysqli_fetch_assoc($qCnt)) {
        $resepCountMap[(int)$rc['menu_id']] = (int)$rc['cnt'];
    }
}

$activePage = 'resep';
$selectedMenu = $menus[$selectedMenuId] ?? null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resep & HPP Menu (BOM) - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">
    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-blender" style="color: var(--primary); margin-right: 10px;"></i> Smart Recipe &amp; HPP Menu (BOM)</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Atur takaran bahan baku setiap menu untuk pemotongan stok otomatis dan perhitungan HPP akurat</p>
        </div>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <?php if ($flashMsg !== ''): ?>
        <div style="background: #f0fff4; border: 1px solid #9ae6b4; color: #22543d; padding: 12px 16px; border-radius: 10px; font-weight: 600; margin-bottom: 18px;">
            <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($flashMsg); ?>
        </div>
    <?php endif; ?>

    <!-- Pemilih Menu -->
    <div class="report-toolbar">
        <form method="GET" class="report-filter-form" style="width: 100%; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <label style="font-weight: 700; font-size: 14px;">Pilih Menu:</label>
                <select name="menu_id" onchange="this.form.submit()" style="padding: 9px 14px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 14px; min-width: 280px;">
                    <?php foreach ($menus as $mid => $m): ?>
                        <option value="<?php echo $mid; ?>" <?php echo ($mid === $selectedMenuId) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($m['nama_menu']); ?> (<?php echo $resepCountMap[$mid] ?? 0; ?> bahan)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($selectedMenu): ?>
                <div style="font-size: 13px; color: var(--text-muted);">
                    Harga Jual: <strong style="color: var(--primary);">Rp <?php echo number_format((int)$selectedMenu['harga'], 0, ',', '.'); ?></strong>
                    &nbsp;|&nbsp;
                    HPP Tersimpan: <strong>Rp <?php echo number_format((int)$selectedMenu['harga_modal'], 0, ',', '.'); ?></strong>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <div class="dashboard-grid-2" style="grid-template-columns: 1.5fr 1fr; align-items: start;">
        <!-- Tabel Komposisi Resep -->
        <div class="table-container">
            <h2 style="font-size: 16px; font-weight: 700; margin-bottom: 12px;">
                <i class="fas fa-list-ul" style="color: var(--primary);"></i>
                Komposisi Resep: <?php echo $selectedMenu ? htmlspecialchars($selectedMenu['nama_menu']) : '-'; ?>
            </h2>
            <table>
                <thead>
                    <tr>
                        <th>Bahan Baku</th>
                        <th>Takaran / Porsi</th>
                        <th>Stok Gudang</th>
                        <th style="text-align: right;">Biaya Bahan</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($resepRows) === 0): ?>
                        <tr><td colspan="5" style="text-align: center; padding: 28px; color: var(--text-muted);">Menu ini belum memiliki komposisi bahan resep.</td></tr>
                    <?php else: ?>
                        <?php foreach ($resepRows as $rr): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($rr['nama_bahan']); ?></strong></td>
                                <td>
                                    <span style="background: #edf2f7; padding: 4px 10px; border-radius: 12px; font-weight: 700; font-size: 13px;">
                                        <?php echo rtrim(rtrim(number_format((float)$rr['jumlah_pakai'], 2, '.', ''), '0'), '.'); ?> <?php echo htmlspecialchars($rr['satuan']); ?>
                                    </span>
                                </td>
                                <td><?php echo rtrim(rtrim(number_format((float)$rr['stok'], 2, '.', ''), '0'), '.'); ?> <?php echo htmlspecialchars($rr['satuan']); ?></td>
                                <td style="text-align: right; font-weight: 600;">Rp <?php echo number_format((int)round($rr['biaya']), 0, ',', '.'); ?></td>
                                <td style="text-align: center;">
                                    <a href="resep.php?menu_id=<?php echo $selectedMenuId; ?>&hapus_resep=<?php echo (int)$rr['id']; ?>"
                                       onclick="return confirm('Hapus bahan ini dari resep?')"
                                       style="background: #ffe5e5; color: #e53e3e; padding: 5px 9px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600;">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="background: #f8fafc; font-weight: 800;">
                            <td colspan="3" style="text-align: right;">ESTIMASI TOTAL HPP DARI RESEP</td>
                            <td style="text-align: right; color: var(--primary); font-size: 15px;">Rp <?php echo number_format($estimasiHppRounded, 0, ',', '.'); ?></td>
                            <td></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($selectedMenu && $estimasiHppRounded > 0): ?>
                <form method="POST" style="margin-top: 16px; display: flex; justify-content: flex-end;">
                    <input type="hidden" name="menu_id" value="<?php echo $selectedMenuId; ?>">
                    <input type="hidden" name="estimasi_hpp" value="<?php echo $estimasiHppRounded; ?>">
                    <button type="submit" name="terapkan_hpp" class="btn-filter" style="background: #2b6cb0; padding: 10px 16px;">
                        <i class="fas fa-sync-alt"></i> Terapkan Rp <?php echo number_format($estimasiHppRounded, 0, ',', '.'); ?> ke HPP Menu
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <!-- Form Tambah Bahan ke Resep -->
        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-plus-circle" style="color: var(--primary);"></i> Tambah / Ubah Bahan Resep</h2>
            </div>
            <form method="POST">
                <input type="hidden" name="menu_id" value="<?php echo $selectedMenuId; ?>">
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Pilih Bahan Baku</label>
                    <select name="bahan_id" required style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 10px; background: #f8fafc;">
                        <?php foreach ($allBahan as $ab): ?>
                            <option value="<?php echo (int)$ab['id']; ?>">
                                <?php echo htmlspecialchars($ab['nama_bahan']); ?> (<?php echo htmlspecialchars($ab['satuan']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Jumlah Pemakaian per 1 Porsi Menu</label>
                    <input type="number" name="jumlah_pakai" step="0.5" min="0.5" value="1" required style="padding: 10px 12px;">
                </div>
                <button type="submit" name="simpan_resep" class="btn-checkout" style="padding: 13px; font-size: 14px;">
                    <i class="fas fa-save"></i> Simpan ke Resep
                </button>
            </form>
        </div>
    </div>
</div>

</body>
</html>
