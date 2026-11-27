<?php
/**
 * CONTOH pengaturan Midtrans lokal (rahasia).
 *
 * Cara pakai:
 *   1. Salin file ini menjadi midtrans.local.php.
 *   2. Isi Server Key dan Client Key dari dashboard Midtrans
 *      (Sandbox: https://dashboard.sandbox.midtrans.com -> Settings -> Access Keys).
 * Letak file (lihat config/secrets.php):
 *   - Laragon : config/midtrans.local.php
 *   - Hosting : bianscake-secrets/midtrans.local.php, folder DI LUAR public_html (paling aman)
 * Isinya rahasia: tidak ikut GitHub, tidak disimpan di database, tidak dikirim ke browser.
 */

return [
    'server_key'    => '',     // contoh sandbox: 'SB-Mid-server-xxxxxxxxxxxx'
    'client_key'    => '',     // contoh sandbox: 'SB-Mid-client-xxxxxxxxxxxx'
    'is_production' => false,  // true hanya jika memakai kunci PRODUKSI

    // Windows/Laragon, bila muncul error SSL "certificate":
    // 'ca_bundle' => 'C:/laragon/etc/ssl/cacert.pem',
];
