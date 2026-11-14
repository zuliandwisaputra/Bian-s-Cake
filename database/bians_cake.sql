-- ============================================================
-- Bian's Cake - Database Schema LENGKAP
-- MySQL / MariaDB, engine InnoDB, charset utf8mb4
--
-- INSTALASI BARU: jalankan file ini (HeidiSQL / phpMyAdmin), lalu seed_admin.sql
--   (akun admin pertama; segera ganti passwordnya).
-- DATABASE YANG SUDAH ADA: JANGAN jalankan file ini; jalankan update_database.sql
--   (aman diulang, hanya menambah yang belum ada).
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
  `paid_at`            DATETIME NULL,                    -- waktu pembayaran diterima
  `processing_at`      DATETIME NULL,                    -- waktu kue mulai dibuat
  `ready_at`           DATETIME NULL,                    -- waktu siap diambil / diantar
  `completed_at`       DATETIME NULL,                    -- waktu pesanan selesai
  `delivery_method`    ENUM('pickup','delivery') NULL,   -- ambil sendiri / diantar
  `scheduled_date`     DATE NULL,                        -- tanggal ambil/antar (Birthday Cake)
  `recipient_name`     VARCHAR(100) NULL,                -- nama penerima / pengambil
  `contact_phone`      VARCHAR(20) NULL,
  `delivery_district`  VARCHAR(60) NULL,                 -- kecamatan (Kab. Indramayu)
  `delivery_village`   VARCHAR(100) NULL,                -- desa
  `delivery_rt`        VARCHAR(10) NULL,
  `delivery_rw`        VARCHAR(10) NULL,
  `delivery_address`   VARCHAR(255) NULL,                -- jalan / patokan
  `order_note`         VARCHAR(255) NULL,                -- catatan pembeli untuk toko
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
  `cake_message` VARCHAR(100) NULL,            -- tulisan di kue (birthday cake)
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
-- cart_items (keranjang customer login; tetap ada setelah keluar lalu masuk lagi)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cart_items` (
  `user_id`    INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity`   INT UNSIGNED NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `product_id`),
  KEY `idx_cart_product` (`product_id`),
  CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cart_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- password_resets (hanya dipakai jika Lupa Password memakai mode 'email'; token disimpan sebagai hash SHA-256)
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
