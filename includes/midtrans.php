<?php
/**
 * Integrasi Midtrans (Snap) TANPA library tambahan: memakai cURL bawaan PHP.
 * Pengaturan: config/midtrans.php.
 *
 * Alur:
 *   1. midtrans_create_snap()   server meminta "snap token" ke Midtrans (butuh Server Key)
 *   2. browser membuka popup pembayaran dengan token itu (butuh Client Key, lihat assets/js/payment.js)
 *   3. status pembayaran diperbarui lewat TIGA jalur yang memakai fungsi yang sama:
 *        - customer/midtrans_notify.php : notifikasi otomatis dari Midtrans (perlu alamat publik)
 *        - customer/payment.php         : cek status langsung ke Midtrans (jalan di localhost)
 *        - midtrans_sync_pending()      : cek pesanan yang masih menunggu dari beranda, "Pesanan Saya",
 *                                         dan halaman admin (untuk hosting yang memblokir notifikasi,
 *                                         mis. InfinityFree; dibatasi beberapa pesanan per 1-2 menit)
 *      Semuanya memakai midtrans_fetch_status() lalu midtrans_apply_status():
 *      status SELALU diambil dari Midtrans (bukan dari kiriman browser), dan jumlah dibayar
 *      dicocokkan dengan total pesanan.
 * Kegagalan dicatat ke storage/midtrans.log.php (tidak pernah berisi Server Key).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/stock.php';

if (!function_exists('midtrans_config')) {
    function midtrans_config(): array
    {
        static $cfg = null;
        if ($cfg === null) {
            $file = __DIR__ . '/../config/midtrans.php';
            $cfg  = is_file($file) ? (array) require $file : [];
            $cfg += ['server_key' => '', 'client_key' => '', 'is_production' => false, 'expiry_hours' => 24,
                     'ca_bundle' => '', 'snap_base' => '', 'api_base' => ''];
        }
        return $cfg;
    }
}

/** Kunci sudah diisi? */
function midtrans_ready(): bool
{
    $c = midtrans_config();
    return trim((string) $c['server_key']) !== '' && trim((string) $c['client_key']) !== '';
}

function midtrans_snap_base(): string
{
    $c = midtrans_config();
    if (trim((string) $c['snap_base']) !== '') {
        return rtrim((string) $c['snap_base'], '/');
    }
    return $c['is_production'] ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
}

function midtrans_api_base(): string
{
    $c = midtrans_config();
    if (trim((string) $c['api_base']) !== '') {
        return rtrim((string) $c['api_base'], '/');
    }
    return $c['is_production'] ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
}

/** Alamat snap.js untuk popup pembayaran. */
function midtrans_snap_js_url(): string
{
    return midtrans_snap_base() . '/snap/snap.js';
}

function midtrans_log(string $message): void
{
    error_log('Midtrans: ' . $message);
    $dir = __DIR__ . '/../storage';
    if (is_dir($dir)) {
        $file   = $dir . '/midtrans.log.php';
        $header = is_file($file) ? '' : "<?php http_response_code(404); exit; ?>\n";
        @file_put_contents($file, $header . '==== ' . date('Y-m-d H:i:s') . " ====\n" . $message . "\n\n", FILE_APPEND | LOCK_EX);
    }
}

/**
 * Panggilan HTTP ke Midtrans. Mengembalikan ['code' => int, 'data' => array|null, 'error' => string].
 * code 0 = gagal tersambung.
 */
function midtrans_request(string $method, string $url, ?array $body = null, int $timeout = 25): array
{
    $c = midtrans_config();
    if (!function_exists('curl_init')) {
        return ['code' => 0, 'data' => null, 'error' => 'Ekstensi PHP cURL belum aktif (aktifkan extension=curl di php.ini).'];
    }

    $ch = curl_init($url);
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(10, max(1, $timeout)),
        CURLOPT_TIMEOUT        => max(1, $timeout),
        CURLOPT_USERPWD        => trim((string) $c['server_key']) . ':',
        CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Content-Type: application/json'],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    if (trim((string) $c['ca_bundle']) !== '') {
        $opts[CURLOPT_CAINFO] = (string) $c['ca_bundle'];
    }
    curl_setopt_array($ch, $opts);

    $raw  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['code' => 0, 'data' => null, 'error' => 'Tidak dapat tersambung ke Midtrans: ' . $err];
    }
    $data = json_decode((string) $raw, true);

    return ['code' => $code, 'data' => is_array($data) ? $data : null, 'error' => ''];
}

/**
 * Minta snap token. $params: order_id, gross_amount (int rupiah), items [[id,name,price,quantity]],
 * customer [first_name,email,phone].
 * @return array{ok: bool, token: string, error: string}
 */
function midtrans_create_snap(array $params): array
{
    if (!midtrans_ready()) {
        return ['ok' => false, 'token' => '', 'error' => 'Kunci Midtrans belum diisi di config/midtrans.php.'];
    }
    $c = midtrans_config();

    $payload = [
        'transaction_details' => ['order_id' => $params['order_id'], 'gross_amount' => (int) $params['gross_amount']],
        'item_details'        => $params['items'],
        'customer_details'    => $params['customer'],
        'expiry'              => ['unit' => 'hours', 'duration' => max(1, (int) $c['expiry_hours'])],
    ];

    $res = midtrans_request('POST', midtrans_snap_base() . '/snap/v1/transactions', $payload);
    if ($res['code'] >= 200 && $res['code'] < 300 && !empty($res['data']['token']) && is_string($res['data']['token'])) {
        return ['ok' => true, 'token' => $res['data']['token'], 'error' => ''];
    }

    $detail = $res['error'] !== '' ? $res['error']
        : 'HTTP ' . $res['code'] . ' ' . json_encode($res['data']['error_messages'] ?? ($res['data'] ?? ''), JSON_UNESCAPED_UNICODE);
    midtrans_log('Gagal membuat snap token untuk ' . $params['order_id'] . ': ' . $detail);

    return ['ok' => false, 'token' => '', 'error' => $detail];
}

/**
 * Ambil status transaksi dari Midtrans.
 * @return array{ok: bool, found: bool, data: array|null, error: string}
 *   found=false berarti Midtrans belum punya transaksi itu (pelanggan belum memilih metode bayar).
 */
function midtrans_fetch_status(string $gatewayOrderId, int $timeout = 25): array
{
    if (!midtrans_ready()) {
        return ['ok' => false, 'found' => false, 'data' => null, 'error' => 'Kunci Midtrans belum diisi.'];
    }

    $res = midtrans_request('GET', midtrans_api_base() . '/v2/' . rawurlencode($gatewayOrderId) . '/status', null, $timeout);
    if ($res['code'] === 0) {
        midtrans_log('Cek status ' . $gatewayOrderId . ' gagal: ' . $res['error']);
        return ['ok' => false, 'found' => false, 'data' => null, 'error' => $res['error']];
    }
    $data = $res['data'];

    // Midtrans membalas HTTP 200 dengan status_code 404 di dalam isi jika transaksi belum ada
    $inner = (string) ($data['status_code'] ?? '');
    if ($res['code'] === 404 || $inner === '404') {
        return ['ok' => true, 'found' => false, 'data' => null, 'error' => ''];
    }
    if ($res['code'] === 401 || $inner === '401') {
        midtrans_log('Server Key ditolak Midtrans (401). Periksa config/midtrans.php dan mode sandbox/produksi.');
        return ['ok' => false, 'found' => false, 'data' => null, 'error' => 'Server Key ditolak (401).'];
    }
    if ($res['code'] === 403 || $inner === '403') {
        midtrans_log('Server Key tidak punya izin (403) untuk cek status. Di dashboard Midtrans beri izin Core API = Read dan Snap Checkout = Write.');
        return ['ok' => false, 'found' => false, 'data' => null, 'error' => 'Server Key tidak punya izin (403).'];
    }
    if ($res['code'] < 200 || $res['code'] >= 300 || !is_array($data) || !isset($data['transaction_status'])) {
        midtrans_log('Cek status ' . $gatewayOrderId . ' balasan tak terduga: HTTP ' . $res['code']);
        return ['ok' => false, 'found' => false, 'data' => null, 'error' => 'Balasan Midtrans tidak dikenali (HTTP ' . $res['code'] . ').'];
    }

    return ['ok' => true, 'found' => true, 'data' => $data, 'error' => ''];
}

/** Tanda tangan notifikasi Midtrans benar? SHA512(order_id + status_code + gross_amount + ServerKey). */
function midtrans_signature_valid(array $n): bool
{
    foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $k) {
        if (!isset($n[$k]) || !is_string($n[$k]) || $n[$k] === '') {
            return false;
        }
    }
    $expected = hash('sha512', $n['order_id'] . $n['status_code'] . $n['gross_amount'] . trim((string) midtrans_config()['server_key']));
    return hash_equals($expected, strtolower($n['signature_key']));
}

/**
 * Terjemahkan status Midtrans menjadi status di database kita.
 * @return array{order: string|null, payment: string|null}  null = abaikan (mis. refund)
 */
function midtrans_map_status(string $transactionStatus, string $fraudStatus = ''): array
{
    switch ($transactionStatus) {
        case 'settlement':
            return ['order' => 'paid', 'payment' => 'accepted'];
        case 'capture':   // kartu kredit
            return $fraudStatus === 'challenge'
                ? ['order' => 'waiting_verification', 'payment' => 'waiting_verification']
                : ['order' => 'paid', 'payment' => 'accepted'];
        case 'pending':
            return ['order' => 'pending_payment', 'payment' => 'pending'];
        case 'deny':
        case 'failure':
            return ['order' => 'payment_rejected', 'payment' => 'rejected'];
        case 'cancel':
        case 'expire':
            return ['order' => 'cancelled', 'payment' => 'rejected'];
        default:      // refund, partial_refund, chargeback, dll: tidak mengubah pesanan
            return ['order' => null, 'payment' => null];
    }
}

/**
 * Terapkan status dari Midtrans ke pesanan. Atomik (transaksi + kunci baris).
 *   - Pesanan yang sudah 'paid' tidak pernah diubah lagi.
 *   - Status lain hanya berubah dari 'pending_payment' / 'waiting_verification',
 *     kecuali pembayaran berhasil: selalu dihormati (uang sudah masuk), mis. pesanan
 *     yang sempat dibatalkan admin tetapi tetap dibayar pelanggan.
 *   - Jumlah dibayar harus sama dengan total pesanan.
 *   - Saat pesanan menjadi Dibayar, stok produk dikurangi (includes/stock.php).
 * @return array{ok: bool, order_id: int, status: string, note: string}
 */
function midtrans_apply_status(PDO $pdo, string $gatewayOrderId, array $status): array
{
    $fail = static fn(string $note, int $oid = 0, string $st = ''): array => ['ok' => false, 'order_id' => $oid, 'status' => $st, 'note' => $note];

    $ts    = (string) ($status['transaction_status'] ?? '');
    $map   = midtrans_map_status($ts, (string) ($status['fraud_status'] ?? ''));
    $type  = mb_substr((string) ($status['payment_type'] ?? ''), 0, 40);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT p.id AS payment_id, p.status AS payment_status, o.id AS order_id, o.status AS order_status, o.total
               FROM payments p JOIN orders o ON o.id = p.order_id
              WHERE p.gateway_order_id = :g LIMIT 1 FOR UPDATE'
        );
        $stmt->execute(['g' => $gatewayOrderId]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return $fail('Pesanan tidak ditemukan untuk ' . $gatewayOrderId);
        }

        $orderId = (int) $row['order_id'];

        // Jumlah harus cocok dengan total pesanan (Midtrans mengirim mis. "310000.00")
        $paid = isset($status['gross_amount']) ? (int) round((float) $status['gross_amount']) : -1;
        if ($paid !== (int) round((float) $row['total'])) {
            $pdo->rollBack();
            midtrans_log("Jumlah tidak cocok untuk pesanan #$orderId: Midtrans=$paid, pesanan=" . $row['total'] . ' (diabaikan)');
            return $fail('Jumlah pembayaran tidak sama dengan total pesanan.', $orderId, (string) $row['order_status']);
        }

        $current = (string) $row['order_status'];

        // Simpan jenis & status mentah dari Midtrans (informasi untuk admin).
        // Pesanan yang sudah lunas tidak ditimpa oleh kabar susulan non-sukses (mis. expire).
        if ($current !== 'paid' || $map['order'] === 'paid') {
            $pdo->prepare('UPDATE payments SET payment_type = :t, gateway_status = :s WHERE id = :id')
                ->execute(['t' => $type !== '' ? $type : null, 's' => mb_substr($ts, 0, 30), 'id' => $row['payment_id']]);
        }
        if ($map['order'] === null || $current === 'paid') {
            $pdo->commit();
            return ['ok' => true, 'order_id' => $orderId, 'status' => $current, 'note' => 'tidak ada perubahan'];
        }

        $allowed = $map['order'] === 'paid' || in_array($current, ['pending_payment', 'waiting_verification'], true);
        if (!$allowed || $current === $map['order']) {
            if ($allowed) {   // status sama: pastikan status pembayaran ikut sinkron
                $pdo->prepare('UPDATE payments SET status = :s WHERE id = :id')->execute(['s' => $map['payment'], 'id' => $row['payment_id']]);
            }
            $pdo->commit();
            return ['ok' => true, 'order_id' => $orderId, 'status' => $current, 'note' => 'tidak ada perubahan'];
        }

        $pdo->prepare('UPDATE payments SET status = :s WHERE id = :id')->execute(['s' => $map['payment'], 'id' => $row['payment_id']]);
        $setPaidAt = ($map['order'] === 'paid' && orders_has_tracking($pdo)) ? ', paid_at = COALESCE(paid_at, NOW())' : '';
        $pdo->prepare('UPDATE orders SET status = :s' . $setPaidAt . ' WHERE id = :id')->execute(['s' => $map['order'], 'id' => $orderId]);
        if ($map['order'] === 'paid') {
            // Status Dibayar hanya dicapai sekali (pesanan lunas tidak diubah lagi), jadi stok terpotong sekali
            stock_deduct_for_order($pdo, $orderId);
        }
        $pdo->commit();

        if ($current === 'cancelled' && $map['order'] === 'paid') {
            midtrans_log("Pesanan #$orderId sempat dibatalkan tetapi pelanggan membayar; status diubah menjadi Dibayar.");
        }

        return ['ok' => true, 'order_id' => $orderId, 'status' => $map['order'], 'note' => 'diperbarui'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        midtrans_log('Gagal menerapkan status ' . $gatewayOrderId . ': ' . $e->getMessage());
        return $fail('Terjadi kesalahan saat menyimpan status.');
    }
}

/** Ambil status dari Midtrans lalu terapkan. Dipakai halaman pembayaran, notifikasi, dan midtrans_sync_pending(). */
function midtrans_sync_order(PDO $pdo, string $gatewayOrderId, int $timeout = 25): array
{
    $res = midtrans_fetch_status($gatewayOrderId, $timeout);
    if (!$res['ok']) {
        return ['ok' => false, 'order_id' => 0, 'status' => '', 'note' => $res['error']];
    }
    if (!$res['found']) {
        return ['ok' => true, 'order_id' => 0, 'status' => 'pending_payment', 'note' => 'belum ada transaksi'];
    }
    return midtrans_apply_status($pdo, $gatewayOrderId, $res['data']);
}

/**
 * Batalkan pesanan yang lewat batas waktu bayar (expiry_hours) dan masih "Menunggu Pembayaran".
 * Panggil SETELAH status terbaru ditanyakan ke Midtrans. Bila ternyata pelanggan tetap membayar,
 * midtrans_apply_status() tetap mengubahnya menjadi Dibayar.
 */
function midtrans_expire_if_due(PDO $pdo, int $orderId, int $ageSeconds): bool
{
    $hours = max(1, (int) (midtrans_config()['expiry_hours'] ?? 24));
    if ($ageSeconds <= $hours * 3600) {
        return false;
    }
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = :id AND status = 'pending_payment'");
        $stmt->execute(['id' => $orderId]);
        $done = $stmt->rowCount() > 0;
        if ($done) {
            $pdo->prepare("UPDATE payments SET status = 'rejected' WHERE order_id = :id AND status = 'pending'")->execute(['id' => $orderId]);
        }
        $pdo->commit();
        return $done;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Perbarui pesanan Midtrans yang masih menunggu pembayaran TANPA menunggu notifikasi (webhook).
 *
 * Di hosting gratis seperti InfinityFree, notifikasi dari server Midtrans diblokir, sehingga pesanan
 * yang dibayar baru berubah menjadi Dibayar ketika pembeli membuka halaman pembayaran lagi. Akibatnya
 * best seller, stok, dan dashboard admin tertinggal. Fungsi ini menanyakan status ke Midtrans untuk
 * beberapa pesanan sekaligus dan dipanggil dari beranda, "Pesanan Saya", serta halaman admin.
 *
 *   $userId        null = semua pesanan (beranda/admin), angka = pesanan milik pembeli itu saja
 *   $limit         jumlah pesanan yang dicek sekali jalan (terbaru dulu)
 *   $everySeconds  jeda minimal antar pengecekan, agar halaman tetap cepat dan kuota API aman
 *
 * @return int jumlah pesanan yang statusnya berubah
 */
function midtrans_sync_pending(PDO $pdo, ?int $userId = null, int $limit = 5, int $everySeconds = 60): int
{
    if (!midtrans_ready()) {
        return 0;
    }

    // ---- Pembatas frekuensi ----
    $lock = null;
    if ($userId !== null) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $last = (int) ($_SESSION['midtrans_sync_at'] ?? 0);
            if (time() - $last < $everySeconds) {
                return 0;
            }
            $_SESSION['midtrans_sync_at'] = time();
        }
    } else {
        $dir = __DIR__ . '/../storage';
        if (!is_dir($dir) || !is_writable($dir)) {
            return 0;   // tanpa tempat menyimpan jeda, lewati saja (halaman pembayaran tetap memperbarui status)
        }
        $file = $dir . '/midtrans-sync.lock';
        if (is_file($file) && time() - (int) @filemtime($file) < $everySeconds) {
            return 0;
        }
        $lock = @fopen($file, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return 0;   // sedang dijalankan oleh pengunjung lain
        }
        @touch($file);
    }

    $changed = 0;
    try {
        $sql = "SELECT o.id, p.gateway_order_id, TIMESTAMPDIFF(SECOND, o.date, NOW()) AS age_seconds
                  FROM orders o
                  JOIN payments p ON p.order_id = o.id
                 WHERE o.status IN ('pending_payment', 'waiting_verification')
                   AND p.gateway_order_id IS NOT NULL AND p.gateway_order_id <> ''"
             . ($userId !== null ? ' AND o.user_id = :u' : '')
             . ' ORDER BY o.id DESC LIMIT ' . max(1, min(20, $limit));
        $stmt = $pdo->prepare($sql);
        $stmt->execute($userId !== null ? ['u' => $userId] : []);
        $rows  = $stmt->fetchAll();
        $start = microtime(true);

        foreach ($rows as $row) {
            if (microtime(true) - $start > 8) {
                break;   // jangan membuat halaman menunggu terlalu lama
            }
            $res = midtrans_sync_order($pdo, (string) $row['gateway_order_id'], 6);
            if (!$res['ok']) {
                break;   // Midtrans tidak terjangkau / kunci salah: coba lagi lain waktu
            }
            if ($res['note'] === 'diperbarui') {
                $changed++;
                continue;
            }
            if (midtrans_expire_if_due($pdo, (int) $row['id'], (int) $row['age_seconds'])) {
                $changed++;
            }
        }
    } catch (Throwable $e) {
        midtrans_log('Sinkron pesanan menunggu gagal: ' . $e->getMessage());
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    return $changed;
}
