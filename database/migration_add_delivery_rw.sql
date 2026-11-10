-- ============================================================
-- Bian's Cake - Migration: kolom RW pada alamat pengiriman
-- Menambah SATU kolom pada tabel orders: delivery_rw (di sebelah delivery_rt).
-- Pesanan lama tetap valid (RW kosong).
--
-- Jalankan SATU KALI, SETELAH migration_checkout_midtrans.sql
-- (HeidiSQL: pilih database bians_cake -> File -> Load SQL file -> F9).
-- Cek dulu, hasilnya harus KOSONG:  SHOW COLUMNS FROM orders LIKE 'delivery_rw';
-- Jika muncul "Duplicate column name 'delivery_rw'", berarti sudah pernah dijalankan.
-- Membatalkan: ALTER TABLE orders DROP COLUMN delivery_rw;
-- ============================================================
USE `bians_cake`;

ALTER TABLE `orders`
  ADD COLUMN `delivery_rw` VARCHAR(10) NULL AFTER `delivery_rt`;
