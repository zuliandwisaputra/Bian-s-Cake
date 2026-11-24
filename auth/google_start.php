<?php
/**
 * Masuk/daftar dengan Google, langkah 1: simpan state + nonce acak di sesi (cegah pemalsuan
 * permintaan), lalu arahkan ke halaman pilih akun Google. Google mengembalikan pembeli ke
 * auth/google_callback.php. ?from=register hanya menentukan halaman tujuan bila gagal.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
bc_session_start();

require_once __DIR__ . '/../includes/google_auth.php';
require_once __DIR__ . '/../includes/auth_login.php';

$from = (($_GET['from'] ?? '') === 'register') ? 'register' : 'login';

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? '../admin/index.php' : '../customer/index.php'));
    exit;
}

if (!google_ready()) {
    auth_flash_set('Masuk dengan Google belum diaktifkan oleh toko. Silakan gunakan email dan password.');
    header('Location: ' . $from . '.php');
    exit;
}

$state = bin2hex(random_bytes(16));
$nonce = bin2hex(random_bytes(16));
$_SESSION['google_oauth'] = ['state' => $state, 'nonce' => $nonce, 'at' => time(), 'from' => $from];

header('Location: ' . google_auth_url($state, $nonce));
exit;
