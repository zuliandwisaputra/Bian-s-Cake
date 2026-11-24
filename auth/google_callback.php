<?php
/**
 * Masuk/daftar dengan Google, langkah 2: Google mengembalikan pembeli ke sini.
 *  - cek state (harus sama dengan yang disimpan di sesi, belum lewat GOOGLE_STATE_TTL)
 *  - tukar code dengan ID token dan periksa isinya (includes/google_auth.php)
 *  - masuk ke akun yang tertaut / tautkan ke akun customer ber-email sama / buat akun customer baru
 *  - lanjut seperti login biasa (includes/auth_login.php): keranjang, lanjut pemesanan, dsb.
 * Gagal di langkah mana pun -> kembali ke halaman masuk/daftar dengan pesan.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
bc_session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/google_auth.php';
require_once __DIR__ . '/../includes/auth_login.php';
require_once __DIR__ . '/../includes/rate_limit.php';

const GOOGLE_WINDOW     = 900;   // 15 menit
const GOOGLE_MAX_IP     = 30;    // percobaan masuk dengan Google per IP
const REGISTER_WINDOW   = 3600;  // sama dengan auth/register.php
const REGISTER_MAX_IP   = 10;

$saved = is_array($_SESSION['google_oauth'] ?? null) ? $_SESSION['google_oauth'] : null;
unset($_SESSION['google_oauth']);   // state hanya boleh dipakai sekali

$back = static function (string $message) use ($saved): void {
    auth_flash_set($message);
    header('Location: ' . (($saved['from'] ?? '') === 'register' ? 'register.php' : 'login.php'));
    exit;
};

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? '../admin/index.php' : '../customer/index.php'));
    exit;
}
if (!google_ready()) {
    $back('Masuk dengan Google belum diaktifkan oleh toko. Silakan gunakan email dan password.');
}

// Pembeli menekan "Batal" di halaman Google, atau Google menolak permintaan
if (isset($_GET['error'])) {
    $back($_GET['error'] === 'access_denied'
        ? 'Masuk dengan Google dibatalkan.'
        : 'Google menolak permintaan masuk. Silakan coba lagi.');
}

$state = $_GET['state'] ?? null;
$code  = $_GET['code'] ?? null;
if ($saved === null || !is_string($state) || !hash_equals((string) $saved['state'], $state)
    || time() - (int) $saved['at'] > GOOGLE_STATE_TTL) {
    $back('Sesi masuk dengan Google sudah berakhir. Silakan coba lagi.');
}
if (!is_string($code) || $code === '' || strlen($code) > 1024) {
    $back('Masuk dengan Google gagal. Silakan coba lagi.');
}

$ip = rate_limit_ip();
if (rate_limit_wait('google', $ip, GOOGLE_MAX_IP, GOOGLE_WINDOW) > 0) {
    $back('Terlalu banyak percobaan masuk. Coba lagi beberapa menit lagi.');
}
rate_limit_hit('google', $ip, GOOGLE_WINDOW);

try {
    if (!google_db_ready($pdo)) {
        $back('Masuk dengan Google belum siap (database belum diperbarui). Silakan gunakan email dan password.');
    }

    $result = google_exchange_code($code, (string) $saved['nonce']);
    if (!$result['ok']) {
        $back($result['error']);
    }

    $allowCreate = rate_limit_wait('register', $ip, REGISTER_MAX_IP, REGISTER_WINDOW) === 0;
    $acct = google_find_or_create_user($pdo, $result['claims'], $allowCreate);
    if ($acct['user'] === null) {
        $back($acct['error']);
    }
    if ($acct['created']) {
        rate_limit_hit('register', $ip, REGISTER_WINDOW);
    }

    $location = auth_complete_login($pdo, $acct['user']);
    if ($acct['created'] && strpos($location, 'index.php') !== false) {
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Akunmu sudah dibuat dengan Google. Selamat datang di Bian’s Cake!'];
    }
    header('Location: ' . $location);
    exit;
} catch (PDOException $e) {
    error_log('Masuk dengan Google gagal: ' . $e->getMessage());
    $back('Terjadi kesalahan pada server. Silakan coba lagi.');
}
