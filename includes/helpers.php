<?php
/**
 * Fungsi bantu umum untuk halaman customer.
 * Di-include oleh includes/header.php dan includes/navbar.php.
 */

if (!function_exists('e')) {
    /** Escape teks sebelum dicetak ke HTML. */
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('rupiah')) {
    /** Format angka menjadi "Rp. 300.000". */
    function rupiah($amount): string
    {
        return 'Rp. ' . number_format((float) $amount, 0, ',', '.');
    }
}

if (!function_exists('asset_image')) {
    /**
     * URL file gambar di assets/images/<relatif>, atau string kosong jika
     * file-nya belum ada. Dengan begini halaman tidak menampilkan gambar rusak
     * sebelum foto asli diletakkan di folder yang benar.
     *
     * Contoh: asset_image('products/pink-cutie.jpg')
     */
    function asset_image(string $relative): string
    {
        global $baseUrl;

        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if ($relative === '' || strpos($relative, '..') !== false) {
            return '';
        }

        if (!is_file(dirname(__DIR__) . '/assets/images/' . $relative)) {
            return '';
        }

        $encoded = implode('/', array_map('rawurlencode', explode('/', $relative)));

        return e(($baseUrl ?? '') . '/assets/images/' . $encoded);
    }
}