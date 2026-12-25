<?php
/**
 * Mengunggah gambar menu secara aman dengan validasi ekstensi.
 * Mengembalikan nama file baru atau null jika tidak ada file valid yang diunggah.
 */
function handle_menu_image_upload($fileInput, $uploadDir, &$errorMsg = '') {
    if (!isset($fileInput) || $fileInput['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($fileInput['error'] !== UPLOAD_ERR_OK) {
        $errorMsg = 'Gagal mengunggah gambar (kode error: ' . (int)$fileInput['error'] . ').';
        return null;
    }

    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $fileName = basename($fileInput['name']);
    $fileExt  = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if (!in_array($fileExt, $allowedExts, true)) {
        $errorMsg = 'Format gambar harus JPG, JPEG, PNG, WEBP, atau GIF.';
        return null;
    }

    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }

    $cleanBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($fileName, PATHINFO_FILENAME));
    $cleanName = time() . '_' . ($cleanBase !== '' ? $cleanBase : 'menu') . '.' . $fileExt;
    $targetFile = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $cleanName;

    if (move_uploaded_file($fileInput['tmp_name'], $targetFile)) {
        return $cleanName;
    }

    $errorMsg = 'Gagal menyimpan file gambar ke server.';
    return null;
}
