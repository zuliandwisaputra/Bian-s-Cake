<?php
/**
 * Lupa Password - langkah 2: buat password baru lewat link dari email.
 * Token: 64 karakter hex di URL (?token=...), dicek ke database (hash, belum
 * kedaluwarsa, belum dipakai) pada saat membuka halaman DAN saat menyimpan.
 */

// Token ada di URL: jangan bocor lewat Referer dan jangan disimpan cache.
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/password_reset.php';

if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? '../admin/index.php' : '../customer/index.php'));
    exit;
}

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$token  = $isPost ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '');
$token  = is_string($token) ? strtolower(trim($token)) : '';

$direct = pr_mode() === 'direct';
$directUser = null;
$valid  = false;
$errors = [];

try {
    if ($direct) {
        $directUser = pr_direct_user_id();
        $valid = $directUser !== null;
    } else {
        $valid = pr_token_is_valid($pdo, $token);
    }
} catch (Throwable $e) {
    error_log('Reset password: gagal memeriksa token: ' . $e->getMessage());
    http_response_code(500);
}

if ($valid && $isPost) {
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm_password'] ?? '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } else {
        $msg = pr_password_error($password, $confirm);
        if ($msg !== '') {
            $errors[strlen($password) < 8 || strlen($password) > 72 ? 'password' : 'confirm_password'] = $msg;
        }
    }

    if (!$errors && $direct) {
        if (pr_direct_apply($pdo, (int) $directUser, $password)) {
            pr_direct_clear();
            session_regenerate_id(true);
            header('Location: login.php?reset=1');
            exit;
        }
        pr_direct_clear();
        $valid = false;
    } elseif (!$errors) {
        $user = pr_apply($pdo, $token, $password);
        if ($user === null) {
            // Token baru saja kedaluwarsa / dipakai
            $valid = false;
        } else {
            // Email pemberitahuan (kegagalan kirim tidak membatalkan reset)
            $name = (string) $user['name'];
            mail_send(
                (string) $user['email'],
                $name,
                "Password Bian's Cake sudah diubah",
                '<p>Halo ' . e($name) . ',</p><p>Password akun Bian\'s Cake kamu baru saja diubah. Jika bukan kamu yang melakukannya, segera hubungi kami.</p><p>Bian\'s Cake</p>',
                "Halo $name,\n\nPassword akun Bian's Cake kamu baru saja diubah. Jika bukan kamu yang melakukannya, segera hubungi kami.\n\nBian's Cake"
            );

            session_regenerate_id(true);
            header('Location: login.php?reset=1');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Password Baru - Bian's Cake</title>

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
        <h1 class="auth-title auth-title--wide">Password Baru</h1>
    </header>

    <main class="auth-card auth-card--reset">

<?php if (!$valid): ?>
        <div class="auth-done">
<?php if ($direct): ?>
            <p class="auth-alert" role="alert">Sesi ganti password sudah habis atau belum dimulai. Masukkan email kamu lagi.</p>
            <a class="btn-link" href="forgot_password.php">Mulai Lagi</a>
<?php else: ?>
            <p class="auth-alert" role="alert">Link tidak valid, sudah kedaluwarsa, atau sudah pernah dipakai. Silakan minta link baru.</p>
            <a class="btn-link" href="forgot_password.php">Minta Link Baru</a>
<?php endif; ?>
        </div>
<?php else: ?>
        <p class="auth-lead">Buat password baru untuk akunmu (minimal 8 karakter).</p>

<?php if (!empty($errors['general'])): ?>
        <p class="auth-alert" role="alert"><?= e($errors['general']) ?></p>
<?php endif; ?>

        <form class="auth-form" method="post" action="reset_password.php" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">

            <div class="field">
                <label class="sr-only" for="password">Password Baru</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="#000" d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                </span>
                <input type="password" id="password" name="password" placeholder="Password Baru" autocomplete="new-password" required autofocus<?= !empty($errors['password']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (!empty($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label class="sr-only" for="confirm_password">Konfirmasi Password Baru</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="#000" d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                </span>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Konfirmasi Password Baru" autocomplete="new-password" required<?= !empty($errors['confirm_password']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (!empty($errors['confirm_password'])): ?><p class="field-error"><?= e($errors['confirm_password']) ?></p><?php endif; ?>
            </div>

            <button type="submit" class="btn-submit">Simpan</button>
        </form>
<?php endif; ?>

        <div class="auth-tagline">
            <p class="script">Baked with Poetic Simplicity</p>
            <p class="desc">Sentuhan klasik kue basah dan cantiknya kue ulang tahun, <br>dibuat khusus untukmu</p>
        </div>

    </main>

</body>
</html>
