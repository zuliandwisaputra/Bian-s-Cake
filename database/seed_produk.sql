-- Contoh data produk untuk testing katalog (HANYA data, bukan struktur tabel).
-- Jalankan SETELAH migration_add_products_category.sql (atau bians_cake.sql terbaru).
--
-- Foto produk TIDAK disediakan. Letakkan foto asli di:
--   assets/images/products/pink-cutie.jpg
--   assets/images/products/green-palm.jpg
--   assets/images/products/glamour.jpg
-- Selama file belum ada, kartu menampilkan kotak kosong (tidak ada gambar rusak).
-- Baris "Contoh ..." tidak memakai foto (image = NULL) dan hanya untuk menguji
-- filter kategori serta tampilan produk tidak tersedia. Hapus kapan saja.
USE `bians_cake`;

INSERT INTO `products` (`name`, `category`, `price`, `description`, `image`, `status`) VALUES
('Pink Cutie',                     'birthday_cake', 300000, NULL, 'pink-cutie.jpg', 'active'),
('Green Palm',                     'birthday_cake', 300000, NULL, 'green-palm.jpg', 'active'),
('Glamour',                        'birthday_cake', 300000, NULL, 'glamour.jpg',    'active'),
('Pink Cutie',                     'birthday_cake', 300000, NULL, 'pink-cutie.jpg', 'active'),
('Pink Cutie',                     'birthday_cake', 300000, NULL, 'pink-cutie.jpg', 'active'),
('Green Palm',                     'birthday_cake', 300000, NULL, 'green-palm.jpg', 'active'),
('Glamour',                        'birthday_cake', 300000, NULL, 'glamour.jpg',    'active'),
('Contoh Birthday Cake (habis)',   'birthday_cake', 300000, NULL, 'pink-cutie.jpg', 'active'),
('Contoh Kue Basah 1',             'kue_basah',      50000, NULL, 'pink-cutie.jpg',             'active'),
('Contoh Kue Basah 2',             'kue_basah',      75000, NULL, 'green-palm.jpg',             'inactive');