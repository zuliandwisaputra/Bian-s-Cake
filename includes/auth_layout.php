<?php
/**
 * Tata letak bersama halaman akun (auth/login.php, register.php, forgot_password.php,
 * reset_password.php): panel merek di kiri (foto + tagline), formulir di kanan.
 * Di HP panel merek menjadi strip ringkas di atas.
 *
 *   auth_layout_start('Masuk - Bian\'s Cake', ['back' => '../customer/index.php', 'back_label' => 'Kembali ke menu']);
 *   ... isi kartu formulir ...
 *   auth_layout_end();
 * Path aset relatif terhadap folder auth/.
 */

require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/helpers.php';   // HERO_IMAGE: foto banner yang sama dengan beranda

if (!function_exists('auth_asset')) {
    /** URL aset (relatif dari auth/) + nomor versi agar browser memuat versi terbaru. */
    function auth_asset(string $path): string
    {
        $file = dirname(__DIR__) . '/assets/' . $path;
        return '../assets/' . $path . '?v=' . (is_file($file) ? filemtime($file) : 0);
    }
}

if (!function_exists('auth_layout_start')) {
    function auth_layout_start(string $title, array $opts = []): void
    {
        $h       = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $back    = (string) ($opts['back'] ?? '../customer/index.php');
        $label   = (string) ($opts['back_label'] ?? 'Kembali ke menu');
        $extra   = (array) ($opts['head'] ?? []);
        $hasHero = is_file(dirname(__DIR__) . '/assets/images/' . HERO_IMAGE);
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $h($title) ?></title>
    <meta name="theme-color" content="#B0275C">
<?php foreach ($extra as $line): ?>
    <?= $line ?>

<?php endforeach; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Pinyon+Script&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Yeseva+One&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h(auth_asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= $h(auth_asset('css/auth.css')) ?>">
    <script>/* Aktifkan animasi kecuali pengguna memilih "kurangi gerakan"; pita krim digambar sekali per kunjungan */(function(d){try{if(!window.matchMedia||!matchMedia('(prefers-reduced-motion: reduce)').matches){d.classList.add('js-motion');if(!sessionStorage.getItem('bc-piped')){d.classList.add('piping-draw');sessionStorage.setItem('bc-piped','1');}}}catch(e){}})(document.documentElement);</script>
    <script src="<?= $h(auth_asset('js/motion.js')) ?>" defer></script>
    <script src="<?= $h(auth_asset('js/vendor/motion-lite.min.js')) ?>" defer></script>
    <script src="<?= $h(auth_asset('js/motion-dev.js')) ?>" defer></script>
</head>
<body class="auth">
<a class="skip-link" href="#main">Langsung ke formulir</a>
<div class="auth__shell">
    <aside class="auth__brand">
        <a class="brand brand--light" href="../customer/index.php">Bian’s Cake</a>
<?php if ($hasHero): ?>
        <figure class="auth__photo">
            <img src="<?= $h(auth_asset('images/' . HERO_IMAGE)) ?>" alt="" width="360" height="450">
        </figure>
<?php endif; ?>
        <div class="auth__tagline">
            <p class="script">Baked with Poetic Simplicity</p>
            <p>Sentuhan klasik kue basah dan cantiknya kue ulang tahun, dibuat khusus untukmu.</p>
        </div>
        <div class="piping auth__piping" aria-hidden="true"></div>
    </aside>

    <main class="auth__main" id="main">
        <div class="auth__inner">
            <a class="back-link" href="<?= $h($back) ?>"><?= icon('arrow-left', 'ico--sm') ?> <?= $h($label) ?></a>
<?php
    }
}

if (!function_exists('auth_layout_end')) {
    function auth_layout_end(): void
    {
        ?>
        </div>
    </main>
</div>
</body>
</html>
<?php
    }
}
