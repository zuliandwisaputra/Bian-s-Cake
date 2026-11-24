<?php
/**
 * Admin - Akun saya: ganti nama, email login, dan password admin yang sedang login.
 *  - Ganti nama: cukup simpan.
 *  - Ganti email atau password: wajib memasukkan password saat ini.
 * Fitur "Lupa password" sengaja ditutup untuk akun admin (includes/password_reset.php),
 * jadi password admin hanya bisa diganti dari halaman ini.
 * Semua aksi POST dilindungi token CSRF lalu dialihkan kembali (pola POST-Redirect-GET).
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/products_admin.php';   // admin_flash(), admin_flash_pull()

const ACCOUNT_NAME_MAX  = 100;
const ACCOUNT_EMAIL_MAX = 150;

$userId = (int) $_SESSION['user_id'];
$errors = [];      // pesan per kolom, untuk form yang baru dikirim
$form   = '';      // 'profile' | 'password': form mana yang sedang menampilkan error
$values = [];

/** Data admin yang sedang login (null bila tidak ada). */
$loadUser = static function () use ($pdo, $userId): ?array {
    $stmt = $pdo->prepare("SELECT id, name, email, password FROM users WHERE id = :id AND role = 'admin' LIMIT 1");
    $stmt->execute(['id' => $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
};

try {
    $user = $loadUser();
} catch (PDOException $e) {
    error_log('Gagal memuat akun admin: ' . $e->getMessage());
    $user = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $form = ($_POST['form'] ?? '') === 'password' ? 'password' : 'profile';

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($form === 'profile') {
        $name    = trim((string) ($_POST['name'] ?? ''));
        $email   = trim((string) ($_POST['email'] ?? ''));
        $current = (string) ($_POST['current_password'] ?? '');
        $values  = ['name' => $name, 'email' => $email];
        $emailChanged = strcasecmp($email, (string) $user['email']) !== 0;

        if ($name === '') {
            $errors['name'] = 'Nama wajib diisi.';
        } elseif (mb_strlen($name) > ACCOUNT_NAME_MAX) {
            $errors['name'] = 'Nama maksimal ' . ACCOUNT_NAME_MAX . ' karakter.';
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Masukkan alamat email yang valid.';
        } elseif (strlen($email) > ACCOUNT_EMAIL_MAX) {
            $errors['email'] = 'Email maksimal ' . ACCOUNT_EMAIL_MAX . ' karakter.';
        }
        if (!$errors && $emailChanged) {
            if ($current === '') {
                $errors['current_password'] = 'Masukkan password saat ini untuk mengganti email.';
            } elseif (!password_verify($current, (string) $user['password'])) {
                $errors['current_password'] = 'Password saat ini salah.';
            } else {
                $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = :e AND id <> :id LIMIT 1');
                $stmt->execute(['e' => $email, 'id' => $userId]);
                if ($stmt->fetchColumn()) {
                    $errors['email'] = 'Email ini sudah dipakai akun lain.';
                }
            }
        }

        if (!$errors) {
            try {
                $pdo->prepare('UPDATE users SET name = :n, email = :e WHERE id = :id')
                    ->execute(['n' => $name, 'e' => $email, 'id' => $userId]);
                $_SESSION['name']  = $name;
                $_SESSION['email'] = $email;
                admin_flash('success', $emailChanged
                    ? 'Profil disimpan. Mulai sekarang masuk dengan email ' . $email . '.'
                    : 'Profil disimpan.');
                header('Location: account.php');
                exit;
            } catch (PDOException $e) {
                error_log('Gagal menyimpan profil admin: ' . $e->getMessage());
                $errors['general'] = 'Profil belum dapat disimpan. Coba lagi sebentar lagi.';
            }
        }
    } else {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if ($current === '') {
            $errors['current_password'] = 'Masukkan password saat ini.';
        } elseif (!password_verify($current, (string) $user['password'])) {
            $errors['current_password'] = 'Password saat ini salah.';
        }
        // Aturan sama dengan halaman Daftar: 8-72 karakter
        if (strlen($new) < 8) {
            $errors['new_password'] = 'Password baru minimal 8 karakter.';
        } elseif (strlen($new) > 72) {
            $errors['new_password'] = 'Password baru maksimal 72 karakter.';
        } elseif (!isset($errors['current_password']) && password_verify($new, (string) $user['password'])) {
            $errors['new_password'] = 'Password baru harus berbeda dari password saat ini.';
        }
        if (!isset($errors['new_password']) && $new !== $confirm) {
            $errors['confirm_password'] = 'Konfirmasi password tidak sama.';
        }

        if (!$errors) {
            try {
                $pdo->prepare('UPDATE users SET password = :p WHERE id = :id')
                    ->execute(['p' => password_hash($new, PASSWORD_DEFAULT), 'id' => $userId]);
                session_regenerate_id(true);
                admin_flash('success', 'Password berhasil diganti. Gunakan password baru saat masuk berikutnya.');
                header('Location: account.php');
                exit;
            } catch (PDOException $e) {
                error_log('Gagal mengganti password admin: ' . $e->getMessage());
                $errors['general'] = 'Password belum dapat diganti. Coba lagi sebentar lagi.';
            }
        }
    }
}

$flash   = admin_flash_pull();
$profile = [
    'name'  => $form === 'profile' && $values ? $values['name'] : (string) ($user['name'] ?? ''),
    'email' => $form === 'profile' && $values ? $values['email'] : (string) ($user['email'] ?? ''),
];

// Pesan error hanya untuk form yang dikirim
$err = static fn(string $f, string $k): string => $form === $f && isset($errors[$k])
    ? '<p class="field-error" id="err-' . $f . '-' . $k . '">' . icon('alert', 'ico--sm') . e($errors[$k]) . '</p>' : '';
$inv = static fn(string $f, string $k): string => $form === $f && isset($errors[$k])
    ? ' aria-invalid="true" aria-describedby="err-' . $f . '-' . $k . '"' : '';

$pageTitle   = "Akun Saya - Admin Bian's Cake";
$adminActive = 'account';

require __DIR__ . '/../includes/admin_header.php';
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Akun saya</h1>
                    <p class="adm-subtitle">Ubah nama, email login, dan password akun admin.</p>
                </div>
            </header>

<?php if ($flash): ?>
            <p class="alert <?= $flash['type'] === 'success' ? 'alert--ok' : 'alert--error' ?> adm-flash" role="status"><?= icon($flash['type'] === 'success' ? 'check-circle' : 'alert') ?><span><?= e($flash['message']) ?></span></p>
<?php endif; ?>
<?php if (!empty($errors['general'])): ?>
            <p class="alert alert--error adm-flash" role="alert"><?= icon('alert') ?><span><?= e($errors['general']) ?></span></p>
<?php endif; ?>

<?php if (!$user): ?>
            <div class="adm-card adm-message-card">
                <p class="adm-message">Data akun belum dapat dimuat. Muat ulang halaman ini sebentar lagi.</p>
            </div>
<?php else: ?>
            <div class="acc-grid">
                <section class="adm-card" aria-labelledby="acc-profile">
                    <h2 class="adm-card__title" id="acc-profile"><?= icon('user') ?> Profil</h2>
                    <form class="acc-form" method="post" action="account.php" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="form" value="profile">
                        <div class="field">
                            <label for="name">Nama</label>
                            <input type="text" id="name" name="name" value="<?= e($profile['name']) ?>" maxlength="<?= ACCOUNT_NAME_MAX ?>" autocomplete="name" required<?= $inv('profile', 'name') ?>>
                            <?= $err('profile', 'name') ?>
                        </div>
                        <div class="field">
                            <label for="email">Email login</label>
                            <input type="email" id="email" name="email" value="<?= e($profile['email']) ?>" maxlength="<?= ACCOUNT_EMAIL_MAX ?>" autocomplete="email" required<?= $inv('profile', 'email') ?>>
                            <?= $err('profile', 'email') ?>
                        </div>
                        <div class="field">
                            <label for="profile_current">Password saat ini <span class="acc-optional">(wajib jika mengganti email)</span></label>
                            <input type="password" id="profile_current" name="current_password" autocomplete="current-password"<?= $inv('profile', 'current_password') ?>>
                            <?= $err('profile', 'current_password') ?>
                        </div>
                        <div class="adm-form__buttons">
                            <button class="btn" type="submit">Simpan profil</button>
                        </div>
                    </form>
                </section>

                <section class="adm-card" aria-labelledby="acc-password">
                    <h2 class="adm-card__title" id="acc-password"><?= icon('lock') ?> Ganti password</h2>
                    <form class="acc-form" method="post" action="account.php" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="form" value="password">
                        <input type="text" name="username" value="<?= e($user['email']) ?>" autocomplete="username" hidden>
                        <div class="field">
                            <label for="current_password">Password saat ini</label>
                            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required<?= $inv('password', 'current_password') ?>>
                            <?= $err('password', 'current_password') ?>
                        </div>
                        <div class="field">
                            <label for="new_password">Password baru</label>
                            <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="8" maxlength="72" required<?= $inv('password', 'new_password') ?>>
<?php if ($form !== 'password' || empty($errors['new_password'])): ?>
                            <p class="field-hint">Minimal 8 karakter. Gabungkan huruf, angka, dan simbol agar sulit ditebak.</p>
<?php endif; ?>
                            <?= $err('password', 'new_password') ?>
                        </div>
                        <div class="field">
                            <label for="confirm_password">Ulangi password baru</label>
                            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required<?= $inv('password', 'confirm_password') ?>>
                            <?= $err('password', 'confirm_password') ?>
                        </div>
                        <div class="adm-form__buttons">
                            <button class="btn" type="submit">Ganti password</button>
                        </div>
                    </form>
                    <p class="adm-note">Lupa password admin tidak bisa direset lewat halaman login demi keamanan. Simpan password barumu di tempat yang aman.</p>
                </section>
            </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
