-- ============================================================
-- Bian's Cake - Database Schema LENGKAP
-- MySQL / MariaDB, engine InnoDB, charset utf8mb4
--
-- INSTALASI BARU: cukup jalankan file ini (HeidiSQL / phpMyAdmin), lalu
--   seed_admin.sql (akun admin) dan, bila perlu, seed_produk.sql (contoh produk).
--   File migration_*.sql TIDAK perlu dijalankan, karena isinya sudah ada di sini.
--
-- DATABASE LAMA (dibuat sebelum file ini diperbarui): jangan jalankan file ini;
--   jalankan migration_*.sql yang belum pernah dijalankan:
--     migration_add_password_resets.sql          (tabel password_resets)
--     migration_add_orders_fulfillment_status.sql (kolom orders.fulfillment_status)
--     migration_checkout_midtrans.sql            (kolom pengiriman + Midtrans)
--     migration_add_delivery_rw.sql              (kolom RW alamat pengiriman)
-- ============================================================

CREATE DATABASE IF NOT EXISTS `bians_cake`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `bians_cake`;

-- ------------------------------------------------------------
-- users
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`     VARCHAR(100) NOT NULL,
  `email`    VARCHAR(150) NOT NULL,
  `password` VARCHAR(255) NOT NULL,              -- hasil password_hash()
  `role`     ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- products
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(150) NOT NULL,
  `category`    ENUM('birthday_cake','kue_basah') NOT NULL DEFAULT 'birthday_cake',
  `price`       DECIMAL(12,2) NOT NULL,
  `description` TEXT NULL,
  `image`       VARCHAR(255) NULL,               -- nama file di assets/images/products/
  `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  KEY `idx_products_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- orders
--   status             = status pesanan/pembayaran (dipakai Dashboard)
--   fulfillment_status = status pengerjaan (Kelola Pesanan)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
  `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`            INT UNSIGNED NOT NULL,
  `total`              DECIMAL(12,2) NOT NULL,
  `date`               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status`             ENUM('pending_payment','waiting_verification','paid','payment_rejected','cancelled')
                       NOT NULL DEFAULT 'pending_payment',
  `fulfillment_status` ENUM('not_started','processing','ready','completed')
                       NOT NULL DEFAULT 'not_started',
  `delivery_method`    ENUM('pickup','delivery') NULL,   -- ambil sendiri / diantar
  `scheduled_date`     DATE NULL,                        -- tanggal ambil/antar (Birthday Cake)
  `recipient_name`     VARCHAR(100) NULL,                -- nama penerima / pengambil
  `contact_phone`      VARCHAR(20) NULL,
  `delivery_district`  VARCHAR(60) NULL,                 -- kecamatan (Kab. Indramayu)
  `delivery_village`   VARCHAR(100) NULL,                -- desa
  `delivery_rt`        VARCHAR(10) NULL,
  `delivery_rw`        VARCHAR(10) NULL,
  `delivery_address`   VARCHAR(255) NULL,                -- jalan / patokan
  PRIMARY KEY (`id`),
  KEY `idx_orders_user` (`user_id`),
  CONSTRAINT `fk_orders_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- order_details
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_details` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`   INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity`   INT UNSIGNED NOT NULL,
  `price`      DECIMAL(12,2) NOT NULL,           -- harga saat transaksi
  PRIMARY KEY (`id`),
  KEY `idx_od_order` (`order_id`),
  KEY `idx_od_product` (`product_id`),
  CONSTRAINT `fk_od_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_od_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- payments
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`         INT UNSIGNED NOT NULL,
  `method`           ENUM('QRIS','MIDTRANS') NOT NULL DEFAULT 'QRIS',
  `status`           ENUM('pending','waiting_verification','accepted','rejected')
                     NOT NULL DEFAULT 'pending',
  `date`             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `gateway_order_id` VARCHAR(64) NULL,           -- order_id yang dikirim ke Midtrans
  `snap_token`       VARCHAR(64) NULL,
  `payment_type`     VARCHAR(40) NULL,           -- qris, gopay, bank_transfer, ...
  `gateway_status`   VARCHAR(30) NULL,           -- settlement, pending, expire, ...
  PRIMARY KEY (`id`),
  KEY `idx_payments_order` (`order_id`),
  UNIQUE KEY `uq_pay_gateway_order` (`gateway_order_id`),
  CONSTRAINT `fk_payments_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- password_resets (Lupa Password; token hanya disimpan sebagai hash SHA-256)
-- ------------------------------------------------------------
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
