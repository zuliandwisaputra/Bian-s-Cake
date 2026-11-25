<?php
/**
 * Simpan pilihan langkah checkout (hanya POST + CSRF, hanya customer login):
 *   step=date      tanggal ambil/antar (Birthday Cake): salah satu dari pilihan hari ini
 *   step=delivery  diantar / ambil sendiri + data penerima
 * Disimpan di session (draft), bukan di database. Pesanan baru dibuat di pay_create.php.
 * Selesai -> kembali ke checkout.php di langkah berikutnya.
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/cart.php';
require_once __DIR__ . '/../includes/order_guard.php';
require_once __DIR__ . '/../includes/product_code.php';
require_once __DIR__ . '/../includes/checkout_data.php';
require_once __DIR__ . '/../includes/quota.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// ---------- Konteks pesanan (produk atau keranjang) ----------
$fromCart = (($_POST['from'] ?? '') === 'cart');
$productId = false;
$productKey = '';
$qty = 1;
if (!$fromCart) {
    // Produk dikirim sebagai kode acak (kolom "kue"), bukan ID angka
    try {
        $found = product_find($pdo, $_POST['kue'] ?? null, 'id, name');
    } catch (PDOException $e) {
        error_log('Gagal memuat produk saat menyimpan langkah pemesanan: ' . $e->getMessage());
        $found = null;
    }
    $rawQty = $_POST['qty'] ?? null;
    $parsed = is_string($rawQty) ? filter_var($rawQty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => ORDER_MAX_QTY]]) : false;
    $qty    = $parsed !== false ? $parsed : 1;
    if (!$found) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Produk tidak valid.'];
        header('Location: index.php');
        exit;
    }
    $productId  = (int) $found['id'];
    $productKey = product_key($found);
}

$base = $fromCart ? 'checkout.php?from=cart' : 'checkout.php?' . http_build_query(['kue' => $productKey, 'qty' => (int) $qty]);
$goto = static function (?int $step = null) use ($base): void {
    header('Location: ' . $base . ($step !== null ? '&step=' . $step : '') . '#langkah');
    exit;
};

// ---------- Penjagaan akses: login wajib, admin ditolak ----------
order_guard($fromCart ? ['mode' => 'cart'] : ['mode' => 'product', 'product_id' => (int) $productId, 'key' => $productKey, 'qty' => $qty]);

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    $_SESSION['co_errors'] = ['pay' => 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.'];
    $goto();
}

$step = (string) ($_POST['step'] ?? '');

if ($step === 'date') {
    $date = (string) ($_POST['date'] ?? '');
    if (!isset(co_date_choices()[$date])) {
        $_SESSION['co_errors'] = ['date' => 'Pilih salah satu tanggal yang tersedia.'];
        $goto(1);
    }

    // Tulisan di kue (opsional), hanya untuk birthday cake di pesanan ini
    try {
        $co = co_order_lines($pdo, $fromCart ? ['mode' => 'cart'] : ['mode' => 'product', 'product_id' => (int) $productId, 'qty' => $qty]);
    } catch (PDOException $e) {
        error_log('Gagal memuat pesanan saat menyimpan tulisan kue: ' . $e->getMessage());
        $co = ['lines' => []];
    }
    // Kuota birthday cake pada tanggal itu
    try {
        $q = quota_status($pdo, [$date], quota_need($co['lines']))[$date] ?? null;
    } catch (PDOException $e) {
        error_log('Gagal memeriksa kuota tanggal: ' . $e->getMessage());
        $q = null;
    }
    if ($q !== null && !$q['fits']) {
        $_SESSION['co_errors'] = ['date' => $q['closed']
            ? 'Toko tidak menerima birthday cake pada tanggal itu. Pilih tanggal lain.'
            : 'Kuota tanggal itu sudah penuh. Pilih tanggal lain.'];
        $goto(1);
    }

    [$messages, $msgError] = co_clean_messages($_POST['messages'] ?? null, co_birthday_ids($co['lines']));
    if ($msgError !== '') {
        $_SESSION['co_errors'] = ['messages' => $msgError];
        $goto(1);
    }

    co_draft_set(['date' => $date, 'messages' => $messages]);
    $goto(2);
}

if ($step === 'delivery') {
    [$clean, $errors] = co_validate_delivery($_POST, shipping_rates($pdo));
    if ($errors) {
        $_SESSION['co_errors'] = $errors;
        $_SESSION['co_old']    = $clean;   // isian sebelumnya (sudah dibersihkan) agar tidak hilang
        $goto(2);
    }
    co_draft_set($clean);
    $goto(3);
}

$goto();
