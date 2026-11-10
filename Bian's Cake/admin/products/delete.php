<?php
/**
 * Admin - hapus produk (AMAN).
 * Hanya admin, hanya POST, dilindungi token CSRF.
 *
 * - Produk TANPA riwayat pesanan   -> dihapus permanen.
 * - Produk DENGAN riwayat pesanan  -> TIDAK dihapus, hanya dinonaktifkan
 *   (riwayat pesanan lama tetap utuh).
 * - Jika riwayat tidak dapat diperiksa, produk dinonaktifkan (pilihan teraman).
 * File foto tidak ikut dihapus dari folder agar foto asli tidak hilang.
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

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    admin_flash('error', 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
    header($redirect);
    exit;
}

if ($productId === false) {
    admin_flash('error', 'Permintaan tidak valid.');
    header($redirect);
    exit;
}

$deactivate = static function (PDO $pdo, int $id): void {
    $pdo->prepare("UPDATE products SET status = 'inactive' WHERE id = :id")->execute(['id' => $id]);
};

try {
    $stmt = $pdo->prepare('SELECT id, name FROM products WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $productId]);
    $product = $stmt->fetch();

    if (!$product) {
        admin_flash('error', 'Produk tidak ditemukan.');
        header($redirect);
        exit;
    }

    // Cek riwayat pesanan; bila gagal diperiksa, anggap ada riwayat (aman)
    $hasHistory = true;
    try {
        $count = $pdo->prepare('SELECT COUNT(*) FROM order_details WHERE product_id = :id');
        $count->execute(['id' => $productId]);
        $hasHistory = ((int) $count->fetchColumn()) > 0;
    } catch (PDOException $e) {
        error_log('Gagal memeriksa riwayat pesanan produk: ' . $e->getMessage());
    }

    $note = 'Produk "' . $product['name'] . '" memiliki riwayat pesanan (atau riwayatnya tidak dapat diperiksa), sehingga tidak dihapus dan hanya dinonaktifkan.';

    if ($hasHistory) {
        $deactivate($pdo, (int) $productId);
        admin_flash('success', $note);
    } else {
        try {
            $pdo->prepare('DELETE FROM products WHERE id = :id')->execute(['id' => $productId]);
            admin_flash('success', 'Produk "' . $product['name'] . '" berhasil dihapus.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                // Ada relasi yang melindungi data: nonaktifkan saja
                $deactivate($pdo, (int) $productId);
                admin_flash('success', $note);
            } else {
                throw $e;
            }
        }
    }
} catch (PDOException $e) {
    error_log('Gagal menghapus produk: ' . $e->getMessage());
    admin_flash('error', 'Produk gagal dihapus. Silakan coba lagi.');
}

header($redirect);
exit;