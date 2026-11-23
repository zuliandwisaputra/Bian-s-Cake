<?php
/**
 * Ubah isi keranjang: tambah (+) / kurangi (-) jumlah, hapus satu produk, kosongkan,
 * atau centang produk yang ingin dipesan (pick: satu produk, pick_all: semua produk).
 * Centang dikirim sebagai picked=1; kotak yang tidak dicentang tidak mengirim apa pun.
 * Hanya POST dengan token CSRF; akun admin tidak dapat menggunakan keranjang.
 * Jumlah dibatasi 1..CART_MAX_QTY; produk nonaktif tidak bisa ditambah jumlahnya.
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/cart.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cart.php');
    exit;
}

$action    = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$productId = is_string($_POST['product_id'] ?? null)
    ? filter_var($_POST['product_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

$flash  = ['type' => 'error', 'message' => 'Permintaan tidak valid.'];
$picked = ($_POST['picked'] ?? '') === '1';

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    $flash = ['type' => 'error', 'message' => 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.'];
} elseif (($_SESSION['role'] ?? '') === 'admin') {
    $flash = ['type' => 'error', 'message' => 'Akun admin tidak dapat menggunakan keranjang.'];
} elseif ($action === 'clear') {
    cart_clear();
    $flash = ['type' => 'success', 'message' => 'Keranjang dikosongkan.'];
} elseif ($action === 'pick_all') {
    cart_select_all($picked);
    $flash = null;   // centang tidak perlu pesan; ringkasan langsung berubah
} elseif ($productId !== false && in_array($action, ['increase', 'decrease', 'remove', 'pick'], true)) {
    $cart = cart_items();

    if (!isset($cart[$productId])) {
        $flash = ['type' => 'error', 'message' => 'Produk tidak ada di keranjang.'];
    } elseif ($action === 'pick') {
        cart_select($productId, $picked);
        $flash = null;
    } elseif ($action === 'remove') {
        cart_remove($productId);
        $flash = ['type' => 'success', 'message' => 'Produk dihapus dari keranjang.'];
    } elseif ($action === 'decrease') {
        if ($cart[$productId] <= 1) {
            $flash = ['type' => 'error', 'message' => 'Jumlah minimal 1. Gunakan tombol Hapus untuk menghapus produk.'];
        } else {
            cart_set_quantity($productId, $cart[$productId] - 1);
            $flash = ['type' => 'success', 'message' => 'Jumlah diperbarui.'];
        }
    } else { // increase
        try {
            $stmt = $pdo->prepare('SELECT status' . stock_select($pdo) . ' FROM products WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $productId]);
            $product = $stmt->fetch() ?: ['status' => ''];

            if (!stock_can_buy($product)) {
                $flash = ['type' => 'error', 'message' => ($product['status'] === 'active' ? 'Stok produk ini habis.' : 'Produk ini tidak tersedia.') . ' Hapus dari keranjang.'];
            } elseif ($cart[$productId] >= stock_max_qty($product, CART_MAX_QTY)) {
                $stock = stock_of($product);
                $flash = ['type' => 'error', 'message' => $stock !== null && $stock < CART_MAX_QTY
                    ? 'Stok produk ini tinggal ' . $stock . '.'
                    : 'Jumlah maksimal per produk adalah ' . CART_MAX_QTY . '.'];
            } else {
                cart_set_quantity($productId, $cart[$productId] + 1);
                $flash = ['type' => 'success', 'message' => 'Jumlah diperbarui.'];
            }
        } catch (PDOException $e) {
            error_log('Gagal memperbarui keranjang: ' . $e->getMessage());
            $flash = ['type' => 'error', 'message' => 'Terjadi kesalahan. Silakan coba lagi.'];
        }
    }
}

cart_save($pdo);   // customer login: simpan juga ke database
if ($flash !== null) {
    $_SESSION['flash'] = $flash;
}
header('Location: cart.php');
exit;