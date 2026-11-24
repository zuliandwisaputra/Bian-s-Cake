<?php
/**
 * Gerbang "Bayar" dari halaman keranjang (BUKAN checkout itu sendiri).
 *
 *  - Admin                -> ditolak (admin tidak memakai checkout customer)
 *  - Keranjang kosong     -> kembali ke keranjang dengan pesan
 *  - Tidak ada yang dicentang -> kembali ke keranjang dengan pesan
 *  - Produk dicentang melebihi stok -> kembali ke keranjang dengan pesan
 * Hanya produk yang dicentang yang dipesan; sisanya tetap di keranjang.
 *  - Belum login (tamu)   -> diarahkan ke halaman login (isi keranjang tetap tersimpan)
 *  - Customer login       -> diarahkan ke checkout.php?from=cart (halaman pemesanan)
 * Hanya POST dengan token CSRF.
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/cart.php';
require_once __DIR__ . '/../includes/order_guard.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cart.php');
    exit;
}

$back = static function (string $message): void {
    $_SESSION['flash'] = ['type' => 'error', 'message' => $message];
    header('Location: cart.php');
    exit;
};

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    $back('Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
}

if (($_SESSION['role'] ?? '') === 'admin') {
    $back('Akun admin tidak dapat melakukan checkout.');
}

try {
    $data = cart_lines($pdo);
} catch (PDOException $e) {
    error_log('Gagal memeriksa keranjang saat checkout: ' . $e->getMessage());
    $back('Terjadi kesalahan. Silakan coba lagi.');
}

if (empty($data['lines'])) {
    $back('Keranjang masih kosong.');
}

if ($data['selected_count'] === 0) {
    $back('Centang minimal satu produk yang ingin dipesan.');
}

if ($data['has_unavailable']) {
    $back('Jumlah produk yang dicentang melebihi stok. Kurangi jumlahnya atau hapus centangnya.');
}

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    // Tamu: simpan niat checkout, lalu minta login (isi keranjang tetap tersimpan)
    order_intent_set(['mode' => 'cart']);
    header('Location: ../auth/login.php');
    exit;
}

header('Location: checkout.php?from=cart');
exit;
