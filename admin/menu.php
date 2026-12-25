<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

$currentUser = require_owner($koneksi);
$activePage = 'menu';

$data = mysqli_query($koneksi,"SELECT * FROM menu ORDER BY id ASC");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Menu - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .table-container {
            background: white;
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            overflow-x: auto;
            position: relative;
        }
        /* Watermark logo di latar belakang tabel menu */
        .table-container::before {
            content: "";
            position: absolute;
            top: 55%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 360px;
            height: 360px;
            max-width: 80%;
            max-height: 80%;
            background-image: url('../assets/img/geprek.png');
            background-repeat: no-repeat;
            background-position: center;
            background-size: contain;
            opacity: 0.05;
            pointer-events: none;
            z-index: 0;
        }
        .table-container > * {
            position: relative;
            z-index: 1;
        }
        
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 20px;
        }
        
        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }
        
        th {
            background-color: #f8fafc;
            color: var(--text-muted);
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        th:first-child { border-top-left-radius: 10px; border-bottom-left-radius: 10px; }
        th:last-child { border-top-right-radius: 10px; border-bottom-right-radius: 10px; }
        
        td {
            font-size: 15px;
            color: var(--text-main);
            vertical-align: middle;
        }
        
        tr:last-child td { border-bottom: none; }
        
        tr:hover td {
            background-color: #f8fafc;
        }
        
        .badge {
            background: #e2e8f0;
            color: #4a5568;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        
        .price {
            font-weight: 700;
            color: var(--primary);
        }
        
        .btn-tambah {
            background: var(--primary);
            color: white;
            padding: 12px 20px;
            text-decoration: none;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            font-weight: 600;
            transition: all 0.3s;
            box-shadow: 0 4px 10px rgba(196, 0, 0, 0.2);
        }
        
        .btn-tambah i { margin-right: 8px; }
        .btn-tambah:hover { background: var(--primary-hover); transform: translateY(-2px); box-shadow: 0 6px 15px rgba(196, 0, 0, 0.3); }
        
        .btn-hapus {
            background: #ffe5e5;
            color: #e53e3e;
            padding: 8px 12px;
            text-decoration: none;
            border-radius: 6px;
            font-weight: 600;
            font-size: 13px;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
        }
        .btn-hapus i { margin-right: 5px; }
        .btn-hapus:hover { background: #e53e3e; color: white; }
    </style>
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">

    <div class="dashboard-header">
        <h1><i class="fas fa-hamburger"></i> Kelola Menu</h1>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <div class="table-container">
        
        <div style="margin-bottom: 20px; display: flex; gap: 10px; flex-wrap: wrap;">
            <a href="tambah_menu.php" class="btn-tambah">
                <i class="fas fa-plus"></i> Tambah Menu Baru
            </a>
            <a href="resep.php" class="btn-tambah" style="background: #2b6cb0;">
                <i class="fas fa-blender"></i> Atur Resep &amp; HPP (BOM)
            </a>
            <a href="../cek_gambar.php" class="btn-tambah" style="background: #4a5568;">
                <i class="fas fa-images"></i> Cek Status Gambar
            </a>
        </div>

        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Gambar</th>
                    <th>Nama Menu</th>
                    <th>Kategori</th>
                    <th>Harga Jual</th>
                    <th>HPP (Modal)</th>
                    <th>Margin</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $no=1; 
                while($d = mysqli_fetch_array($data)){ 
                    $isHabis = (isset($d['status']) && $d['status'] === 'habis');
                    $hargaJual = (int) $d['harga'];
                    $hppModal = (int) ($d['harga_modal'] ?? 0);
                    $margin = $hargaJual - $hppModal;
                ?>
                <tr>
                    <td><span class="badge"><?php echo $no++; ?></span></td>
                    <td>
                        <?php 
                        $fotoMenu = htmlspecialchars($d['gambar']);
                        $defaultFoto = ($d['kategori'] == 'Minuman') ? '../assets/img/esteh.jpg' : '../assets/img/sambal merah.jpg';
                        ?>
                        <img src="../assets/img/<?php echo $fotoMenu; ?>" 
                             onerror="this.onerror=null; this.src='<?php echo $defaultFoto; ?>';" 
                             alt="<?php echo htmlspecialchars($d['nama_menu']); ?>"
                             style="width: 60px; height: 60px; object-fit: cover; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); <?php echo $isHabis ? 'filter: grayscale(85%); opacity: 0.65;' : ''; ?>">
                    </td>
                    <td><strong><?php echo htmlspecialchars($d['nama_menu']); ?></strong></td>
                    <td>
                        <span class="badge" style="background: <?php echo $d['kategori'] == 'Makanan' ? '#eebfbf' : '#bfeebb'; ?>; color: #2d3748;">
                            <?php echo htmlspecialchars($d['kategori']); ?>
                        </span>
                    </td>
                    <td class="price">Rp <?php echo number_format($hargaJual, 0, ',', '.'); ?></td>
                    <td style="color: var(--text-muted); font-weight: 600;">Rp <?php echo number_format($hppModal, 0, ',', '.'); ?></td>
                    <td style="color: <?php echo $margin >= 0 ? '#276749' : '#c53030'; ?>; font-weight: 700;">
                        Rp <?php echo number_format($margin, 0, ',', '.'); ?>
                    </td>
                    <td>
                        <a href="toggle_status_menu.php?id=<?php echo (int)$d['id']; ?>" title="Klik untuk ubah status" style="text-decoration: none;">
                            <?php if ($isHabis): ?>
                                <span class="badge" style="background: #fed7d7; color: #c53030; cursor: pointer;">
                                    <i class="fas fa-ban"></i> Habis
                                </span>
                            <?php else: ?>
                                <span class="badge" style="background: #c6f6d5; color: #22543d; cursor: pointer;">
                                    <i class="fas fa-check-circle"></i> Tersedia
                                </span>
                            <?php endif; ?>
                        </a>
                    </td>
                    <td style="white-space: nowrap;">
                        <a href="edit_menu.php?id=<?php echo (int)$d['id']; ?>" class="btn-hapus" style="background: #ebf8ff; color: #2b6cb0; margin-right: 5px;">
                            <i class="fas fa-edit"></i> Edit
                        </a>
                        <a href="hapus_menu.php?id=<?php echo (int)$d['id']; ?>" class="btn-hapus" onclick="return confirm('Apakah Anda yakin ingin menghapus menu ini?')">
                            <i class="fas fa-trash"></i> Hapus
                        </a>
                    </td>
                </tr>
                <?php } ?>
                
                <?php if(mysqli_num_rows($data) == 0): ?>
                <tr>
                    <td colspan="9" style="text-align: center; padding: 30px; color: #a0aec0;">
                        <i class="fas fa-utensils" style="font-size: 40px; margin-bottom: 15px; display: block;"></i>
                        Belum ada data menu.
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

</body>
</html>
