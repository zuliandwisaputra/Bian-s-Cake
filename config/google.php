<?php
/**
 * Pengaturan "Masuk dengan Google" (Google OAuth 2.0 / OpenID Connect).
 *
 * KUNCI JANGAN ditulis di file ini, karena file ini ikut ke GitHub.
 * Tulis di config/google.local.php (otomatis diabaikan git). Contoh isinya ada di
 * config/google.local.example.php: salin file itu menjadi google.local.php lalu isi.
 * Nilai di google.local.php menimpa nilai di bawah.
 *
 * Cara mendapatkan Client ID dan Client Secret (gratis): docs/PANDUAN-GOOGLE-LOGIN.md
 * Status dan alamat Redirect URI yang harus didaftarkan: Admin -> Login Google.
 *
 * client_id     : "xxxxxxxx.apps.googleusercontent.com"
 * client_secret : rahasia ("GOCSPX-..."), hanya dipakai server, jangan dibagikan
 * redirect_uri  : kosongkan = otomatis {alamat website}/auth/google_callback.php.
 *                 Isi hanya bila alamat yang terdeteksi berbeda dari yang didaftarkan di Google.
 * ca_bundle     : (opsional) path cacert.pem bila muncul error SSL "certificate" di Windows,
 *                 mis. 'C:/laragon/etc/ssl/cacert.pem'. Kosong = ikut ca_bundle Midtrans (bila ada).
 * auth_url / token_url : biarkan kosong (alamat resmi Google).
 * Tombol "Masuk dengan Google" baru muncul bila client_id dan client_secret sudah diisi.
 */

$config = [
    'client_id'     => '',   // isi di config/google.local.php
    'client_secret' => '',   // isi di config/google.local.php
    'redirect_uri'  => '',
    'ca_bundle'     => '',
    'auth_url'      => '',
    'token_url'     => '',
];

// Kunci rahasia dibaca dari google.local.php: di folder bianscake-secrets (di luar folder
// website) atau di config/. Tidak disimpan di database dan tidak dikirim ke browser.
require_once __DIR__ . '/secrets.php';

return bc_secret_config('google', $config);
