<?php
/**
 * Tata letak admin (bagian atas): <head>, sidebar menu, dan bar atas.
 * Pasangannya: includes/admin_footer.php
 *
 * Variabel yang bisa diisi sebelum include:
 *   $pageTitle     (string) judul tab browser
 *   $adminActive   (string) menu aktif: 'dashboard', 'orders', 'products', 'shipping', 'history', 'report', 'midtrans', atau 'account'
 *   $adminExtraCss (array, opsional) CSS tambahan di assets/css/
 * Membutuhkan $baseUrl (dari includes/admin_check.php).
 *
 * Menyediakan untuk halaman admin:
 *   icon($name)               ikon SVG inline (includes/icons.php)
 *   $assetHref($folder, $file) URL aset dengan nomor versi
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';

$pageTitle     = $pageTitle ?? "Admin - Bian's Cake";
$adminActive   = $adminActive ?? '';
$adminExtraCss = $adminExtraCss ?? [];
$baseUrl       = $baseUrl ?? '';
$base          = e($baseUrl);
$assets        = $base . '/assets';

/** URL aset dengan nomor versi (waktu ubah file) agar browser memuat versi terbaru. */
$assetHref = static function (string $folder, string $file) use ($assets): string {
    $file = basename($file);
    $path = dirname(__DIR__) . '/assets/' . $folder . '/' . $file;

    return $assets . '/' . $folder . '/' . e($file) . '?v=' . (is_file($path) ? filemtime($path) : 0);
};

$adminNav = [
    ['key' => 'dashboard', 'label' => 'Dashboard',         'icon' => 'dashboard', 'href' => $base . '/admin/index.php'],
    ['key' => 'orders',    'label' => 'Kelola Pesanan',    'icon' => 'clipboard', 'href' => $base . '/admin/orders/index.php'],
    ['key' => 'products',  'label' => 'Kelola Produk',     'icon' => 'package',   'href' => $base . '/admin/products/index.php'],
    ['key' => 'quota',     'label' => 'Kuota Pesanan',     'icon' => 'calendar',  'href' => $base . '/admin/quota.php'],
    ['key' => 'shipping',  'label' => 'Ongkos Kirim',      'icon' => 'truck',     'href' => $base . '/admin/shipping.php'],
    ['key' => 'history',   'label' => 'Histori Pemesanan', 'icon' => 'history',   'href' => $base . '/admin/history/index.php'],
    ['key' => 'report',    'label' => 'Laporan',           'icon' => 'chart',     'href' => $base . '/admin/report.php'],
    ['key' => 'midtrans',  'label' => 'Midtrans',          'icon' => 'wallet',    'href' => $base . '/admin/midtrans.php'],
    ['key' => 'google',    'label' => 'Login Google',      'icon' => 'login',     'href' => $base . '/admin/google.php'],
];
$adminName = trim((string) ($_SESSION['name'] ?? 'Admin'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#3A2224">
    <title><?= e($pageTitle) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Pinyon+Script&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Yeseva+One&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $assetHref('css', 'style.css') ?>">
    <link rel="stylesheet" href="<?= $assetHref('css', 'admin.css') ?>">
    <script>/* Aktifkan animasi kecuali pengguna memilih "kurangi gerakan"; pita krim digambar sekali per kunjungan */(function(d){try{if(!window.matchMedia||!matchMedia('(prefers-reduced-motion: reduce)').matches){d.classList.add('js-motion');if(!sessionStorage.getItem('bc-piped')){d.classList.add('piping-draw');sessionStorage.setItem('bc-piped','1');}}}catch(e){}})(document.documentElement);</script>
    <script src="<?= $assetHref('js', 'motion.js') ?>" defer></script>
<?php foreach ($adminExtraCss as $extraCss): ?>
    <link rel="stylesheet" href="<?= $assetHref('css', basename($extraCss)) ?>">
<?php endforeach; ?>
</head>
<body class="admin">
<a class="skip-link" href="#main">Langsung ke isi halaman</a>
<div class="admin-shell">

    <aside class="admin-side" aria-label="Menu admin">
        <div class="admin-side__brand">
            <a class="brand brand--light" href="<?= $base ?>/admin/index.php">Bian’s Cake</a>
            <span class="admin-side__role">Panel admin</span>
        </div>

        <nav class="admin-nav" aria-label="Navigasi admin">
<?php foreach ($adminNav as $item): ?>
<?php $isActive = $item['key'] === $adminActive; ?>
            <a class="admin-nav__item<?= $isActive ? ' is-active' : '' ?>" href="<?= $item['href'] ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                <?= icon($item['icon']) ?>
                <span><?= e($item['label']) ?></span>
            </a>
<?php endforeach; ?>
        </nav>

        <div class="admin-side__foot">
<?php $isAccount = $adminActive === 'account'; ?>
            <a class="admin-nav__item<?= $isAccount ? ' is-active' : '' ?>" href="<?= $base ?>/admin/account.php"<?= $isAccount ? ' aria-current="page"' : '' ?>><?= icon('user') ?><span>Akun saya</span></a>
            <a class="admin-nav__item" href="<?= $base ?>/customer/index.php" target="_blank" rel="noopener"><?= icon('store') ?><span>Lihat toko</span></a>
            <a class="admin-nav__item" href="<?= $base ?>/auth/logout.php"><?= icon('logout') ?><span>Keluar</span></a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-top">
            <a class="admin-top__account" href="<?= $base ?>/admin/account.php" title="Akun saya">
                <span class="admin-top__hello">Halo, <strong><?= e($adminName !== '' ? $adminName : 'Admin') ?></strong></span>
                <span class="admin-top__avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($adminName !== '' ? $adminName : 'A', 0, 1))) ?></span>
            </a>
        </header>

        <main class="admin-content" id="main">
