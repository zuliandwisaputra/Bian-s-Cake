<?php
/**
 * CONTOH pengaturan email lokal (rahasia).
 *
 * Cara pakai:
 *   1. Salin file ini menjadi mail.local.php.
 *   2. Isi password di bawah dengan Gmail App Password yang BARU.
 * Letak file (lihat config/secrets.php):
 *   - Laragon : config/mail.local.php
 *   - Hosting : bianscake-secrets/mail.local.php, folder DI LUAR public_html (paling aman)
 * Isinya rahasia: tidak ikut GitHub, tidak disimpan di database, tidak dikirim ke browser.
 * Hanya isi kunci yang ingin diubah; sisanya diambil dari config/mail.php.
 */

return [
    'password' => '',          // Gmail App Password (16 huruf, tanpa spasi)

    // Untuk development tanpa kirim email sungguhan (link reset ditulis ke storage/mail.log.php):
    // 'driver' => 'log',
];
