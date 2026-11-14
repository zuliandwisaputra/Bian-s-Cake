-- Akun admin awal untuk testing (HANYA data, tidak mengubah struktur tabel)
-- Email    : admin@bianscake.com
-- Password : Admin123!   (ganti setelah testing)
-- Jalankan pada database yang sedang dipilih (HeidiSQL: klik database dulu; phpMyAdmin: pilih database lalu Import)

INSERT INTO `users` (`name`, `email`, `password`, `role`)
VALUES (
  'Admin Bian',
  'admin@bianscake.com',
  '$2y$10$Rdp2L8DeYWvhRY8dzeuAeupYY/PLV4VLFAkLV0IhWIiOrTMsTHnSu',
  'admin'
);