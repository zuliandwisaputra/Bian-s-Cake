-- ============================================================
-- Bian's Cake - PERBARUI database yang sudah ada ke struktur terbaru
--
-- Untuk database bians_cake yang SUDAH berisi data (produk, akun, pesanan).
-- Aman dijalankan berkali-kali: hanya menambah tabel/kolom yang BELUM ada,
-- data yang sudah ada tidak diubah. (Instalasi baru cukup bians_cake.sql.)
--
-- Yang dilakukan:
--   0. products : kolom stok (produk lama diisi 10, ubah di Admin -> Kelola Produk)
--   1. orders   : kolom ongkos kirim, fulfillment_status, waktu tiap status (lacak pesanan),
--                 kolom pengiriman (termasuk RT dan RW), catatan pembeli;
--      order_details: tulisan di kue
--   2. payments : metode MIDTRANS + kolom data Midtrans
--   3. tabel cart_items (keranjang customer tetap ada setelah keluar lalu masuk lagi)
--   4. tabel password_resets (dipakai jika Lupa Password diubah ke mode 'email')
--   5. tabel shipping_rates (ongkos kirim per kecamatan, berisi tarif contoh)
--   6. MENGHAPUS tabel chats dan messages (fitur chat tidak dipakai; diganti WhatsApp)
--   7. tabel store_settings & cake_quota_dates (kuota birthday cake per tanggal,
--      diatur di Admin -> Kuota Pesanan; awalnya tidak dibatasi)
--   8. users: kolom google_sub (Masuk dengan Google)
--   9. products: kolom code (kode acak di alamat produk, menggantikan ID angka yang mudah
--      ditebak). Kode produk lama diisi otomatis oleh website saat toko dibuka.
--
-- Cara pakai:
--   HeidiSQL (Laragon): klik database bians_cake -> File -> Load SQL file -> pilih file ini -> F9.
--   phpMyAdmin (hosting): klik nama database di kiri -> tab Import -> pilih file ini -> Import/Go.
-- Database yang sedang dipilih yang diperbarui (nama database di hosting boleh berbeda).
-- Selesai jika tidak ada pesan error merah.
-- ============================================================

-- Prosedur bantu sementara: tambah kolom hanya jika belum ada
DROP PROCEDURE IF EXISTS bc_tambah_kolom;
DELIMITER $$
CREATE PROCEDURE bc_tambah_kolom(IN p_tabel VARCHAR(64), IN p_kolom VARCHAR(64), IN p_definisi VARCHAR(255))
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_tabel AND COLUMN_NAME = p_kolom
    ) THEN
        SET @bc_sql = CONCAT('ALTER TABLE `', p_tabel, '` ADD COLUMN `', p_kolom, '` ', p_definisi);
        PREPARE bc_st FROM @bc_sql;
        EXECUTE bc_st;
        DEALLOCATE PREPARE bc_st;
    END IF;
END$$
DELIMITER ;

-- 1. orders: status pengerjaan + data pengiriman
-- Stok produk (produk lama otomatis diisi 10; ubah di Admin -> Kelola Produk)
CALL bc_tambah_kolom('products', 'stock',         "INT UNSIGNED NOT NULL DEFAULT 10 AFTER `price`");
CALL bc_tambah_kolom('orders', 'shipping_fee',      "DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER `total`");
CALL bc_tambah_kolom('orders', 'fulfillment_status', "ENUM('not_started','processing','ready','completed') NOT NULL DEFAULT 'not_started' AFTER `status`");
CALL bc_tambah_kolom('orders', 'paid_at',           "DATETIME NULL AFTER `fulfillment_status`");
CALL bc_tambah_kolom('orders', 'processing_at',     "DATETIME NULL AFTER `paid_at`");
CALL bc_tambah_kolom('orders', 'ready_at',          "DATETIME NULL AFTER `processing_at`");
CALL bc_tambah_kolom('orders', 'completed_at',      "DATETIME NULL AFTER `ready_at`");
CALL bc_tambah_kolom('orders', 'delivery_method',   "ENUM('pickup','delivery') NULL AFTER `completed_at`");
CALL bc_tambah_kolom('orders', 'scheduled_date',    "DATE NULL AFTER `delivery_method`");
CALL bc_tambah_kolom('orders', 'recipient_name',    "VARCHAR(100) NULL AFTER `scheduled_date`");
CALL bc_tambah_kolom('orders', 'contact_phone',     "VARCHAR(20) NULL AFTER `recipient_name`");
CALL bc_tambah_kolom('orders', 'delivery_district', "VARCHAR(60) NULL AFTER `contact_phone`");
CALL bc_tambah_kolom('orders', 'delivery_village',  "VARCHAR(100) NULL AFTER `delivery_district`");
CALL bc_tambah_kolom('orders', 'delivery_rt',       "VARCHAR(10) NULL AFTER `delivery_village`");
CALL bc_tambah_kolom('orders', 'delivery_rw',       "VARCHAR(10) NULL AFTER `delivery_rt`");
CALL bc_tambah_kolom('orders', 'delivery_address',  "VARCHAR(255) NULL AFTER `delivery_rw`");
CALL bc_tambah_kolom('orders', 'order_note',        "VARCHAR(255) NULL AFTER `delivery_address`");
CALL bc_tambah_kolom('order_details', 'cake_message', "VARCHAR(100) NULL AFTER `price`");

-- 2. payments: metode Midtrans + data dari Midtrans
ALTER TABLE `payments` MODIFY COLUMN `method` ENUM('QRIS','MIDTRANS') NOT NULL DEFAULT 'QRIS';
CALL bc_tambah_kolom('payments', 'gateway_order_id', "VARCHAR(64) NULL");
CALL bc_tambah_kolom('payments', 'snap_token',       "VARCHAR(64) NULL AFTER `gateway_order_id`");
CALL bc_tambah_kolom('payments', 'payment_type',     "VARCHAR(40) NULL AFTER `snap_token`");
CALL bc_tambah_kolom('payments', 'gateway_status',   "VARCHAR(30) NULL AFTER `payment_type`");

-- 8. Masuk dengan Google: ID akun Google per pengguna
CALL bc_tambah_kolom('users', 'google_sub', "VARCHAR(64) NULL AFTER `role`");

-- 9. Kode acak produk untuk alamat (product_detail.php?kue=nama-kue-k7q2xm9a)
CALL bc_tambah_kolom('products', 'code', "CHAR(8) NULL AFTER `status`");

DROP PROCEDURE IF EXISTS bc_tambah_kolom;

-- Index unik gateway_order_id (hanya jika belum ada)
SET @bc_ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND INDEX_NAME = 'uq_pay_gateway_order');
SET @bc_sql := IF(@bc_ada = 0,
    'ALTER TABLE `payments` ADD UNIQUE KEY `uq_pay_gateway_order` (`gateway_order_id`)',
    'DO 0');
PREPARE bc_st FROM @bc_sql;
EXECUTE bc_st;
DEALLOCATE PREPARE bc_st;

-- Index unik google_sub (satu akun Google untuk satu pengguna; hanya jika belum ada)
SET @bc_ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uq_users_google');
SET @bc_sql := IF(@bc_ada = 0,
    'ALTER TABLE `users` ADD UNIQUE KEY `uq_users_google` (`google_sub`)',
    'DO 0');
PREPARE bc_st FROM @bc_sql;
EXECUTE bc_st;
DEALLOCATE PREPARE bc_st;

-- Index unik kode produk (tidak ada dua produk dengan kode sama; hanya jika belum ada)
SET @bc_ada := (SELECT COUNT(*) FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND INDEX_NAME = 'uq_products_code');
SET @bc_sql := IF(@bc_ada = 0,
    'ALTER TABLE `products` ADD UNIQUE KEY `uq_products_code` (`code`)',
    'DO 0');
PREPARE bc_st FROM @bc_sql;
EXECUTE bc_st;
DEALLOCATE PREPARE bc_st;

-- 3. Keranjang customer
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

-- 4. Lupa Password mode 'email' (tidak dipakai di mode 'direct', tetapi disiapkan)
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

-- 5. Ongkos kirim per kecamatan (diatur di Admin -> Ongkos Kirim)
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

-- 6. Tabel yang tidak dipakai website (fitur chat tidak pernah dibuat)
DROP TABLE IF EXISTS `messages`;
DROP TABLE IF EXISTS `chats`;

-- 7. Kuota birthday cake per tanggal (Admin -> Kuota Pesanan)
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
