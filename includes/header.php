<?php
/**
 * Header halaman customer: <head> + pembuka <body>.
 *
 * Variabel yang bisa diisi sebelum include:
 *   $pageTitle (string) judul tab browser
 *   $pageCss   (array)  file CSS TAMBAHAN di assets/css/ (style.css dan site.css selalu dimuat)
 *   $pageDesc  (string) deskripsi singkat halaman (meta description)
 * Membutuhkan $baseUrl (diisi oleh includes/public_session.php).
 * Pasangannya: includes/navbar.php atau navbar_logo.php, lalu includes/footer.php
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/intro.php';

$pageTitle = $pageTitle ?? "Bian's Cake";
$pageCss   = $pageCss ?? [];
$pageDesc  = $pageDesc ?? "Bian's Cake - kue ulang tahun dan kue basah dari Balongan, Indramayu. Pesan online, antar se-Kabupaten Indramayu atau ambil di toko.";
$baseUrl   = $baseUrl ?? '';
$assets    = e($baseUrl) . '/assets';

// URL CSS/JS + nomor versi (waktu ubah file) supaya browser selalu memuat versi terbaru
$assetUrl = static function (string $folder, string $file) use ($assets): string {
    $file = basename($file);
    $path = dirname(__DIR__) . '/assets/' . $folder . '/' . $file;
    return $assets . '/' . $folder . '/' . e($file) . '?v=' . (is_file($path) ? filemtime($path) : 0);
};
$cssHref = static fn(string $file): string => $assetUrl('css', $file);

// Animasi pembuka sekali setelah pembeli masuk (includes/intro.php)
$introName = intro_take();
?>
<!DOCTYPE html>
<html lang="id"<?= $introName !== null ? ' class="has-intro"' : '' ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDesc) ?>">
    <meta name="theme-color" content="#B0275C">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Pinyon+Script&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Yeseva+One&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $cssHref('style.css') ?>">
    <link rel="stylesheet" href="<?= $cssHref('site.css') ?>">
    <script>/* Aktifkan animasi kecuali pengguna memilih "kurangi gerakan"; pita krim digambar sekali per kunjungan */(function(d){try{if(!window.matchMedia||!matchMedia('(prefers-reduced-motion: reduce)').matches){d.classList.add('js-motion');if(d.classList.contains('has-intro')){d.classList.add('intro-playing');}if(!sessionStorage.getItem('bc-piped')){d.classList.add('piping-draw');sessionStorage.setItem('bc-piped','1');}}}catch(e){}})(document.documentElement);</script>
    <script src="<?= $assetUrl('js', 'motion.js') ?>" defer></script>
    <script src="<?= $assetUrl('js/vendor', 'motion-lite.min.js') ?>" defer></script>
    <script src="<?= $assetUrl('js', 'motion-dev.js') ?>" defer></script>
    <script src="<?= $assetUrl('js', 'nav.js') ?>" defer></script>
<?php foreach ($pageCss as $cssFile): ?>
    <link rel="stylesheet" href="<?= $cssHref($cssFile) ?>">
<?php endforeach; ?>
</head>
<body>
<?php if ($introName !== null) { intro_render($introName); } ?>
<a class="skip-link" href="#main">Langsung ke isi halaman</a>
<div class="page">
