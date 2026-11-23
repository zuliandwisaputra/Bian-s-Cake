<?php
/**
 * Login (Customer dan Admin memakai halaman yang sama).
 * Setelah berhasil, pengguna diarahkan sesuai role di database.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
bc_session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/order_guard.php';
require_once __DIR__ . '/../includes/cart.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/rate_limit.php';

// Batas percobaan masuk yang gagal (dalam 15 menit): per IP+email, dan per IP (lebih longgar
// karena banyak pengguna HP berbagi satu IP).
const LOGIN_WINDOW      = 900;
const LOGIN_MAX_ACCOUNT = 8;
const LOGIN_MAX_IP      = 30;

// Jika sudah login, arahkan sesuai role
if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? '../admin/index.php' : '../customer/index.php'));
    exit;
}

$error      = '';
$email      = '';
$registered = isset($_GET['registered']);
$resetDone  = isset($_GET['reset']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    $ip       = rate_limit_ip();
    $acctKey  = $ip . '|' . $email;
    $wait     = max(
        rate_limit_wait('login', $acctKey, LOGIN_MAX_ACCOUNT, LOGIN_WINDOW),
        rate_limit_wait('login_ip', $ip, LOGIN_MAX_IP, LOGIN_WINDOW)
    );

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } elseif ($wait > 0) {
        $error = 'Terlalu banyak percobaan masuk. Coba lagi dalam ' . rate_limit_minutes($wait) . ', atau gunakan Lupa password.';
    } elseif ($email === '' || $password === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Email dan password wajib diisi dengan benar.';
    } else {
        $stmt = $pdo->prepare('SELECT id, name, email, password, role FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            rate_limit_clear('login', $acctKey);

            // Cegah session fixation
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['email']   = $user['email'];   // ditampilkan di menu akun (navbar)
            $_SESSION['role']    = $user['role'];

            // Keranjang customer yang tersimpan dikembalikan (digabung dengan keranjang tamu)
            cart_restore($pdo);

            // Jika sebelumnya ingin memesan, customer kembali ke halaman pemesanan
            // (alamat dibangun server dari niat pesan di session, bukan dari URL).
            $intent = order_intent_get();
            order_intent_clear();

            if ($user['role'] === 'customer' && $intent !== null) {
                header('Location: ../customer/' . order_intent_path($intent));
            } else {
                // Animasi pembuka "kue dihias" sekali di halaman berikutnya (includes/intro.php).
                // Tidak dipakai saat melanjutkan pemesanan agar checkout tidak disela.
                if ($user['role'] === 'customer') {
                    $_SESSION['bc_intro'] = true;
                }
                header('Location: ' . ($user['role'] === 'admin' ? '../admin/index.php' : '../customer/index.php'));
            }
            exit;
        }

        // Pesan umum agar tidak membocorkan apakah email terdaftar
        $error = 'Email atau password salah.';
        rate_limit_hit('login', $acctKey, LOGIN_WINDOW);
        rate_limit_hit('login_ip', $ip, LOGIN_WINDOW);
    }
}

?>
<?php
require_once __DIR__ . '/../includes/auth_layout.php';
auth_layout_start("Masuk - Bian's Cake");
?>
            <h1 class="auth__title">Masuk</h1>
            <p class="auth__lead">Masuk untuk memesan kue dan memantau pesananmu.</p>

<?php if (order_intent_get() !== null): ?>
            <p class="alert alert--info" role="status"><?= icon('lock') ?><span><?= e(order_login_notice()) ?></span></p>
<?php endif; ?>
<?php if ($registered): ?>
            <p class="alert alert--ok" role="status"><?= icon('check-circle') ?><span>Akunmu sudah dibuat. Silakan masuk.</span></p>
<?php endif; ?>
<?php if ($resetDone): ?>
            <p class="alert alert--ok" role="status"><?= icon('check-circle') ?><span>Password berhasil diubah. Masuk dengan password baru.</span></p>
<?php endif; ?>
<?php if ($error !== ''): ?>
            <p class="alert alert--error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></p>
<?php endif; ?>

            <form class="auth__form" method="post" action="login.php" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="nama@email.com" maxlength="150" autocomplete="username" required>
                </div>
                <div class="field">
                    <div class="field__row">
                        <label for="password">Password</label>
                        <a href="forgot_password.php">Lupa password?</a>
                    </div>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn--lg btn--block">Masuk</button>
            </form>

            <p class="auth__switch">Belum punya akun? <a href="register.php">Daftar sekarang</a></p>
<?php auth_layout_end(); ?>
