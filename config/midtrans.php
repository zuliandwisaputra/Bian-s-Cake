<?php
/**
 * Pengaturan Midtrans (pembayaran online).
 *
 * KUNCI JANGAN ditulis di file ini, karena file ini ikut ke GitHub.
 * Tulis di config/midtrans.local.php (otomatis diabaikan git). Contoh isinya ada di
 * config/midtrans.local.example.php: salin file itu menjadi midtrans.local.php lalu isi.
 * Nilai di midtrans.local.php menimpa nilai di bawah.
 *
 * Cara mendapatkan kunci (gratis, mode Sandbox = uang tidak sungguhan):
 *   1. Daftar di https://dashboard.sandbox.midtrans.com
 *   2. Menu Settings -> Access Keys, salin "Server Key" dan "Client Key".
 *   3. Tempel di config/midtrans.local.php, simpan. Selesai.
 * Untuk uang sungguhan: akun Midtrans harus diverifikasi sebagai bisnis, lalu isi kunci
 * PRODUKSI dan ubah is_production menjadi true.
 *
 * server_key : rahasia, hanya dipakai server (jangan dibagikan)
 * client_key : boleh tampil di browser (dipakai popup pembayaran)
 * ca_bundle  : (opsional) path file cacert.pem bila muncul error SSL "certificate" di Windows,
 *              mis. 'C:/laragon/etc/ssl/cacert.pem'
 * snap_base / api_base : biarkan kosong (otomatis sesuai is_production)
 */

$config = [
    'server_key'    => '',        // isi di config/midtrans.local.php
    'client_key'    => '',        // isi di config/midtrans.local.php
    'is_production' => false,
    'expiry_hours'  => 24,        // batas waktu pelanggan menyelesaikan pembayaran

    'ca_bundle'     => '',
    'snap_base'     => '',
    'api_base'      => '',
];

// Kunci rahasia dibaca dari midtrans.local.php: di folder bianscake-secrets (di luar folder
// website) atau di config/. Tidak disimpan di database dan tidak dikirim ke browser.
require_once __DIR__ . '/secrets.php';

return bc_secret_config('midtrans', $config);
