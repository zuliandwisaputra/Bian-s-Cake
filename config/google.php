<?php
/**
 * Pengaturan "Masuk dengan Google" (Google OAuth 2.0 / OpenID Connect).
 *
 * KUNCI JANGAN ditulis di file ini, karena file ini ikut ke GitHub.
 * Tulis di file .env (tidak ikut GitHub, tidak di database, tidak dikirim ke browser):
 *   GOOGLE_CLIENT_ID=xxxxxxxx.apps.googleusercontent.com
 *   GOOGLE_CLIENT_SECRET=GOCSPX-...
 * Contoh lengkap: .env.example. Letak file .env: lihat config/secrets.php.
 *
 * Cara mendapatkan Client ID dan Client Secret (gratis): docs/PANDUAN-GOOGLE-LOGIN.md
 * Redirect URI yang didaftarkan di Google Cloud: <alamat website>/auth/google_callback.php
 * (lihat docs/PANDUAN-GOOGLE-LOGIN.md bagian 2).
 *
 * client_id     : "xxxxxxxx.apps.googleusercontent.com"
 * client_secret : rahasia ("GOCSPX-..."), hanya dipakai server, jangan dibagikan
 * redirect_uri  : (GOOGLE_REDIRECT_URI) kosongkan = otomatis {alamat website}/auth/google_callback.php.
 *                 Isi hanya bila alamat yang terdeteksi berbeda dari yang didaftarkan di Google.
 * ca_bundle     : (opsional, GOOGLE_CA_BUNDLE) path cacert.pem bila muncul error SSL di Windows,
 *                 mis. C:/laragon/etc/ssl/cacert.pem. Kosong = ikut MIDTRANS_CA_BUNDLE (bila ada).
 * auth_url / token_url : biarkan kosong (alamat resmi Google).
 * Tombol "Masuk dengan Google" baru muncul bila client_id dan client_secret sudah diisi.
 */

$config = [
    'client_id'     => '',   // isi GOOGLE_CLIENT_ID di file .env
    'client_secret' => '',   // isi GOOGLE_CLIENT_SECRET di file .env
    'redirect_uri'  => '',
    'ca_bundle'     => '',
    'auth_url'      => '',
    'token_url'     => '',
];

// Kunci rahasia dibaca dari file .env (config/secrets.php).
// Tidak disimpan di database dan tidak dikirim ke browser.
require_once __DIR__ . '/secrets.php';

return bc_secret_config('google', $config);
