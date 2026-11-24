<?php
/**
 * Register Customer.
 * Role selalu 'customer' (tidak pernah diambil dari input pengguna).
 * Tombol "Daftar dengan Google" tampil bila config/google.local.php sudah diisi (auth/google_start.php).
 */

require_once __DIR__ . '/../includes/bootstrap.php';
bc_session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/order_guard.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/rate_limit.php';
require_once __DIR__ . '/../includes/auth_login.php';
require_once __DIR__ . '/../includes/google_auth.php';

const REGISTER_WINDOW = 3600;   // maks. 10 akun baru per IP per jam (cegah akun spam)
const REGISTER_MAX_IP = 10;

// Jika sudah login, arahkan sesuai role
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? '../admin/index.php' : '../customer/index.php'));
    exit;
}

$errors = [];
$googleError = auth_flash_pull();   // mis. pesan dari Daftar dengan Google
if ($googleError !== '') {
    $errors['general'] = $googleError;
}
$name   = '';
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_verify($_POST['csrf_token'] ?? null)) {
    $errors['general'] = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($regWait = rate_limit_wait('register', rate_limit_ip(), REGISTER_MAX_IP, REGISTER_WINDOW)) > 0) {
    $errors['general'] = 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi dalam ' . rate_limit_minutes($regWait) . '.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name            = trim($_POST['name'] ?? '');
    $email           = strtolower(trim($_POST['email'] ?? ''));
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // ---------- Validasi server-side ----------
    $nameLength = mb_strlen($name);
    if ($nameLength < 2 || $nameLength > 100) {
        $errors['name'] = 'Nama harus 2 sampai 100 karakter.';
    }

    if ($email === '' || mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Format email tidak valid.';
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Password minimal 8 karakter.';
    } elseif (strlen($password) > 72) {
        // batas efektif bcrypt
        $errors['password'] = 'Password maksimal 72 karakter.';
    }

    if ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Konfirmasi password tidak sama.';
    }

    // ---------- Cek email sudah terdaftar ----------
    if (empty($errors['email'])) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        if ($stmt->fetch()) {
            $errors['email'] = 'Email sudah terdaftar.';
        }
    }

    // ---------- Simpan ----------
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users (name, email, password, role)
                 VALUES (:name, :email, :password, :role)'
            );
            $stmt->execute([
                'name'     => $name,
                'email'    => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'role'     => 'customer',
            ]);

            rate_limit_hit('register', rate_limit_ip(), REGISTER_WINDOW);
            header('Location: login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                // Duplikat email (race condition)
                $errors['email'] = 'Email sudah terdaftar.';
            } else {
                error_log('Register gagal: ' . $e->getMessage());
                $errors['general'] = 'Terjadi kesalahan pada server. Silakan coba lagi.';
            }
        }
    }
}

?>
<?php
require_once __DIR__ . '/../includes/auth_layout.php';
auth_layout_start("Daftar - Bian's Cake", ['back' => 'login.php', 'back_label' => 'Kembali ke halaman masuk']);
$fieldError = static fn(string $k): string => !empty($errors[$k]) ? '<p class="field-error" id="err-' . $k . '">' . icon('alert', 'ico--sm') . e($errors[$k]) . '</p>' : '';
$invalid    = static fn(string $k): string => !empty($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . $k . '"' : '';
?>
            <h1 class="auth__title">Buat akun</h1>
            <p class="auth__lead">Daftar sekali, lalu pesan kue kapan saja dan pantau status pesananmu.</p>

<?php if (order_intent_get() !== null): ?>
            <p class="alert alert--info" role="status"><?= icon('lock') ?><span><?= e(order_login_notice()) ?></span></p>
<?php endif; ?>
<?php if (!empty($errors['general'])): ?>
            <p class="alert alert--error" role="alert"><?= icon('alert') ?><span><?= e($errors['general']) ?></span></p>
<?php endif; ?>

<?php if (google_ready()): ?>
            <a class="btn-google" href="google_start.php?from=register"><?= google_logo_svg() ?><span>Daftar dengan Google</span></a>
            <p class="auth__or"><span>atau daftar dengan email</span></p>
<?php endif; ?>
            <form class="auth__form" method="post" action="register.php" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label for="name">Nama</label>
                    <input type="text" id="name" name="name" value="<?= e($name) ?>" maxlength="100" autocomplete="name" required<?= $invalid('name') ?>>
                    <?= $fieldError('name') ?>
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="nama@email.com" maxlength="150" autocomplete="email" required<?= $invalid('email') ?>>
                    <?= $fieldError('email') ?>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" autocomplete="new-password" required<?= $invalid('password') ?>>
                    <?php if (empty($errors['password'])): ?><p class="field-hint">Minimal 8 karakter.</p><?php endif; ?>
                    <?= $fieldError('password') ?>
                </div>
                <div class="field">
                    <label for="confirm_password">Ulangi password</label>
                    <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required<?= $invalid('confirm_password') ?>>
                    <?= $fieldError('confirm_password') ?>
                </div>
                <button type="submit" class="btn btn--lg btn--block">Daftar</button>
            </form>

            <p class="auth__switch">Sudah punya akun? <a href="login.php">Masuk</a></p>
<?php auth_layout_end(); ?>
