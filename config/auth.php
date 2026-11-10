<?php
/**
 * Cara kerja Lupa Password.
 *
 *   'direct' = DIPAKAI SEKARANG: pelanggan mengisi email; jika terdaftar langsung diarahkan
 *              ke halaman membuat password baru (berlaku 10 menit). Tanpa email, tanpa token,
 *              tidak butuh App Password / SMTP.
 *              RISIKO: siapa pun yang tahu email seorang pelanggan bisa mengganti password
 *              pelanggan itu. Akun admin TIDAK bisa direset lewat cara ini.
 *   'email'  = lebih aman: link reset sekali pakai dikirim ke email pelanggan. Butuh tabel
 *              password_resets dan password SMTP di config/mail.local.php
 *              (lihat config/mail.local.example.php).
 */

return [
    'reset_mode' => 'direct',
];
