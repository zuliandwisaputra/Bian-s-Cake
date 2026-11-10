-- ============================================================
-- Bian's Cake - Migration: Checkout (tanggal, pengiriman) + pembayaran Midtrans
-- Hanya MENAMBAH kolom. Tidak ada data/kolom yang dihapus atau diubah artinya.
--   - orders   : 8 kolom baru (semua boleh kosong; pesanan lama tetap valid)
--   - payments : kolom method ditambah nilai 'MIDTRANS' + 4 kolom baru + 1 index unik
-- Jalankan SATU KALI (HeidiSQL: pilih database bians_cake -> tab Query -> F9).
-- Cek dulu hasilnya harus KOSONG:  SHOW COLUMNS FROM orders LIKE 'delivery_method';
-- Membatalkan: lihat bagian paling bawah.
-- ============================================================
USE `bians_cake`;

ALTER TABLE `orders`
  ADD COLUMN `delivery_method`   ENUM('pickup','delivery') NULL,   -- ambil sendiri / diantar
  ADD COLUMN `scheduled_date`    DATE NULL,                        -- tanggal ambil/antar (Birthday Cake)
  ADD COLUMN `recipient_name`    VARCHAR(100) NULL,                -- nama penerima / pengambil
  ADD COLUMN `contact_phone`     VARCHAR(20) NULL,
  ADD COLUMN `delivery_district` VARCHAR(60) NULL,                 -- kecamatan (Kab. Indramayu)
  ADD COLUMN `delivery_village`  VARCHAR(100) NULL,                -- desa
  ADD COLUMN `delivery_rt`       VARCHAR(10) NULL,
  ADD COLUMN `delivery_address`  VARCHAR(255) NULL;                -- jalan / patokan

ALTER TABLE `payments`
  MODIFY COLUMN `method` ENUM('QRIS','MIDTRANS') NOT NULL DEFAULT 'QRIS',
  ADD COLUMN `gateway_order_id` VARCHAR(64) NULL,                  -- order_id yang dikirim ke Midtrans
  ADD COLUMN `snap_token`       VARCHAR(64) NULL,
  ADD COLUMN `payment_type`     VARCHAR(40) NULL,                  -- qris, gopay, bank_transfer, ...
  ADD COLUMN `gateway_status`   VARCHAR(30) NULL,                  -- settlement, pending, expire, ...
  ADD UNIQUE KEY `uq_pay_gateway_order` (`gateway_order_id`);

-- ------------------------------------------------------------
-- MEMBATALKAN (hanya jika belum ada pesanan Midtrans; jalankan manual jika perlu):
--   ALTER TABLE payments DROP INDEX uq_pay_gateway_order,
--     DROP COLUMN gateway_order_id, DROP COLUMN snap_token,
--     DROP COLUMN payment_type, DROP COLUMN gateway_status,
--     MODIFY COLUMN method ENUM('QRIS') NOT NULL DEFAULT 'QRIS';
--   ALTER TABLE orders DROP COLUMN delivery_method, DROP COLUMN scheduled_date,
--     DROP COLUMN recipient_name, DROP COLUMN contact_phone, DROP COLUMN delivery_district,
--     DROP COLUMN delivery_village, DROP COLUMN delivery_rt, DROP COLUMN delivery_address;
-- ------------------------------------------------------------
