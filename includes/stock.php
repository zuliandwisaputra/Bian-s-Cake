<?php
/**
 * Stok produk (kolom products.stock, diatur di Admin -> Kelola Produk).
 *
 * Aturan:
 *  - Produk bisa dibeli bila statusnya Tersedia DAN stoknya > 0.
 *  - Pembeli tidak bisa memesan melebihi stok (dicek di katalog, keranjang, checkout,
 *    dan sekali lagi di server saat membuat pesanan).
 *  - Stok BERKURANG saat pembayaran diterima (Midtrans lunas / admin menerima pembayaran),
 *    tepat sekali per pesanan. Pesanan yang tidak dibayar tidak mengunci stok.
 *  - Bila database belum diperbarui (kolom stock belum ada), stok dianggap tidak dibatasi
 *    sehingga website tetap berjalan.
 */

require_once __DIR__ . '/helpers.php';

const STOCK_LOW = 3;   // "Sisa N" ditampilkan bila stok <= angka ini

if (!function_exists('stock_ready')) {
    /** Kolom products.stock sudah ada? */
    function stock_ready(PDO $pdo): bool
    {
        static $ready = null;
        if ($ready === null) {
            try {
                $ready = db_columns_exist($pdo, ['products' => ['stock']]);
            } catch (PDOException $e) {
                error_log('Gagal memeriksa kolom stok: ' . $e->getMessage());
                $ready = false;
            }
        }

        return $ready;
    }
}

if (!function_exists('stock_select')) {
    /** Potongan SELECT untuk stok: ", p.stock" atau ", NULL AS stock" bila kolom belum ada. */
    function stock_select(PDO $pdo, string $alias = ''): string
    {
        $col = ($alias !== '' ? $alias . '.' : '') . 'stock';
        return stock_ready($pdo) ? ', ' . $col . ' AS stock' : ', NULL AS stock';
    }
}

if (!function_exists('stock_of')) {
    /** Stok dari baris produk: angka, atau null = tidak dibatasi. */
    function stock_of(array $product): ?int
    {
        return (isset($product['stock']) && $product['stock'] !== null) ? max(0, (int) $product['stock']) : null;
    }
}

if (!function_exists('stock_can_buy')) {
    /** Produk bisa dibeli: status Tersedia dan stok masih ada. */
    function stock_can_buy(array $product): bool
    {
        $stock = stock_of($product);
        return ($product['status'] ?? '') === 'active' && ($stock === null || $stock > 0);
    }
}

if (!function_exists('stock_max_qty')) {
    /** Jumlah maksimal yang boleh dipesan (dibatasi stok dan batas per pesanan). */
    function stock_max_qty(array $product, int $limit): int
    {
        $stock = stock_of($product);
        return $stock === null ? $limit : min($limit, $stock);
    }
}

if (!function_exists('stock_label')) {
    /**
     * Label stok untuk pembeli: ['text' => 'Stok 8', 'class' => 'stock--ok'], atau null bila tidak dibatasi.
     * Kelas: stock--ok, stock--low (sisa sedikit), stock--out (habis).
     */
    function stock_label(array $product): ?array
    {
        $stock = stock_of($product);
        if ($stock === null) {
            return null;
        }
        if ($stock <= 0) {
            return ['text' => 'Stok habis', 'class' => 'stock--out'];
        }
        if ($stock <= STOCK_LOW) {
            return ['text' => 'Sisa ' . $stock, 'class' => 'stock--low'];
        }
        return ['text' => 'Stok ' . $stock, 'class' => 'stock--ok'];
    }
}

if (!function_exists('stock_deduct_for_order')) {
    /**
     * Kurangi stok sesuai isi pesanan. Panggil DI DALAM transaksi, tepat saat pesanan berubah
     * menjadi Dibayar (status itu hanya bisa dicapai sekali, jadi stok tidak terpotong dua kali).
     * Stok tidak pernah di bawah 0.
     */
    function stock_deduct_for_order(PDO $pdo, int $orderId): void
    {
        if (!stock_ready($pdo)) {
            return;
        }
        $pdo->prepare(
            'UPDATE products p
               JOIN (SELECT product_id, SUM(quantity) AS qty FROM order_details WHERE order_id = :id GROUP BY product_id) d
                 ON d.product_id = p.id
                SET p.stock = IF(p.stock > d.qty, p.stock - d.qty, 0)'
        )->execute(['id' => $orderId]);
    }
}
