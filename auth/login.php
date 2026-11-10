<?php
/**
 * Login (Customer dan Admin memakai halaman yang sama).
 * Setelah berhasil, pengguna diarahkan sesuai role di database.
 */

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/order_guard.php';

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

    if ($email === '' || $password === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Email dan password wajib diisi dengan benar.';
    } else {
        $stmt = $pdo->prepare('SELECT id, name, email, password, role FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Cegah session fixation
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['name']    = $user['name'];
            $_SESSION['role']    = $user['role'];

            // Jikin ma sebelumnya ingemesan, customer kembali ke halaman pemesanan
            // (alamat dibangun server dari niat pesan di session, bukan dari URL).
            $intent = order_intent_get();
            order_intent_clear();

            if ($user['role'] === 'customer' && $intent !== null) {
                header('Location: ../customer/' . order_intent_path($intent));
            } else {
                header('Location: ' . ($user['role'] === 'admin' ? '../admin/index.php' : '../customer/index.php'));
            }
            exit;
        }

        // Pesan umum agar tidak membocorkan apakah email terdaftar
        $error = 'Email atau password salah.';
    }
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Bian's Cake</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Gelasio:wght@700&family=Mukta:wght@600;700&family=Pinyon+Script&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/auth.css">
    <link rel="stylesheet" href="../assets/css/auth-reset.css">
</head>
<body class="auth-page">

    <!-- Lingkaran dekorasi atas -->
    <div class="scallop" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span><span></span><span></span>
    </div>

    <main class="auth-card">

        <!-- Logo: teks melengkung + ikon kue -->
        <svg class="auth-logo" viewBox="0 0 400 310" role="img" aria-label="Bian’s Cake">
            <defs>
                <path id="logo-arc" d="M -49 174 A 330 330 0 0 1 449 174"/>
            </defs>
            <text>
                <textPath href="#logo-arc" startOffset="50%" text-anchor="middle">BIAN’S CAKE</textPath>
            </text>
            <g transform="translate(88 75)" fill="none" stroke="#fff" stroke-width="12" stroke-linecap="round" stroke-linejoin="round">
                <path d="M112 9 C116 17 121 21 121 27 A9 9 0 0 1 103 27 C103 21 108 17 112 9 Z" fill="#fff" stroke="none"/>
                <line x1="112" y1="36" x2="112" y2="66" stroke-width="14" stroke-linecap="butt"/>
                <path d="M56 134 V82 Q56 66 72 66 H153 Q169 66 169 82 V134"/>
                <rect x="18" y="134" width="189" height="85" rx="16"/>
                <path d="M60 94 q13 -14 26 0 t26 0 t26 0 t26 0" stroke-width="8"/>
                <path d="M25 176 q12.5 -14 25 0 t25 0 t25 0 t25 0 t25 0 t25 0 t25 0" stroke-width="8"/>
            </g>
        </svg>

        <?php if (order_intent_get() !== null): ?>
            <p class="auth-alert" role="status"><?= e(order_login_notice()) ?></p>
        <?php endif; ?>

        <?php if ($registered): ?>
            <p class="auth-alert" role="status">Registrasi berhasil. Silakan login.</p>
        <?php endif; ?>

        <?php if ($resetDone): ?>
            <p class="auth-alert" role="status">Password berhasil diubah. Silakan login dengan password baru.</p>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <p class="auth-alert" role="alert"><?= e($error) ?></p>
        <?php endif; ?>

        <form class="auth-form" method="post" action="login.php" novalidate>
            <div class="field">
                <label class="sr-only" for="email">Email / No. HP</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="#000" d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>
                </span>
                <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="Email / No. HP" maxlength="150" autocomplete="username" required>
            </div>

            <div class="field">
                <label class="sr-only" for="password">Password</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="#000" d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                </span>
                <input type="password" id="password" name="password" placeholder="Password" autocomplete="current-password" required>
                <a class="auth-forgot" href="forgot_password.php">Lupa password?</a>
            </div>

            <button type="submit" class="btn-submit">Masuk</button>
        </form>

        <p class="auth-switch">Tidak Punya Akun? <a href="register.php">Daftar</a></p>

        <div class="auth-tagline">
            <p class="script">Baked with Poetic Simplicity</p>
            <p class="desc">Sentuhan klasik kue basah dan cantiknya kue ulang tahun, <br>dibuat khusus untukmu</p>
        </div>

    </main>

</body>
</html>