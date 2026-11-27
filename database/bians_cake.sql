-- ============================================================
-- Bian's Cake - Database Schema LENGKAP
-- MySQL / MariaDB, engine InnoDB, charset utf8mb4
--
-- INSTALASI BARU: jalankan file ini (HeidiSQL / phpMyAdmin), lalu seed_admin.sql
--   (akun admin pertama; segera ganti passwordnya).
-- DATABASE YANG SUDAH ADA: JANGAN jalankan file ini; jalankan update_database.sql
--   (aman diulang, hanya menambah yang belum ada).
-- ============================================================

-- Untuk HOSTING (phpMyAdmin): hapus baris CREATE DATABASE ... sampai USE `bians_cake`; di bawah,
-- lalu impor file ini ke database yang sudah dibuat di panel hosting.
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
  `google_sub` VARCHAR(64) NULL,                   -- ID akun Google (Masuk dengan Google)
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_google` (`google_sub`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- products
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(150) NOT NULL,
  `category`    ENUM('birthday_cake','kue_basah') NOT NULL DEFAULT 'birthday_cake',
  `price`       DECIMAL(12,2) NOT NULL,
  `stock`       INT UNSIGNED NOT NULL DEFAULT 10,  -- stok; berkurang saat pesanan dibayar
  `description` TEXT NULL,
  `image`       VARCHAR(255) NULL,               -- nama file di assets/images/products/
  `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `code`        CHAR(8) NULL,                    -- kode acak untuk alamat produk (product_detail.php?kue=...),
                                                 -- diisi otomatis oleh website; ID angka tidak tampil di alamat
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_code` (`code`),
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
  `shipping_fee`       DECIMAL(12,2) NOT NULL DEFAULT 0, -- ongkos kirim (sudah termasuk di total)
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
-- shipping_rates (ongkos kirim per kecamatan, diatur di Admin -> Ongkos Kirim)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `shipping_rates` (
  `district`   VARCHAR(60) NOT NULL,                  -- kecamatan (sama dengan CO_DISTRICTS)
  `fee`        DECIMAL(12,2) NOT NULL DEFAULT 0,      -- ongkos kirim (Rp); 0 = gratis ongkir
  `is_active`  TINYINT(1) NOT NULL DEFAULT 1,         -- 0 = belum melayani antar ke kecamatan ini
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`district`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tarif awal (CONTOH, ubah di Admin -> Ongkos Kirim). Kecamatan yang sudah ada dilewati,
-- jadi tarif yang sudah diubah admin tidak ditimpa (tanpa pesan peringatan).
INSERT INTO `shipping_rates` (`district`, `fee`) VALUES
  ('Anjatan', 25000),
  ('Arahan', 15000),
  ('Balongan', 10000),
  ('Bangodua', 25000),
  ('Bongas', 25000),
  ('Cantigi', 25000),
  ('Cikedung', 25000),
  ('Gabuswetan', 25000),
  ('Gantar', 25000),
  ('Haurgeulis', 25000),
  ('Indramayu', 15000),
  ('Jatibarang', 15000),
  ('Juntinyuat', 15000),
  ('Kandanghaur', 25000),
  ('Karangampel', 15000),
  ('Kedokan Bunder', 25000),
  ('Kertasemaya', 25000),
  ('Krangkeng', 25000),
  ('Kroya', 25000),
  ('Lelea', 25000),
  ('Lohbener', 15000),
  ('Losarang', 25000),
  ('Pasekan', 15000),
  ('Patrol', 25000),
  ('Sindang', 15000),
  ('Sliyeg', 15000),
  ('Sukagumiwang', 25000),
  ('Sukra', 25000),
  ('Terisi', 25000),
  ('Tukdana', 25000),
  ('Widasari', 25000)
ON DUPLICATE KEY UPDATE `district` = `district`;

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

-- ------------------------------------------------------------
-- Kuota birthday cake per tanggal (Admin -> Kuota Pesanan)
--   store_settings   : pengaturan toko, mis. cake_quota_default (0 = tidak dibatasi)
--   cake_quota_dates : kuota khusus per tanggal (0 = tutup)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `store_settings` (
  `name`       VARCHAR(50)  NOT NULL,                 -- mis. cake_quota_default
  `value`      VARCHAR(255) NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cake_quota_dates` (
  `quota_date` DATE NOT NULL,                         -- tanggal ambil/antar
  `max_cakes`  SMALLINT UNSIGNED NOT NULL,            -- 0 = toko tutup (tidak menerima birthday cake)
  `note`       VARCHAR(100) NULL,                     -- mis. "Libur Lebaran"
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`quota_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
