<?php
/**
 * Tambah produk ke keranjang (dari ikon cart di katalog dan halaman detail produk).
 * - Tamu boleh mengisi keranjang (session); login baru diminta saat checkout.
 * - Hanya POST dengan token CSRF yang sah.
 * - Akun admin tidak dapat menggunakan keranjang.
 * - Produk harus ada, berstatus 'active', dan stoknya cukup (includes/stock.php).
 * - Produk dikirim sebagai KODE ACAK (kolom "kue"), bukan ID angka (includes/product_code.php).
 * Keranjang disimpan di session (includes/cart.php). Setelah itu pengguna dikembalikan
 * ke halaman asal (katalog atau detail produk) dengan pesan konfirmasi.
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/cart.php';
require_once __DIR__ . '/../includes/product_code.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$returnTo = (($_POST['return'] ?? '') === 'detail') ? 'detail' : 'catalog';
$rawKey   = $_POST['kue'] ?? null;
$product  = null;

$q = $_POST['q'] ?? '';
$q = is_string($q) ? mb_substr(trim($q), 0, 100) : '';

$category = '';
$flash    = ['type' => 'error', 'message' => 'Produk tidak ditemukan.'];

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    $flash = ['type' => 'error', 'message' => 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.'];
} elseif (($_SESSION['role'] ?? '') === 'admin') {
    $flash = ['type' => 'error', 'message' => 'Akun admin tidak dapat menggunakan keranjang.'];
} elseif (is_string($rawKey) && $rawKey !== '') {
    try {
        $product = product_find($pdo, $rawKey, 'id, name, status, category' . stock_select($pdo));

        if ($product) {
            $category = $product['category'];

            $inCart = (int) (cart_items()[(int) $product['id']] ?? 0);
            if (!stock_can_buy($product)) {
                $flash = ['type' => 'error', 'message' => $product['name'] . ($product['status'] === 'active' ? ' sedang habis.' : ' sedang tidak tersedia.')];
            } elseif ($inCart + 1 > stock_max_qty($product, CART_MAX_QTY)) {
                $stock = stock_of($product);
                $flash = [
                    'type'    => 'error',
                    'message' => $stock !== null && $stock < CART_MAX_QTY
                        ? 'Stok ' . $product['name'] . ' tinggal ' . $stock . ', dan semuanya sudah ada di keranjangmu.'
                        : 'Jumlah maksimal per produk adalah ' . CART_MAX_QTY . '.',
                    'link'    => ['url' => 'cart.php', 'label' => 'Lihat Keranjang'],
                ];
            } else {
                cart_add((int) $product['id'], 1);
                $flash = [
                    'type'    => 'success',
                    'message' => $product['name'] . ' ditambahkan ke keranjang (total ' . cart_count() . ' barang).',
                    'link'    => ['url' => 'cart.php', 'label' => 'Lihat Keranjang'],
                ];
            }
        }
    } catch (PDOException $e) {
        error_log('Gagal menambah ke keranjang: ' . $e->getMessage());
        $flash = ['type' => 'error', 'message' => 'Terjadi kesalahan. Silakan coba lagi.'];
    }
}

cart_save($pdo);   // customer login: simpan juga ke database
$_SESSION['flash'] = $flash;

if ($returnTo === 'detail' && !$product && is_string($rawKey) && $rawKey !== '') {
    try {
        $product = product_find($pdo, $rawKey, 'id, name');   // mis. sesi habis: tetap kembali ke kue yang sama
    } catch (PDOException $e) {
        $product = null;
    }
}
if ($returnTo === 'detail' && $product) {
    header('Location: ' . product_url($product));
    exit;
}

$query = array_filter(['kategori' => $category, 'q' => $q], static fn($v) => $v !== '');
header('Location: index.php' . ($query ? '?' . http_build_query($query) : '') . '#menu');
exit;