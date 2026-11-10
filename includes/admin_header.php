<?php
/**
 * Tata letak admin (bagian atas): <head>, lingkaran dekorasi, sidebar, dan bar pengguna.
 * Sesuai desain Figma "Kelola Produk". Pasangannya: includes/admin_footer.php
 *
 * Variabel yang bisa diisi sebelum include:
 *   $pageTitle   (string) judul tab browser
 *   $adminActive (string) menu aktif: 'dashboard', 'orders', 'products', atau 'history'
 *   $adminVariant (string, opsional) varian tampilan, mis. 'dashboard' (kelas admin-shell--dashboard)
 *   $adminExtraCss (array, opsional) CSS tambahan di assets/css/, mis. ['admin-dashboard.css']
 * Membutuhkan $baseUrl (dari includes/admin_check.php).
 *
 * File ikon (letakkan sendiri di assets/images/icons/, SVG satu warna; warnanya
 * diatur CSS sehingga bisa putih atau pink). Bila file belum ada, ikon dilewati:
 *   admin-logo.svg, admin-dashboard.svg, admin-orders.svg, admin-products.svg,
 *   admin-history.svg, admin-logout.svg, admin-bell.svg, admin-user.svg,
 *   admin-search.svg, admin-plus.svg
 */

require_once __DIR__ . '/helpers.php';

$pageTitle   = $pageTitle ?? "Admin - Bian's Cake";
$adminActive = $adminActive ?? '';
$adminVariant  = $adminVariant ?? '';
$adminExtraCss = $adminExtraCss ?? [];
$baseUrl     = $baseUrl ?? '';
$base        = e($baseUrl);
$assets      = $base . '/assets';
$baseForCss  = implode('/', array_map('rawurlencode', explode('/', (string) $baseUrl)));

/** URL aset dengan nomor versi (waktu ubah file) agar browser memuat versi terbaru. */
$assetHref = static function (string $folder, string $file) use ($assets): string {
    $path = dirname(__DIR__) . '/assets/' . $folder . '/' . $file;

    return $assets . '/' . $folder . '/' . e($file) . '?v=' . (is_file($path) ? filemtime($path) : 0);
};

/**
 * Ikon bertinta CSS (mask). Jika file ikon belum ada: dilewati, atau (bila $reserve = true)
 * diganti kotak kosong seukuran ikon agar tata letak tetap sesuai desain.
 */
$icon = static function (string $file, string $class = '', bool $reserve = false) use ($baseForCss): string {
    $file = basename($file);
    if (!is_file(dirname(__DIR__) . '/assets/images/icons/' . $file)) {
        return $reserve ? '<span class="ai-slot ' . e($class) . '" aria-hidden="true"></span>' : '';
    }

    return '<span class="ai ' . e($class) . '" style="--ai:url(' . $baseForCss . '/assets/images/icons/' . rawurlencode($file) . ')" aria-hidden="true"></span>';
};

$adminNav = [
    ['key' => 'dashboard', 'label' => 'Dashboard',         'icon' => 'admin-dashboard.svg', 'href' => $base . '/admin/index.php'],
    ['key' => 'orders',    'label' => 'Kelola Pesanan',    'icon' => 'admin-orders.svg',    'href' => $base . '/admin/orders/index.php'],
    ['key' => 'products',  'label' => 'Kelola Produk',     'icon' => 'admin-products.svg',  'href' => $base . '/admin/products/index.php'],
    ['key' => 'history',   'label' => 'Histori Pemesanan', 'icon' => 'admin-history.svg',   'href' => $base . '/admin/history/index.php'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Gelasio:wght@400;700&family=Mukta:wght@600;700&family=Pinyon+Script&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $assetHref('css', 'style.css') ?>">
    <link rel="stylesheet" href="<?= $assetHref('css', 'admin.css') ?>">
<?php foreach ($adminExtraCss as $extraCss): ?>
    <link rel="stylesheet" href="<?= $assetHref('css', basename($extraCss)) ?>">
<?php endforeach; ?>
</head>
<body class="admin-body">
<div class="page admin-page">

    <!-- Lingkaran dekorasi atas (murni CSS) -->
    <div class="scallop" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span><span></span><span></span>
    </div>

    <div class="admin-shell<?= $adminVariant !== '' ? ' admin-shell--' . e($adminVariant) : '' ?>">

        <aside class="admin-side" aria-label="Menu admin">
            <div class="admin-side__brand">
                <?= $icon('admin-logo.svg', 'ai--logo', true) ?>
                <span class="admin-side__name">Bian’s Cake</span>
            </div>

            <nav class="admin-nav" aria-label="Navigasi admin">
<?php foreach ($adminNav as $item): ?>
<?php $isActive = $item['key'] === $adminActive; ?>
<?php if ($item['href'] === ''): ?>
                <span class="admin-nav__item is-soon" aria-disabled="true" title="Belum tersedia">
                    <?= $icon($item['icon'], '', true) ?>
                    <span><?= e($item['label']) ?></span>
                </span>
<?php else: ?>
                <a class="admin-nav__item<?= $isActive ? ' is-active' : '' ?>" href="<?= $item['href'] ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                    <?= $icon($item['icon'], '', true) ?>
                    <span><?= e($item['label']) ?></span>
                </a>
<?php endif; ?>
<?php endforeach; ?>
            </nav>

            <a class="admin-nav__item admin-side__logout" href="<?= $base ?>/auth/logout.php">
                <?= $icon('admin-logout.svg', '', true) ?>
                <span>Logout</span>
            </a>
        </aside>

        <main class="admin-main">
            <div class="admin-user" title="<?= e($_SESSION['name'] ?? 'Admin') ?>">
                <?= $icon('admin-bell.svg', 'ai--bell') ?>
                <?= $icon('admin-user.svg', 'ai--avatar') ?>
                <span class="admin-user__name">Admin</span>
            </div>

            <div class="admin-content">