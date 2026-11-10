<?php
/**
 * Pengaturan pengiriman email (dipakai fitur Lupa Password).
 *
 * driver:
 *   'log'  = TIDAK mengirim email. Isi email (termasuk link reset) ditulis ke
 *            storage/mail.log.php. Untuk development di Laragon. JANGAN dipakai saat
 *            website sudah online, karena link reset ada di file log.
 *   'smtp' = kirim email sungguhan lewat SMTP (Gmail App Password / SMTP hosting).
 *
 * Contoh SMTP Gmail (gratis): verifikasi 2 langkah di akun Google aktif, buat
 * "App Password", lalu isi:
 *   host 'smtp.gmail.com', port 587, secure 'tls',
 *   username 'emailkamu@gmail.com', password '<App Password 16 huruf>',
 *   from_email 'emailkamu@gmail.com'.
 *
 * base_url = alamat website tanpa garis miring di akhir, dipakai untuk membuat link
 * di email, mis. 'http://localhost/Bian%27s%20Cake' atau 'https://domainkamu.com'.
 * WAJIB diisi untuk driver 'smtp' (supaya link tidak bisa dibelokkan lewat header Host).
 * Boleh kosong untuk driver 'log' (diambil dari alamat yang sedang dibuka).
 */

return [
    'driver'     => 'smtp',

    'base_url'   => 'http://localhost/Bian%27s%20Cake',

    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'secure'     => 'tls',
    'username'   => 'zuliandwisaputra17@gmail.com',
    'password'   => 'oiqugrskssdpimxm',
    'from_email' => 'zuliandwisaputra17@gmail.com',
    'from_name'  => "bians cake",
];
