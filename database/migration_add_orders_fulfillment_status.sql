-- ============================================================
-- Bian's Cake - Migration: status pengerjaan pesanan
-- Menambah SATU kolom pada tabel orders: fulfillment_status.
--
--   status              = status PEMBAYARAN/pesanan (tidak diubah, dipakai Dashboard)
--   fulfillment_status  = status PENGERJAAN (hanya dipakai halaman Kelola Pesanan)
--
-- Dampak:
--   - Tidak ada kolom/data lain yang diubah atau dihapus.
--   - Semua pesanan lama otomatis bernilai 'not_started'.
--   - Query Dashboard tidak terpengaruh (tetap membaca orders.status).
--
-- Cara pakai (phpMyAdmin -> database bians_cake -> tab SQL), SATU KALI saja:
--   1) Cek dulu, hasilnya harus kosong:
--        SHOW COLUMNS FROM orders LIKE 'fulfillment_status';
--   2) Jalankan perintah ALTER di bawah.
--   3) Cek lagi, harus ada 1 baris.
-- Membatalkan: ALTER TABLE orders DROP COLUMN fulfillment_status;
-- ============================================================

ALTER TABLE orders
  ADD COLUMN fulfillment_status
    ENUM('not_started','processing','ready','completed')
    NOT NULL DEFAULT 'not_started'
    AFTER status;
