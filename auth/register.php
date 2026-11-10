<?php
/**
 * Register Customer.
 * Role selalu 'customer' (tidak pernah diambil dari input pengguna).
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

$errors = [];
$name   = '';
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    <title>Daftar - Bian's Cake</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Gelasio:wght@700&family=Mukta:wght@600;700&family=Pinyon+Script&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/auth.css">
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
        <h1 class="auth-title">Daftar</h1>
    </header>

    <main class="auth-card auth-card--register">

        <?php if (order_intent_get() !== null): ?>
            <p class="auth-alert" role="status"><?= e(order_login_notice()) ?></p>
        <?php endif; ?>

        <?php if (!empty($errors['general'])): ?>
            <p class="auth-alert" role="alert"><?= e($errors['general']) ?></p>
        <?php endif; ?>

        <form class="auth-form" method="post" action="register.php" novalidate>
            <div class="field">
                <label class="sr-only" for="name">Nama</label>
                <span class="field-icon field-icon--wide" aria-hidden="true">
                    <svg viewBox="0 0 40 40">
                        <circle cx="19" cy="8" r="8" fill="#000"/>
                        <path d="M1.5 38C2.5 29 8.5 23 17 22.5" fill="none" stroke="#000" stroke-width="3" stroke-linecap="round"/>
                        <path fill="#000" transform="translate(21 21) scale(.75)" d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/>
                    </svg>
                </span>
                <input type="text" id="name" name="name" value="<?= e($name) ?>" placeholder="Nama" maxlength="100" autocomplete="name" required<?= !empty($errors['name']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (!empty($errors['name'])): ?><p class="field-error"><?= e($errors['name']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label class="sr-only" for="email">Email</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="#000" d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>
                </span>
                <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="Email" maxlength="150" autocomplete="email" required<?= !empty($errors['email']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (!empty($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label class="sr-only" for="password">Password</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="#000" d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                </span>
                <input type="password" id="password" name="password" placeholder="Password" autocomplete="new-password" required<?= !empty($errors['password']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (!empty($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label class="sr-only" for="confirm_password">Konfirmasi Password</label>
                <span class="field-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path fill="#000" d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>
                </span>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Konfirmasi Password" autocomplete="new-password" required<?= !empty($errors['confirm_password']) ? ' aria-invalid="true"' : '' ?>>
                <?php if (!empty($errors['confirm_password'])): ?><p class="field-error"><?= e($errors['confirm_password']) ?></p><?php endif; ?>
            </div>

            <button type="submit" class="btn-submit">Daftar</button>
        </form>

        <div class="auth-tagline">
            <p class="script">Baked with Poetic Simplicity</p>
            <p class="desc">Sentuhan klasik kue basah dan cantiknya kue ulang tahun, <br>dibuat khusus untukmu</p>
        </div>

    </main>

</body>
</html>