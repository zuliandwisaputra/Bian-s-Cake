<?php
/**
 * Pengaturan Midtrans (pembayaran online). JANGAN unggah file ini ke GitHub setelah diisi.
 *
 * Cara mendapatkan kunci (gratis, mode Sandbox = uang tidak sungguhan):
 *   1. Daftar di https://dashboard.sandbox.midtrans.com
 *   2. Menu Settings -> Access Keys, salin "Server Key" dan "Client Key".
 *   3. Tempel di bawah, simpan. Selesai.
 * Untuk uang sungguhan: akun Midtrans harus diverifikasi sebagai bisnis, lalu isi kunci
 * PRODUKSI dan ubah is_production menjadi true.
 *
 * server_key : rahasia, hanya dipakai server (jangan dibagikan)
 * client_key : boleh tampil di browser (dipakai popup pembayaran)
 * ca_bundle  : (opsional) path file cacert.pem bila muncul error SSL "certificate" di Windows,
 *              mis. 'C:/laragon/etc/ssl/cacert.pem'
 * snap_base / api_base : biarkan kosong (otomatis sesuai is_production)
 */

return [
    'server_key'    => '',
    'client_key'    => '',
    'is_production' => false,
    'expiry_hours'  => 24,        // batas waktu pelanggan menyelesaikan pembayaran

    'ca_bundle'     => '',
    'snap_base'     => '',
    'api_base'      => '',
];
