<?php
/**
 * Admin - aktifkan / nonaktifkan produk (mengatur ketersediaan).
 * Hanya admin, hanya POST, dilindungi token CSRF.
 * Produk nonaktif tetap tampil di katalog tetapi tidak dapat dibeli.
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$q         = admin_clean_query($_POST['q'] ?? '');
$category  = admin_clean_category($_POST['kategori'] ?? '');
$redirect  = 'Location: ' . admin_list_url($q, $category);
$productId = is_string($_POST['product_id'] ?? null)
    ? filter_var($_POST['product_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$action    = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    admin_flash('error', 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
    header($redirect);
    exit;
}

if ($productId === false || !in_array($action, ['activate', 'deactivate'], true)) {
    admin_flash('error', 'Permintaan tidak valid.');
    header($redirect);
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT id, name FROM products WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $productId]);
    $product = $stmt->fetch();

    if (!$product) {
        admin_flash('error', 'Produk tidak ditemukan.');
    } else {
        $newStatus = $action === 'activate' ? 'active' : 'inactive';
        $update    = $pdo->prepare('UPDATE products SET status = :status WHERE id = :id');
        $update->execute(['status' => $newStatus, 'id' => $productId]);

        admin_flash('success', 'Produk "' . $product['name'] . '" ' . ($newStatus === 'active' ? 'diaktifkan (tersedia)' : 'dinonaktifkan (tidak dapat dibeli)') . '.');
    }
} catch (PDOException $e) {
    error_log('Gagal mengubah status produk: ' . $e->getMessage());
    admin_flash('error', 'Status produk gagal diubah. Silakan coba lagi.');
}

header($redirect);
exit;