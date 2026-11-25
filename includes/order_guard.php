<?php
/**
 * Penjaga alur PEMESANAN (Beli Sekarang / checkout) dan "niat pesan" sebelum login.
 *
 * "Niat pesan" disimpan di SESSION, bukan di URL. Alamat tujuan setelah login selalu
 * dibangun server dari angka yang sudah divalidasi, sehingga tidak ada open redirect
 * dan harga tidak pernah dipercaya dari pengguna.
 *   ['mode' => 'product', 'product_id' => int, 'key' => kode produk di alamat, 'qty' => int, 'at' => waktu]
 *   ['mode' => 'cart', 'at' => waktu]
 * Berlaku 30 menit. Dibersihkan setelah login berhasil atau saat logout (session dihancurkan).
 *
 * Membutuhkan session yang sudah berjalan.
 */

const ORDER_INTENT_TTL = 1800;   // detik (30 menit)
const ORDER_MAX_QTY    = 99;

/** Pesan untuk pengunjung yang belum login (ditampilkan di halaman login dan daftar). */
function order_login_notice(): string
{
    return 'Silakan masuk atau buat akun terlebih dahulu sebelum memesan.';
}

/** Simpan niat pesan (dibersihkan dan dibatasi). Input tidak valid diabaikan. */
function order_intent_set(array $intent): void
{
    $mode = $intent['mode'] ?? '';

    if ($mode === 'product') {
        $productId = (int) ($intent['product_id'] ?? 0);
        $key       = (string) ($intent['key'] ?? '');
        if ($productId < 1 || !order_intent_key_ok($key)) {
            return;
        }
        $clean = [
            'mode'       => 'product',
            'product_id' => $productId,
            'key'        => $key,
            'qty'        => max(1, min(ORDER_MAX_QTY, (int) ($intent['qty'] ?? 1))),
        ];
    } elseif ($mode === 'cart') {
        $clean = ['mode' => 'cart'];
    } else {
        return;
    }

    $clean['at'] = time();
    $_SESSION['order_intent'] = $clean;
}

/** Niat pesan yang masih berlaku dan valid, atau null. */
function order_intent_get(): ?array
{
    $intent = $_SESSION['order_intent'] ?? null;
    if (!is_array($intent) || !isset($intent['at']) || !is_int($intent['at'])) {
        return null;
    }
    if (time() - $intent['at'] > ORDER_INTENT_TTL || $intent['at'] > time() + 60) {
        unset($_SESSION['order_intent']);
        return null;
    }

    if (($intent['mode'] ?? '') === 'cart') {
        return ['mode' => 'cart', 'at' => $intent['at']];
    }

    if (($intent['mode'] ?? '') === 'product'
        && is_int($intent['product_id'] ?? null) && $intent['product_id'] >= 1
        && is_string($intent['key'] ?? null) && order_intent_key_ok($intent['key'])
        && is_int($intent['qty'] ?? null) && $intent['qty'] >= 1 && $intent['qty'] <= ORDER_MAX_QTY) {
        return $intent;
    }

    unset($_SESSION['order_intent']);
    return null;
}

function order_intent_clear(): void
{
    unset($_SESSION['order_intent']);
}

/** Penanda produk di alamat (kode acak, mis. "hello-kitty-pinky-k7q2xm9a") berbentuk wajar? */
function order_intent_key_ok(string $key): bool
{
    return preg_match('/^[a-z0-9-]{1,100}$/', $key) === 1;
}

/** Alamat halaman pemesanan (relatif terhadap folder customer/), dibangun dari data yang sudah divalidasi. */
function order_intent_path(array $intent): string
{
    if (($intent['mode'] ?? '') === 'product') {
        return 'checkout.php?' . http_build_query(['kue' => (string) $intent['key'], 'qty' => (int) $intent['qty']]);
    }

    return 'checkout.php?from=cart';
}

/**
 * Pemeriksaan WAJIB di setiap halaman/aksi pemesanan (panggil setelah parameter divalidasi).
 *  - Admin  : ditolak, kembali ke katalog dengan pesan.
 *  - Tamu   : niat pesan disimpan, lalu diarahkan ke halaman login.
 *  - Customer: lolos (fungsi kembali).
 * Path relatif terhadap folder customer/.
 */
function order_guard(array $intent): void
{
    $role = $_SESSION['role'] ?? '';

    if ($role === 'admin') {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Akun admin tidak dapat melakukan pemesanan.'];
        header('Location: index.php');
        exit;
    }

    if (empty($_SESSION['user_id']) || $role !== 'customer') {
        order_intent_set($intent);
        header('Location: ../auth/login.php');
        exit;
    }
}
