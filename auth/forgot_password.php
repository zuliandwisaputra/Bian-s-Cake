<?php
/**
 * Lupa Password - langkah 1: minta link reset lewat email (tanpa OTP).
 * Pesan hasil SELALU sama, email terdaftar atau tidak.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
bc_session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/password_reset.php';
require_once __DIR__ . '/../includes/rate_limit.php';

const FORGOT_WINDOW = 900;   // maks. 10 permintaan per IP per 15 menit
const FORGOT_MAX_IP = 10;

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

    $forgotWait = rate_limit_wait('forgot', rate_limit_ip(), FORGOT_MAX_IP, FORGOT_WINDOW);
    if ($forgotWait === 0) {
        rate_limit_hit('forgot', rate_limit_ip(), FORGOT_WINDOW);   // setiap permintaan dihitung
    }

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } elseif ($forgotWait > 0) {
        $error = 'Terlalu banyak permintaan. Coba lagi dalam ' . rate_limit_minutes($forgotWait) . '.';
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
                mail_fail('Lupa password gagal: ' . $e->getMessage() . ' -> pastikan database/update_database.sql sudah dijalankan.');
            }
        }
    }
}
?>
<?php
require_once __DIR__ . '/../includes/auth_layout.php';
auth_layout_start("Lupa Password - Bian's Cake", ['back' => 'login.php', 'back_label' => 'Kembali ke halaman masuk']);
?>
            <h1 class="auth__title">Lupa password</h1>
<?php if ($done): ?>
            <p class="alert alert--ok" role="status"><?= icon('mail') ?><span>Jika email tersebut terdaftar, link untuk membuat password baru sudah dikirim. Link berlaku <?= (int) PR_TTL_MINUTES ?> menit. Periksa juga folder spam.</span></p>
            <a class="btn btn--lg btn--block" href="login.php">Kembali ke halaman masuk</a>
<?php else: ?>
            <p class="auth__lead"><?= pr_mode() === 'direct' ? 'Masukkan email akunmu untuk membuat password baru.' : 'Masukkan email akunmu. Kami kirim link untuk membuat password baru.' ?></p>

<?php if ($error !== ''): ?>
            <p class="alert alert--error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></p>
<?php endif; ?>

            <form class="auth__form" method="post" action="forgot_password.php" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="nama@email.com" maxlength="150" autocomplete="email" required autofocus>
                </div>
                <button type="submit" class="btn btn--lg btn--block"><?= pr_mode() === 'direct' ? 'Lanjut' : 'Kirim link' ?></button>
            </form>
<?php endif; ?>
<?php auth_layout_end(); ?>
