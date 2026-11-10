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
<?php
require_once __DIR__ . '/../includes/auth_layout.php';
auth_layout_start("Password Baru - Bian's Cake", [
    'back'       => 'login.php',
    'back_label' => 'Kembali ke halaman masuk',
    'head'       => ['<meta name="referrer" content="no-referrer">'],
]);
?>
            <h1 class="auth__title">Password baru</h1>
<?php if (!$valid): ?>
<?php if ($direct): ?>
            <p class="alert alert--error" role="alert"><?= icon('clock') ?><span>Waktu untuk mengganti password sudah habis atau belum dimulai. Masukkan emailmu lagi.</span></p>
            <a class="btn btn--lg btn--block" href="forgot_password.php">Mulai lagi</a>
<?php else: ?>
            <p class="alert alert--error" role="alert"><?= icon('clock') ?><span>Link tidak valid, sudah kedaluwarsa, atau sudah pernah dipakai. Minta link baru untuk melanjutkan.</span></p>
            <a class="btn btn--lg btn--block" href="forgot_password.php">Minta link baru</a>
<?php endif; ?>
<?php else: ?>
            <p class="auth__lead">Buat password baru untuk akunmu, minimal 8 karakter.</p>

<?php if (!empty($errors['general'])): ?>
            <p class="alert alert--error" role="alert"><?= icon('alert') ?><span><?= e($errors['general']) ?></span></p>
<?php endif; ?>

            <form class="auth__form" method="post" action="reset_password.php" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="field">
                    <label for="password">Password baru</label>
                    <input type="password" id="password" name="password" autocomplete="new-password" required autofocus<?= !empty($errors['password']) ? ' aria-invalid="true" aria-describedby="err-password"' : '' ?>>
                    <?php if (!empty($errors['password'])): ?><p class="field-error" id="err-password"><?= icon('alert', 'ico--sm') ?><?= e($errors['password']) ?></p><?php endif; ?>
                </div>
                <div class="field">
                    <label for="confirm_password">Ulangi password baru</label>
                    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required<?= !empty($errors['confirm_password']) ? ' aria-invalid="true" aria-describedby="err-confirm_password"' : '' ?>>
                    <?php if (!empty($errors['confirm_password'])): ?><p class="field-error" id="err-confirm_password"><?= icon('alert', 'ico--sm') ?><?= e($errors['confirm_password']) ?></p><?php endif; ?>
                </div>
                <button type="submit" class="btn btn--lg btn--block">Simpan password</button>
            </form>
<?php endif; ?>
<?php auth_layout_end(); ?>
