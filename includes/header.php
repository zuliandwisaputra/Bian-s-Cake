<?php
/**
 * Header halaman customer: <head> + pembuka <body>.
 *
 * Variabel yang bisa diisi sebelum include:
 *   $pageTitle (string) judul tab browser
 *   $pageCss   (array)  file CSS tambahan di assets/css/, mis. ['customer.css']
 * Membutuhkan $baseUrl (diisi oleh includes/public_session.php).
 * Pasangannya: includes/footer.php
 */

require_once __DIR__ . '/helpers.php';

$pageTitle = $pageTitle ?? "Bian's Cake";
$pageCss   = $pageCss ?? [];
$baseUrl   = $baseUrl ?? '';
$assets    = e($baseUrl) . '/assets';

// URL CSS + nomor versi (waktu ubah file) supaya browser selalu memuat CSS terbaru
$cssHref = static function (string $file) use ($assets): string {
    $file = basename($file);
    $path = dirname(__DIR__) . '/assets/css/' . $file;
    return $assets . '/css/' . e($file) . '?v=' . (is_file($path) ? filemtime($path) : 0);
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Gelasio:wght@400;700&family=Pinyon+Script&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $cssHref('style.css') ?>">
    <link rel="stylesheet" href="<?= $cssHref('footer.css') ?>">
<?php foreach ($pageCss as $cssFile): ?>
    <link rel="stylesheet" href="<?= $cssHref($cssFile) ?>">
<?php endforeach; ?>
</head>
<body>
<div class="page">