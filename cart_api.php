<?php
session_start();
include 'config/koneksi.php';
include 'includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (current_user($koneksi) === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Sesi login berakhir. Silakan login kembali.', 'cart_count' => 0, 'total' => 0, 'items' => []]);
    exit;
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

/**
 * Membangun ringkasan keranjang terstruktur untuk response JSON.
 */
function build_cart_payload($success = true, $message = '') {
    $cart = $_SESSION['cart'];
    $cart_counts = array_count_values(array_column($cart, 'id'));
    $distinct_items = [];
    foreach ($cart as $item) {
        if (isset($item['id']) && !isset($distinct_items[$item['id']])) {
            $distinct_items[$item['id']] = $item;
        }
    }

    $items = [];
    $total = 0;
    foreach ($cart_counts as $id => $qty) {
        if (!isset($distinct_items[$id])) {
            continue;
        }
        $row = $distinct_items[$id];
        $harga = (int) $row['harga'];
        $subtotal = $harga * (int) $qty;
        $total += $subtotal;

        $items[] = [
            'id' => (int) $row['id'],
            'nama_menu' => $row['nama_menu'],
            'kategori' => $row['kategori'] ?? 'Makanan',
            'harga' => $harga,
            'gambar' => $row['gambar'] ?? 'sambal merah.jpg',
            'qty' => (int) $qty,
            'subtotal' => $subtotal
        ];
    }

    return [
        'success' => $success,
        'message' => $message,
        'cart_count' => count($cart),
        'total' => $total,
        'items' => $items
    ];
}

$action = $_POST['action'] ?? $_GET['action'] ?? 'get';
$id = intval($_POST['id'] ?? $_GET['id'] ?? 0);

switch ($action) {
    case 'add':
        if ($id <= 0) {
            echo json_encode(build_cart_payload(false, 'ID menu tidak valid.'));
            exit;
        }
        $stmt = mysqli_prepare($koneksi, "SELECT id, nama_menu, kategori, harga, harga_modal, gambar, status FROM menu WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $menu = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if (!$menu) {
            echo json_encode(build_cart_payload(false, 'Menu tidak ditemukan.'));
            exit;
        }
        if (isset($menu['status']) && $menu['status'] === 'habis') {
            echo json_encode(build_cart_payload(false, 'Maaf, stok ' . $menu['nama_menu'] . ' sedang habis.'));
            exit;
        }

        $_SESSION['cart'][] = $menu;
        echo json_encode(build_cart_payload(true, $menu['nama_menu'] . ' ditambahkan ke pesanan.'));
        exit;

    case 'minus':
        if ($id > 0) {
            foreach ($_SESSION['cart'] as $key => $item) {
                if ((int) ($item['id'] ?? 0) === $id) {
                    unset($_SESSION['cart'][$key]);
                    break;
                }
            }
            $_SESSION['cart'] = array_values($_SESSION['cart']);
        }
        echo json_encode(build_cart_payload(true, 'Jumlah pesanan dikurangi.'));
        exit;

    case 'remove':
        if ($id > 0) {
            $_SESSION['cart'] = array_values(array_filter($_SESSION['cart'], function ($item) use ($id) {
                return (int) ($item['id'] ?? 0) !== $id;
            }));
        }
        echo json_encode(build_cart_payload(true, 'Item dihapus dari pesanan.'));
        exit;

    case 'clear':
        $_SESSION['cart'] = [];
        echo json_encode(build_cart_payload(true, 'Keranjang dikosongkan.'));
        exit;

    case 'get':
    default:
        echo json_encode(build_cart_payload(true, ''));
        exit;
}
