<?php
/**
 * TEMPAT MENYIMPAN KUNCI RAHASIA
 * (Server Key Midtrans, Client Secret Google, password database, password email).
 *
 * Aturan:
 *   - TIDAK di kode yang ikut GitHub  -> file *.local.php tercantum di .gitignore
 *   - TIDAK di database               -> bila database bocor atau diekspor, kunci tidak ikut
 *   - TIDAK dikirim ke browser        -> hanya dibaca kode PHP di server; halaman admin pun
 *                                        hanya menampilkan "sudah diisi" atau "belum"
 *
 * File rahasia <nama>.local.php dicari berurutan:
 *   1. Folder "bianscake-secrets" DI LUAR folder website (disarankan saat online):
 *        /home/namaakun/bianscake-secrets/midtrans.local.php   <- tidak punya alamat web
 *        /home/namaakun/public_html/...                         <- website
 *      Folder di luar public_html tidak bisa dibuka dari browser sama sekali.
 *   2. Folder config/ di dalam website (praktis untuk Laragon). Tetap terlindungi:
 *      .htaccess menolak akses ke config/ (404), dan file .php yang dibuka lewat browser
 *      dijalankan oleh PHP, bukan ditampilkan isinya.
 * Contoh isi tiap file: config/<nama>.local.example.php.
 */

if (!function_exists('bc_secrets_dir')) {
    /** Folder rahasia di luar folder website: <folder induk website>/bianscake-secrets */
    function bc_secrets_dir(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bianscake-secrets';
    }
}

if (!function_exists('bc_secret_file')) {
    /** Lokasi file rahasia yang dipakai (mis. 'midtrans' -> .../midtrans.local.php), atau null. */
    function bc_secret_file(string $name): ?string
    {
        foreach ([bc_secrets_dir(), __DIR__] as $dir) {
            $file = $dir . DIRECTORY_SEPARATOR . $name . '.local.php';
            // @ : sebagian hosting (open_basedir) melarang memeriksa folder tertentu
            if (@is_file($file)) {
                return $file;
            }
        }
        return null;
    }
}

if (!function_exists('bc_secret_config')) {
    /** Pengaturan bawaan digabung dengan isi file rahasia (bila ada). */
    function bc_secret_config(string $name, array $defaults): array
    {
        $file = bc_secret_file($name);
        if ($file !== null) {
            $local = require $file;
            if (is_array($local)) {
                return array_merge($defaults, $local);
            }
        }
        return $defaults;
    }
}

if (!function_exists('bc_is_local_host')) {
    /** Website sedang dibuka di komputer sendiri (Laragon)? */
    function bc_is_local_host(): bool
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        return preg_match('/^(localhost|127\.0\.0\.1|\[::1\]|[a-z0-9.-]+\.test)(:\d+)?$/', $host) === 1;
    }
}

if (!function_exists('bc_secret_place')) {
    /**
     * Untuk halaman admin: letak file rahasia tanpa menampilkan isi maupun path lengkapnya.
     * 'outside' = di luar folder website, 'config' = config/ di dalam website, 'none' = belum ada.
     */
    function bc_secret_place(string $name): string
    {
        $file = bc_secret_file($name);
        if ($file === null) {
            return 'none';
        }
        return strpos($file, bc_secrets_dir()) === 0 ? 'outside' : 'config';
    }
}
