<?php
/**
 * Lupa Password - langkah 1: minta link reset lewat email (tanpa OTP).
 * Pesan hasil SELALU sama, email terdaftar atau tidak.
 */

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/password_reset.php';

// Sudah login: tidak perlu reset
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? '../admin/index.php' : '../customer/index.php'));
    exit;
}

$error = '';
$email = '';
$done  = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } elseif ($email === '' || mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Masukkan alamat email yang valid.';
    } elseif (pr_mode() === 'direct') {
        // Mode sederhana (config/auth.php): email terdaftar -> langsung buat password baru
        try {
            $res = pr_direct_start($pdo, $email);
            if ($res['ok']) {
                header('Location: reset_password.php');
                exit;
            }
            $error = $res['error'];
        } catch (Throwable $e) {
            error_log('Lupa password (direct) gagal: ' . $e->getMessage());
            $error = 'Terjadi kesalahan pada server. Silakan coba lagi nanti.';
        }
    } else {
        try {
            pr_request($pdo, $email);   // hasilnya sengaja tidak ditampilkan
            $done = true;
        } catch (Throwable $e) {
            // Kesalahan sistem (mis. tabel password_resets belum dibuat). Tidak bergantung
            // pada email yang diisi, jadi aman ditampilkan dan tidak membocorkan akun.
            error_log('Lupa password gagal: ' . $e->getMessage());
            $error = 'Fitur ini belum siap dipakai (kesalahan pada server). Silakan hubungi admin.';
            if (function_exists('mail_fail')) {
                mail_fail('Lupa password gagal: ' . $e->getMessage() . ' -> pastikan migration database/migration_add_password_resets.sql sudah dijalankan.');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lupa Password - Bian's Cake</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Gelasio:wght@700&family=Mukta:wght@600;700&family=Pinyon+Script&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/auth.css">
    <link rel="stylesheet" href="../assets/css/auth-reset.css">
</head>
<body class="auth-page register-page">

    <!-- Lingkaran dekorasi atas -->
    <div class="scallop" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span><span></span><span></span>
    </div>

    <header class="auth-topbar">
        <a class="btn-back" href="login.php">
            <span>Kembali</span>
            <svg viewBox="0 0 48 48" aria-hidden="true">
                <circle cx="24" cy="24" r="24" fill="#000"/>
                <path fill="#fff" stroke="#fff" stroke-width=".8" transform="translate(24 24) scale(1.15) translate(-12 -12)" d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/>
            </svg>
        </a>
        <h1 class="auth-title auth-title--wide">Lupa Password</h1>
    </header>

    <main class="auth-card auth-card--reset">

<?php if ($done): ?>
        <div class="auth-done">
            <p class="auth-alert" role="status">Jika email tersebut terdaftar, link untuk mengatur ulang password sudah dikirim. Link berlaku <?= (int) PR_TTL_MINUTES ?> menit. Periksa juga folder spam.</p>
            <a class="btn-link" href="login.php">Kembali ke Login</a>
        </div>
<?php else: ?>
        <p class="auth-lead"><?= pr_mode() === 'direct' ? 'Masukkan email akunmu untuk membuat password baru.' : 'Masukkan email akunmu. Kami akan mengirim link untuk membuat password baru.' ?></p>

<?php if ($error !== ''): ?>
        <p class="auth-alert" role="alert"><?= e($error) ?></p>
<?php endif; ?>

        <form class="auth-form" method="post" action="forgot_password.php" novalidate>
            <?= csrf_field() ?>
            <div class="field">
                <label class="sr-only" for="email">Email</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="#000" d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>
                </span>
                <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="Email" maxlength="150" autocomplete="email" required autofocus>
            </div>

            <button type="submit" class="btn-submit"><?= pr_mode() === 'direct' ? 'Lanjut' : 'Kirim Link' ?></button>
        </form>
<?php endif; ?>

        <div class="auth-tagline">
            <p class="script">Baked with Poetic Simplicity</p>
            <p class="desc">Sentuhan klasik kue basah dan cantiknya kue ulang tahun, <br>dibuat khusus untukmu</p>
        </div>

    </main>

</body>
</html>
