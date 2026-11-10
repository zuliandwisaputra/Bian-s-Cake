-- Migrasi: tambah kolom kategori pada tabel products.
-- Jalankan SEKALI di database bians_cake yang sudah ada (instalasi baru yang
-- memakai bians_cake.sql versi terbaru TIDAK perlu menjalankan file ini).
--
-- Nilai category:
--   birthday_cake -> tampil sebagai "Birthday Cake"
--   kue_basah     -> tampil sebagai "Kue Basah"
-- Produk yang sudah ada otomatis menjadi 'birthday_cake'
-- (ubah per produk dengan UPDATE atau lewat CRUD admin nanti).
USE `bians_cake`;

ALTER TABLE `products`
  ADD COLUMN `category` ENUM('birthday_cake','kue_basah')
  NOT NULL DEFAULT 'birthday_cake' AFTER `name`,
  ADD KEY `idx_products_category` (`category`);