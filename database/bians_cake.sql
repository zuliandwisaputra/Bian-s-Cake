products-- ============================================================
-- Bian's Cake - Database Schema (TAHAP 1)
-- MySQL / MariaDB, engine InnoDB, charset utf8mb4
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
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
  `id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `total`   DECIMAL(12,2) NOT NULL,
  `date`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status`  ENUM('pending_payment','waiting_verification','paid','payment_rejected','cancelled')
            NOT NULL DEFAULT 'pending_payment',  -- USULAN, menunggu konfirmasi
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
  `id`       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `method`   ENUM('QRIS') NOT NULL DEFAULT 'QRIS',
  `status`   ENUM('pending','waiting_verification','accepted','rejected')
             NOT NULL DEFAULT 'pending',          -- USULAN, menunggu konfirmasi
  `date`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payments_order` (`order_id`),
  CONSTRAINT `fk_payments_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- chats
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `chats` (
  `id`       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`  INT UNSIGNED NOT NULL,              -- customer
  `admin_id` INT UNSIGNED NULL,                  -- admin yang menangani (boleh kosong)
  `date`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chats_user` (`user_id`),
  KEY `idx_chats_admin` (`admin_id`),
  CONSTRAINT `fk_chats_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_chats_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- messages
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `messages` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `chat_id`     INT UNSIGNED NOT NULL,
  `sender_id`   INT UNSIGNED NOT NULL,
  `message`     TEXT NOT NULL,
  `time`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `read_status` TINYINT(1) NOT NULL DEFAULT 0,   -- 0 = belum dibaca, 1 = sudah dibaca
  PRIMARY KEY (`id`),
  KEY `idx_messages_chat` (`chat_id`),
  KEY `idx_messages_sender` (`sender_id`),
  CONSTRAINT `fk_messages_chat`
    FOREIGN KEY (`chat_id`) REFERENCES `chats` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_messages_sender`
    FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;