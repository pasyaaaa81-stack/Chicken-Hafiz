<?php
session_start();
include '../config/koneksi.php';
include '../includes/auth.php';

$currentUser = require_owner($koneksi);
$flashMsg = '';
$flashType = 'success';

// Tambah User Baru
if (isset($_POST['tambah_user'])) {
    $username = trim($_POST['username'] ?? '');
    $nama = trim($_POST['nama_lengkap'] ?? '');
    $role = in_array($_POST['role'] ?? '', ['owner', 'kasir'], true) ? $_POST['role'] : 'kasir';
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $flashMsg = 'Username dan password wajib diisi.';
        $flashType = 'error';
    } else {
        $chk = mysqli_prepare($koneksi, "SELECT id FROM admin WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($chk, 's', $username);
        mysqli_stmt_execute($chk);
        $chkRes = mysqli_stmt_get_result($chk);
        $exists = mysqli_num_rows($chkRes) > 0;
        mysqli_stmt_close($chk);

        if ($exists) {
            $flashMsg = 'Username "' . $username . '" sudah digunakan.';
            $flashType = 'error';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $namaFix = $nama !== '' ? $nama : $username;
            $stmt = mysqli_prepare($koneksi, "INSERT INTO admin (username, password, nama_lengkap, role) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, 'ssss', $username, $hash, $namaFix, $role);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            $flashMsg = 'Akun "' . $username . '" (' . strtoupper($role) . ') berhasil dibuat.';
        }
    }
}

// Reset Password
if (isset($_POST['reset_password'])) {
    $uid = intval($_POST['user_id'] ?? 0);
    $newPass = $_POST['new_password'] ?? '';
    if ($uid > 0 && $newPass !== '') {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($koneksi, "UPDATE admin SET password = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'si', $hash, $uid);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $flashMsg = 'Password pengguna berhasil diperbarui.';
    }
}

// Hapus User (cegah hapus akun sendiri)
if (isset($_GET['hapus'])) {
    $hapusId = intval($_GET['hapus']);
    if ($hapusId > 0) {
        if ($hapusId === (int) $currentUser['id']) {
            $flashMsg = 'Tidak dapat menghapus akun yang sedang digunakan.';
            $flashType = 'error';
        } else {
            $stmtDel = mysqli_prepare($koneksi, "DELETE FROM admin WHERE id = ?");
            mysqli_stmt_bind_param($stmtDel, 'i', $hapusId);
            mysqli_stmt_execute($stmtDel);
            mysqli_stmt_close($stmtDel);
            header('Location: users.php');
            exit;
        }
    }
}

$users = [];
$qUsers = mysqli_query($koneksi, "SELECT id, username, nama_lengkap, role FROM admin ORDER BY role ASC, id ASC");
if ($qUsers) {
    while ($u = mysqli_fetch_assoc($qUsers)) $users[] = $u;
}

$activePage = 'users';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pengguna - <?php echo htmlspecialchars($storeSettings['nama_toko']); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
</head>
<body>

<?php include 'includes/sidebar.php'; ?>

<div class="content">
    <div class="dashboard-header">
        <div>
            <h1><i class="fas fa-users-cog" style="color: var(--primary); margin-right: 10px;"></i> Kelola Pengguna (Owner &amp; Kasir)</h1>
            <p style="color: var(--text-muted); font-size: 14px; margin-top: 5px;">Atur hak akses akun Owner (akses penuh) dan Kasir (hanya akses POS &amp; Shift)</p>
        </div>
        <div class="user-info">
            <i class="fas fa-user-shield"></i>
            <span>Owner: <strong><?php echo htmlspecialchars($currentUser['nama_lengkap']); ?></strong></span>
        </div>
    </div>

    <?php if ($flashMsg !== ''): ?>
        <div style="padding: 12px 16px; border-radius: 10px; font-weight: 600; margin-bottom: 18px; <?php echo $flashType === 'success' ? 'background:#f0fff4;border:1px solid #9ae6b4;color:#22543d;' : 'background:#fff5f5;border:1px solid #feb2b2;color:#c53030;'; ?>">
            <i class="fas <?php echo $flashType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i> <?php echo htmlspecialchars($flashMsg); ?>
        </div>
    <?php endif; ?>

    <div class="dashboard-grid-2" style="grid-template-columns: 1fr 1.6fr; align-items: start;">
        <!-- Form Tambah Akun -->
        <div class="dashboard-panel">
            <div class="panel-header">
                <h2><i class="fas fa-user-plus" style="color: var(--primary);"></i> Tambah Akun Baru</h2>
            </div>
            <form method="POST">
                <div class="form-group" style="margin-bottom: 14px;">
                    <label>Nama Lengkap</label>
                    <input type="text" name="nama_lengkap" placeholder="Contoh: Kasir Shift Sore" required style="padding: 10px 12px;">
                </div>
                <div class="form-group" style="margin-bottom: 14px;">
                    <label>Username</label>
                    <input type="text" name="username" placeholder="Contoh: kasir2" required autocomplete="off" style="padding: 10px 12px;">
                </div>
                <div class="form-group" style="margin-bottom: 14px;">
                    <label>Role Akses</label>
                    <select name="role" required style="width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 10px; background: #f8fafc;">
                        <option value="kasir">Kasir (Akses POS &amp; Shift saja)</option>
                        <option value="owner">Owner (Akses Penuh Admin &amp; Laporan)</option>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Minimal 6 karakter" required style="padding: 10px 12px;">
                </div>
                <button type="submit" name="tambah_user" class="btn-checkout" style="padding: 13px; font-size: 14px;">
                    <i class="fas fa-save"></i> Simpan Akun
                </button>
            </form>
        </div>

        <!-- Daftar Pengguna -->
        <div class="table-container">
            <h2 style="font-size: 16px; font-weight: 700; margin-bottom: 12px;"><i class="fas fa-users" style="color: var(--primary);"></i> Daftar Akun Sistem</h2>
            <table>
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Nama Lengkap</th>
                        <th>Role</th>
                        <th>Reset Password</th>
                        <th style="text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($u['username']); ?></strong></td>
                            <td><?php echo htmlspecialchars($u['nama_lengkap'] ?: $u['username']); ?></td>
                            <td>
                                <?php if ($u['role'] === 'owner'): ?>
                                    <span style="background: #ebf8ff; color: #2b6cb0; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 700;">Owner</span>
                                <?php else: ?>
                                    <span style="background: #c6f6d5; color: #22543d; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 700;">Kasir</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="POST" style="display: flex; gap: 6px; align-items: center;">
                                    <input type="hidden" name="user_id" value="<?php echo (int)$u['id']; ?>">
                                    <input type="password" name="new_password" placeholder="Pass baru" required style="width: 100px; padding: 6px 8px; border: 1px solid #cbd5e0; border-radius: 6px; font-size: 12px;">
                                    <button type="submit" name="reset_password" style="background: #4a5568; color: white; border: none; padding: 6px 10px; border-radius: 6px; font-size: 12px; cursor: pointer;">Ubah</button>
                                </form>
                            </td>
                            <td style="text-align: center;">
                                <?php if ((int)$u['id'] !== (int)$currentUser['id']): ?>
                                    <a href="users.php?hapus=<?php echo (int)$u['id']; ?>" onclick="return confirm('Hapus akun ini?')" style="background: #ffe5e5; color: #e53e3e; padding: 6px 10px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600;">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                <?php else: ?>
                                    <span style="font-size: 11px; color: var(--text-muted);">Aktif</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>
