<?php
/**
 * Cara kerja Lupa Password.
 *
 *   'email'  = AMAN (dipakai sekarang): link reset dikirim ke email pelanggan. Butuh
 *              tabel password_resets (sudah ada di database/bians_cake.sql, atau jalankan
 *              database/migration_add_password_resets.sql untuk database lama) dan
 *              password SMTP di config/mail.local.php.
 *              Untuk development tanpa email sungguhan: isi 'driver' => 'log' di
 *              config/mail.local.php, link reset akan ditulis ke storage/mail.log.php.
 *   'direct' = TIDAK AMAN: siapa pun yang tahu email pelanggan bisa langsung mengganti
 *              passwordnya (tanpa email, tanpa token). JANGAN dipakai di website online.
 */

return [
    'reset_mode' => 'email',
];
