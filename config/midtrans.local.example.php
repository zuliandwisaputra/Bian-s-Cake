<?php
/**
 * CONTOH pengaturan Midtrans lokal (rahasia).
 *
 * Cara pakai:
 *   1. Salin file ini menjadi config/midtrans.local.php (di folder yang sama).
 *   2. Isi Server Key dan Client Key dari dashboard Midtrans
 *      (Sandbox: https://dashboard.sandbox.midtrans.com -> Settings -> Access Keys).
 * File midtrans.local.php otomatis diabaikan git, jadi kunci tidak ikut ke GitHub.
 */

return [
    'server_key'    => '',     // contoh sandbox: 'SB-Mid-server-xxxxxxxxxxxx'
    'client_key'    => '',     // contoh sandbox: 'SB-Mid-client-xxxxxxxxxxxx'
    'is_production' => false,  // true hanya jika memakai kunci PRODUKSI

    // Windows/Laragon, bila muncul error SSL "certificate":
    // 'ca_bundle' => 'C:/laragon/etc/ssl/cacert.pem',
];
