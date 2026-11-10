-- ============================================================
-- Bian's Cake - Migration: fitur Lupa Password (link reset via email)
-- Menambah SATU tabel baru: password_resets. Tabel lain TIDAK diubah.
-- Token TIDAK disimpan mentah, hanya hash SHA-256-nya.
--
-- Cara pakai (HeidiSQL / phpMyAdmin -> database bians_cake), SATU KALI:
--   Jalankan perintah di bawah. Aman diulang (IF NOT EXISTS).
-- Membatalkan: DROP TABLE password_resets;
-- ============================================================
USE `bians_cake`;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at`    DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `ip`         VARCHAR(45) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pr_token` (`token_hash`),
  KEY `idx_pr_user` (`user_id`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
