<?php
/**
 * CONTOH pengaturan "Masuk dengan Google" (rahasia).
 *
 * Cara pakai:
 *   1. Salin file ini menjadi google.local.php.
 *   2. Isi Client ID dan Client Secret dari Google Cloud Console
 *      (langkah lengkap: docs/PANDUAN-GOOGLE-LOGIN.md).
 * Letak file (lihat config/secrets.php):
 *   - Laragon : config/google.local.php
 *   - Hosting : bianscake-secrets/google.local.php, folder DI LUAR public_html (paling aman)
 * Isinya rahasia: tidak ikut GitHub, tidak disimpan di database, tidak dikirim ke browser.
 */

return [
    'client_id'     => '',   // contoh: '1234567890-abcdef.apps.googleusercontent.com'
    'client_secret' => '',   // contoh: 'GOCSPX-xxxxxxxxxxxxxxxx'

    // Biasanya tidak perlu diisi. Isi bila alamat Redirect URI di halaman Admin -> Login Google
    // berbeda dengan yang kamu daftarkan di Google Cloud:
    // 'redirect_uri' => 'https://domainmu.com/auth/google_callback.php',

    // Windows/Laragon, bila muncul error SSL "certificate":
    // 'ca_bundle' => 'C:/laragon/etc/ssl/cacert.pem',
];
