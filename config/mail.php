<?php
/**
 * Pengaturan pengiriman email (dipakai fitur Lupa Password).
 *
 * RAHASIA (password SMTP) JANGAN ditulis di file ini, karena file ini ikut ke GitHub.
 * Tulis di config/mail.local.php (otomatis diabaikan git). Contoh isinya ada di
 * config/mail.local.example.php: salin file itu menjadi mail.local.php lalu isi.
 * Nilai di mail.local.php menimpa nilai di bawah.
 *
 * driver:
 *   'log'  = TIDAK mengirim email. Isi email (termasuk link reset) ditulis ke
 *            storage/mail.log.php. Untuk development di Laragon. JANGAN dipakai saat
 *            website sudah online, karena link reset ada di file log.
 *   'smtp' = kirim email sungguhan lewat SMTP (Gmail App Password / SMTP hosting).
 *
 * Contoh SMTP Gmail (gratis): verifikasi 2 langkah di akun Google aktif, buat
 * "App Password", lalu isi di mail.local.php:
 *   'password' => '<App Password 16 huruf>'
 *
 * base_url = alamat website tanpa garis miring di akhir, dipakai untuk membuat link
 * di email, mis. 'http://localhost/Bian%27s%20Cake' atau 'https://domainkamu.com'.
 * WAJIB diisi untuk driver 'smtp' (supaya link tidak bisa dibelokkan lewat header Host).
 * Boleh kosong untuk driver 'log' (diambil dari alamat yang sedang dibuka).
 */

$config = [
    'driver'     => 'smtp',

    'base_url'   => 'http://localhost/Bian%27s%20Cake',

    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'secure'     => 'tls',
    'username'   => 'zuliandwisaputra17@gmail.com',
    'password'   => '',   // isi di config/mail.local.php, BUKAN di sini
    'from_email' => 'zuliandwisaputra17@gmail.com',
    'from_name'  => "Bian's Cake",
];

// Kunci rahasia dibaca dari mail.local.php: di folder bianscake-secrets (di luar folder
// website) atau di config/. Tidak disimpan di database dan tidak dikirim ke browser.
require_once __DIR__ . '/secrets.php';

return bc_secret_config('mail', $config);
