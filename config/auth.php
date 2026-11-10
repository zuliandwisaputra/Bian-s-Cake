<?php
/**
 * Cara kerja Lupa Password.
 *
 *   'direct' = SEDERHANA: pelanggan mengisi email; jika terdaftar langsung diarahkan
 *              ke halaman membuat password baru. Tanpa email, tanpa token.
 *              CATATAN: siapa pun yang tahu email pelanggan bisa mengganti passwordnya.
 *              Cukup untuk tahap awal/pengembangan. Akun admin TIDAK bisa direset
 *              lewat cara ini.
 *   'email'  = AMAN: link reset dikirim ke email pelanggan (perlu config/mail.php
 *              dan tabel password_resets). Disarankan sebelum website dipakai umum.
 */

return [
    'reset_mode' => 'direct',
];
