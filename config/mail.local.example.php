<?php
/**
 * CONTOH pengaturan email lokal (rahasia).
 *
 * Cara pakai:
 *   1. Salin file ini menjadi config/mail.local.php (di folder yang sama).
 *   2. Isi password di bawah dengan Gmail App Password yang BARU.
 * File mail.local.php otomatis diabaikan git, jadi password tidak ikut ke GitHub.
 * Hanya isi kunci yang ingin diubah; sisanya diambil dari config/mail.php.
 */

return [
    'password' => '',          // Gmail App Password (16 huruf, tanpa spasi)

    // Untuk development tanpa kirim email sungguhan (link reset ditulis ke storage/mail.log.php):
    // 'driver' => 'log',
];
