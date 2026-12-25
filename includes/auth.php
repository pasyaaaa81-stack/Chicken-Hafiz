<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Mengembalikan data user yang sedang login, atau null jika belum login.
 * Melakukan hidrasi otomatis apabila session lama hanya memiliki $_SESSION['admin'].
 */
if (!function_exists('current_user')) {
    function current_user($koneksi = null) {
        if (!isset($_SESSION['admin']) || empty($_SESSION['admin'])) {
            return null;
        }

        if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
            if ($koneksi) {
                $uname = $_SESSION['admin'];
                $stmt = mysqli_prepare($koneksi, "SELECT id, username, nama_lengkap, role FROM admin WHERE username = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 's', $uname);
                    mysqli_stmt_execute($stmt);
                    $res = mysqli_stmt_get_result($stmt);
                    $row = mysqli_fetch_assoc($res);
                    mysqli_stmt_close($stmt);
                    if ($row) {
                        $_SESSION['user_id'] = (int) $row['id'];
                        $_SESSION['nama_lengkap'] = !empty($row['nama_lengkap']) ? $row['nama_lengkap'] : $row['username'];
                        $_SESSION['role'] = !empty($row['role']) ? $row['role'] : 'owner';
                    }
                }
            }
        }

        return [
            'id' => (int) ($_SESSION['user_id'] ?? 1),
            'username' => $_SESSION['admin'],
            'nama_lengkap' => $_SESSION['nama_lengkap'] ?? $_SESSION['admin'],
            'role' => $_SESSION['role'] ?? 'owner',
        ];
    }
}

if (!function_exists('require_login')) {
    function require_login($koneksi = null, $loginUrl = 'admin/login.php') {
        $user = current_user($koneksi);
        if ($user === null) {
            header('Location: ' . $loginUrl);
            exit;
        }
        return $user;
    }
}

if (!function_exists('require_owner')) {
    function require_owner($koneksi = null, $loginUrl = 'login.php', $fallbackUrl = '../index.php') {
        $user = require_login($koneksi, $loginUrl);
        if ($user['role'] !== 'owner') {
            header('Location: ' . $fallbackUrl);
            exit;
        }
        return $user;
    }
}

if (!function_exists('get_active_shift')) {
    function get_active_shift($koneksi, $userId) {
        if (!$koneksi || $userId <= 0) return null;
        $stmt = mysqli_prepare($koneksi, "SELECT * FROM shifts WHERE user_id = ? AND status = 'buka' ORDER BY id DESC LIMIT 1");
        if (!$stmt) return null;
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $shift = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        return $shift ?: null;
    }
}
