<?php
/**
 * Pengaturan Midtrans (pembayaran online).
 *
 * KUNCI JANGAN ditulis di file ini, karena file ini ikut ke GitHub.
 * Tulis di file .env (tidak ikut GitHub, tidak di database, tidak dikirim ke browser):
 *   MIDTRANS_SERVER_KEY=SB-Mid-server-...
 *   MIDTRANS_CLIENT_KEY=SB-Mid-client-...
 *   MIDTRANS_IS_PRODUCTION=false
 * Contoh lengkap: .env.example. Letak file .env: lihat config/secrets.php.
 *
 * Cara mendapatkan kunci (gratis, mode Sandbox = uang tidak sungguhan):
 *   1. Daftar di https://dashboard.sandbox.midtrans.com
 *   2. Menu Settings -> Access Keys, salin "Server Key" dan "Client Key".
 *   3. Tempel di file .env (MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY), simpan. Selesai.
 * Untuk uang sungguhan: akun Midtrans harus diverifikasi sebagai bisnis, lalu isi kunci
 * PRODUKSI dan ubah MIDTRANS_IS_PRODUCTION=true.
 *
 * server_key : rahasia, hanya dipakai server (jangan dibagikan)
 * client_key : boleh tampil di browser (dipakai popup pembayaran)
 * ca_bundle  : (opsional, MIDTRANS_CA_BUNDLE) path file cacert.pem bila muncul error SSL
 *              "certificate" di Windows, mis. C:/laragon/etc/ssl/cacert.pem
 * snap_base / api_base : biarkan kosong (otomatis sesuai is_production)
 */

$config = [
    'server_key'    => '',        // isi MIDTRANS_SERVER_KEY di file .env
    'client_key'    => '',        // isi MIDTRANS_CLIENT_KEY di file .env
    'is_production' => false,
    'expiry_hours'  => 24,        // batas waktu pelanggan menyelesaikan pembayaran

    'ca_bundle'     => '',
    'snap_base'     => '',
    'api_base'      => '',
];

// Kunci rahasia dibaca dari file .env (config/secrets.php).
// Tidak disimpan di database dan tidak dikirim ke browser.
require_once __DIR__ . '/secrets.php';

return bc_secret_config('midtrans', $config);
