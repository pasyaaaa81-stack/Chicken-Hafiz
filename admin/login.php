<?php
session_start();
include '../config/koneksi.php';

// Jika sudah login, arahkan sesuai role
if (isset($_SESSION['admin']) && isset($_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'owner' ? 'dashboard.php' : '../index.php'));
    exit;
}

$loginError = '';

if (isset($_POST['login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = mysqli_prepare($koneksi, "SELECT id, username, password, nama_lengkap, role FROM admin WHERE username = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    $authenticated = false;
    if ($row) {
        $stored = $row['password'];
        if (password_verify($password, $stored)) {
            $authenticated = true;
        } elseif (strlen($stored) === 32 && hash_equals($stored, md5($password))) {
            $authenticated = true;
            // Upgrade otomatis dari MD5 ke password_hash()
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = mysqli_prepare($koneksi, "UPDATE admin SET password = ? WHERE id = ?");
            if ($upd) {
                mysqli_stmt_bind_param($upd, 'si', $newHash, $row['id']);
                mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
            }
        }
    }

    if ($authenticated) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $row['id'];
        $_SESSION['admin'] = $row['username'];
        $_SESSION['nama_lengkap'] = !empty($row['nama_lengkap']) ? $row['nama_lengkap'] : $row['username'];
        $_SESSION['role'] = !empty($row['role']) ? $row['role'] : 'owner';

        if ($_SESSION['role'] === 'owner') {
            header('Location: dashboard.php');
        } else {
            header('Location: ../index.php');
        }
        exit;
    } else {
        $loginError = 'Username atau password salah.';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($storeSettings['nama_toko']); ?> POS - Login</title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        .login-error {
            background: #fff5f5;
            border: 1px solid #feb2b2;
            color: #c53030;
            padding: 11px 14px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .demo-note {
            margin-top: 20px;
            padding: 12px 14px;
            background: #f8fafc;
            border: 1px dashed #cbd5e0;
            border-radius: 10px;
            font-size: 12px;
            color: var(--text-muted);
            line-height: 1.6;
            text-align: center;
        }
        .demo-note strong { color: var(--text-main); }
    </style>
</head>
<body class="login-body">

<div class="login-box">
    <div class="login-header">
        <img src="<?php echo htmlspecialchars(store_logo_path($storeSettings, '../')); ?>" alt="Logo <?php echo htmlspecialchars($storeSettings['nama_toko']); ?>" style="width: 75px; height: 75px; object-fit: contain; margin-bottom: 15px; filter: drop-shadow(0 4px 12px rgba(196,0,0,0.25));" onerror="this.onerror=null; this.src='../assets/img/logo.jpg';">
        <h2><?php echo htmlspecialchars($storeSettings['nama_toko']); ?></h2>
        <p>Masuk sebagai Owner atau Kasir POS</p>
    </div>

    <?php if ($loginError !== ''): ?>
        <div class="login-error">
            <i class="fas fa-exclamation-circle"></i>
            <span><?php echo htmlspecialchars($loginError); ?></span>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="login-form-group">
            <input type="text" name="username" placeholder="Username" required autocomplete="off" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
            <i class="fas fa-user"></i>
        </div>
        
        <div class="login-form-group">
            <input type="password" name="password" placeholder="Password" required>
            <i class="fas fa-lock"></i>
        </div>

        <button type="submit" name="login">
            MASUK <i class="fas fa-sign-in-alt"></i>
        </button>

        <div class="demo-note">
            <div><strong>Akun Default Sistem:</strong></div>
            <div>Owner: <code>admin</code> / <code>admin123</code></div>
            <div>Kasir: <code>kasir</code> / <code>kasir123</code></div>
        </div>
    </form>
</div>

</body>
</html>
