<?php
/**
 * "Bayar Sekarang": membuat PESANAN lalu meminta pembayaran ke Midtrans.
 * Hanya POST + CSRF, hanya customer login. Semua dibaca ulang dari server:
 *   - produk, harga, status  : database (bukan dari browser)
 *   - tanggal & pengiriman   : draft di session, divalidasi ulang di sini
 *   - ongkos kirim           : tabel shipping_rates (includes/shipping.php), ikut dikirim ke Midtrans
 * Urutan: validasi -> minta snap token ke Midtrans -> simpan orders + order_details + payments
 * dalam SATU transaksi -> halaman pembayaran. Jika Midtrans gagal, tidak ada pesanan yang dibuat.
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/cart.php';
require_once __DIR__ . '/../includes/order_guard.php';
require_once __DIR__ . '/../includes/product_code.php';
require_once __DIR__ . '/../includes/checkout_data.php';
require_once __DIR__ . '/../includes/midtrans.php';
require_once __DIR__ . '/../includes/quota.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$fromCart  = (($_POST['from'] ?? '') === 'cart');
$productId  = false;
$productKey = '';
$qty        = 1;
if (!$fromCart) {
    // Produk dikirim sebagai kode acak (kolom "kue"), bukan ID angka
    try {
        $found = product_find($pdo, $_POST['kue'] ?? null, 'id, name');
    } catch (PDOException $e) {
        error_log('Gagal memuat produk saat membuat pesanan: ' . $e->getMessage());
        $found = null;
    }
    $rawQty    = $_POST['qty'] ?? null;
    $parsed    = is_string($rawQty) ? filter_var($rawQty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => ORDER_MAX_QTY]]) : false;
    $qty       = $parsed !== false ? $parsed : 1;
    if (!$found) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Produk tidak valid.'];
        header('Location: index.php');
        exit;
    }
    $productId  = (int) $found['id'];
    $productKey = product_key($found);
}
$source = $fromCart ? ['mode' => 'cart'] : ['mode' => 'product', 'product_id' => (int) $productId, 'key' => $productKey, 'qty' => $qty];
$base   = $fromCart ? 'checkout.php?from=cart' : 'checkout.php?' . http_build_query(['kue' => $productKey, 'qty' => (int) $qty]);

order_guard($source);

/** Kembali ke langkah checkout dengan pesan galat. */
$back = static function (string $message, ?int $step = 3) use ($base): void {
    $_SESSION['co_errors'] = ['pay' => $message];
    header('Location: ' . $base . ($step !== null ? '&step=' . $step : '') . '#langkah');
    exit;
};

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    $back('Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
}

try {
    if (!co_schema_ready($pdo)) {
        $back('Pemesanan belum dapat diproses (pengaturan toko belum lengkap). Silakan hubungi toko.');
    }
    if (!midtrans_ready()) {
        $back('Pembayaran online belum dapat digunakan saat ini. Silakan hubungi toko.');
    }

    $co = co_order_lines($pdo, $source);
    if ($co['empty']) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Pesanan kosong.'];
        header('Location: ' . ($fromCart ? 'cart.php' : 'index.php'));
        exit;
    }
    if ($co['has_unavailable']) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => $co['short']
            ? 'Stok tidak cukup: ' . implode(', ', $co['short']) . '. Kurangi jumlahnya lalu pesan lagi.'
            : 'Ada produk yang tidak tersedia atau stoknya habis. Periksa kembali pesananmu.'];
        header('Location: ' . ($fromCart ? 'cart.php' : 'index.php'));
        exit;
    }
    if ($co['total'] < 1) {
        $back('Total pesanan tidak valid.', null);
    }

    // ----- Draft: tanggal (jika ada Birthday Cake) dan pengiriman -----
    $date = null;
    if ($co['needs_date']) {
        $date = co_draft_date();
        if ($date === null) {
            $_SESSION['co_errors'] = ['date' => 'Tanggal perlu dipilih ulang karena sudah berganti hari.'];
            header('Location: ' . $base . '&step=1#langkah');
            exit;
        }
    }
    $draft = co_draft();
    $rates = shipping_rates($pdo);
    [$clean, $errors] = co_validate_delivery($draft, $rates);
    if ($errors) {
        $_SESSION['co_errors'] = $errors;
        header('Location: ' . $base . '&step=2#langkah');
        exit;
    }
    // Ongkir dihitung ulang dari tabel tarif saat ini (bukan dari browser)
    $shipFee    = (int) shipping_fee($rates, $clean['method'], $clean['district']);
    $grandTotal = (int) $co['total'] + $shipFee;

    // ----- Batas pesanan menunggu pembayaran (cegah pesanan menumpuk) -----
    $userId = (int) $_SESSION['user_id'];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = :u AND status = 'pending_payment' AND date > (NOW() - INTERVAL 1 HOUR)");
    $stmt->execute(['u' => $userId]);
    if ((int) $stmt->fetchColumn() >= CO_MAX_PENDING) {
        $back('Terlalu banyak pesanan yang belum dibayar. Selesaikan pembayaran sebelumnya atau tunggu beberapa saat.');
    }

    $stmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $userId]);
    $user = $stmt->fetch();
    if (!$user) {
        $back('Akun tidak ditemukan. Silakan login ulang.');
    }

    // ----- Kuota birthday cake: dikunci per tanggal sampai pesanan tersimpan -----
    // (kunci MySQL otomatis lepas bila skrip berhenti lebih awal)
    $quotaLock = null;
    if ($date !== null) {
        $quotaLock = quota_lock($pdo, $date);
        $q = quota_status($pdo, [$date], quota_need($co['lines']))[$date] ?? null;
        if ($q !== null && !$q['fits']) {
            quota_unlock($pdo, $quotaLock);
            co_draft_set(['date' => null]);
            $_SESSION['co_errors'] = ['date' => 'Maaf, kuota tanggal ' . co_format_date($date) . ' baru saja penuh. Pilih tanggal lain.'];
            header('Location: ' . $base . '&step=1#langkah');
            exit;
        }
    }

    // ----- Minta snap token ke Midtrans -----
    $gatewayId = 'BC-' . date('ymdHis') . '-' . bin2hex(random_bytes(4));
    $items = [];
    foreach ($co['lines'] as $line) {
        $items[] = ['id' => 'P' . $line['id'], 'price' => (int) $line['unit'], 'quantity' => (int) $line['qty'],
                    'name' => mb_substr((string) $line['name'], 0, 50)];
    }
    if ($shipFee > 0) {
        $items[] = ['id' => 'ONGKIR', 'price' => $shipFee, 'quantity' => 1, 'name' => mb_substr('Ongkos kirim Kec. ' . $clean['district'], 0, 50)];
    }
    $snap = midtrans_create_snap([
        'order_id'     => $gatewayId,
        'gross_amount' => $grandTotal,
        'items'        => $items,
        'customer'     => [
            'first_name' => mb_substr($clean['name'], 0, 50),
            'email'      => (string) $user['email'],
            'phone'      => $clean['phone'],
        ],
    ]);
    if (!$snap['ok']) {
        $back('Pembayaran belum dapat dibuat. Silakan coba lagi beberapa saat lagi.');
    }

    // ----- Simpan pesanan (satu transaksi) -----
    $pdo->beginTransaction();
    try {
        $pdo->prepare(
            'INSERT INTO orders (user_id, total, shipping_fee, status, delivery_method, scheduled_date, recipient_name, contact_phone,
                                 delivery_district, delivery_village, delivery_rt, delivery_rw, delivery_address, order_note)
             VALUES (:u, :total, :ship, \'pending_payment\', :dm, :sd, :rn, :cp, :dd, :dv, :rt, :rw, :da, :note)'
        )->execute([
            'u' => $userId, 'total' => $grandTotal, 'ship' => $shipFee, 'dm' => $clean['method'], 'sd' => $date,
            'rn' => $clean['name'], 'cp' => $clean['phone'],
            'dd' => $clean['method'] === 'delivery' ? $clean['district'] : null,
            'dv' => $clean['method'] === 'delivery' ? $clean['village'] : null,
            'rt' => $clean['method'] === 'delivery' ? $clean['rt'] : null,
            'rw' => $clean['method'] === 'delivery' ? $clean['rw'] : null,
            'da' => $clean['method'] === 'delivery' ? $clean['address'] : null,
            'note' => $clean['note'] !== '' ? $clean['note'] : null,
        ]);
        $orderId = (int) $pdo->lastInsertId();

        // Tulisan di kue dari draft, hanya untuk birthday cake yang ada di pesanan ini
        $messages = co_draft_messages();
        $ins = $pdo->prepare('INSERT INTO order_details (order_id, product_id, quantity, price, cake_message) VALUES (:o, :p, :q, :pr, :msg)');
        foreach ($co['lines'] as $line) {
            $msg = ($line['category'] === 'birthday_cake') ? co_clean_text($messages[(int) $line['id']] ?? '', CO_MESSAGE_MAX) : '';
            $ins->execute(['o' => $orderId, 'p' => $line['id'], 'q' => $line['qty'], 'pr' => $line['unit'], 'msg' => $msg !== '' ? $msg : null]);
        }

        $pdo->prepare(
            "INSERT INTO payments (order_id, method, status, gateway_order_id, snap_token)
             VALUES (:o, 'MIDTRANS', 'pending', :g, :t)"
        )->execute(['o' => $orderId, 'g' => $gatewayId, 't' => $snap['token']]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        quota_unlock($pdo, $quotaLock);
        throw $e;
    }
    quota_unlock($pdo, $quotaLock);

    // Pesanan sudah tercatat: bersihkan draft, dan dari keranjang hapus HANYA produk yang dipesan
    // (produk yang tidak dicentang tetap di keranjang)
    co_draft_clear();
    if ($fromCart) {
        foreach ($co['lines'] as $line) {
            cart_remove((int) $line['id']);
        }
        cart_save($pdo);
    }

    header('Location: payment.php?order=' . $orderId . '&pay=1');
    exit;
} catch (Throwable $e) {
    error_log('Gagal membuat pesanan: ' . $e->getMessage());
    if (function_exists('midtrans_log')) {
        midtrans_log('Gagal membuat pesanan: ' . $e->getMessage());
    }
    $back('Pesanan belum dapat dibuat karena kesalahan pada server. Silakan coba lagi.');
}
