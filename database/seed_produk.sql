-- Contoh data produk untuk testing katalog (HANYA data, bukan struktur tabel).
-- Jalankan SETELAH bians_cake.sql. Jangan dijalankan di database yang sudah berisi
-- produk asli (produk akan tercatat dua kali).
--
-- Foto contoh sudah ada di assets/images/products/:
--   pink-cutie.jpg, green-palm.jpg, glamour.jpg
-- Baris "Contoh ..." hanya untuk menguji filter kategori dan tampilan produk yang
-- tidak tersedia. Hapus kapan saja lewat menu Kelola Produk.
USE `bians_cake`;

INSERT INTO `products` (`name`, `category`, `price`, `description`, `image`, `status`) VALUES
('Pink Cutie',                   'birthday_cake', 300000, NULL, 'pink-cutie.jpg', 'active'),
('Green Palm',                   'birthday_cake', 300000, NULL, 'green-palm.jpg', 'active'),
('Glamour',                      'birthday_cake', 300000, NULL, 'glamour.jpg',    'active'),
('Contoh Birthday Cake (habis)', 'birthday_cake', 300000, NULL, 'pink-cutie.jpg', 'inactive'),
('Contoh Kue Basah 1',           'kue_basah',      50000, NULL, NULL,             'active'),
('Contoh Kue Basah 2',           'kue_basah',      75000, NULL, NULL,             'inactive');
