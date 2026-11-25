<?php
/**
 * Fungsi keranjang belanja.
 * Struktur kerja: $_SESSION['cart'] = [ product_id => jumlah ]
 *
 * Tamu   : keranjang hanya di session (hilang jika browser ditutup).
 * Customer login: keranjang JUGA disimpan di tabel cart_items, sehingga tetap ada setelah
 *          keluar lalu masuk lagi (atau dari perangkat lain).
 *            - cart_save($pdo)    dipanggil setiap kali isi keranjang berubah
 *            - cart_restore($pdo) dipanggil saat login: keranjang tersimpan digabung dengan
 *                                 keranjang tamu (jumlah terbesar yang dipakai)
 *          Jika tabel cart_items belum ada (database/update_database.sql belum dijalankan),
 *          keranjang tetap berjalan seperti biasa memakai session saja.
 *
 * Membutuhkan session yang sudah berjalan (includes/public_session.php).
 * Harga SELALU diambil dari database (lihat cart_lines), bukan dari input pengguna.
 * Stok juga dibaca dari database (includes/stock.php): jumlah melebihi stok menahan checkout.
 *
 * Pilih produk: pembeli mencentang produk yang ingin dipesan sekarang; yang tidak dicentang tetap
 * tersimpan di keranjang. Produk yang TIDAK dicentang dicatat di $_SESSION['cart_skip'] = [id => true],
 * jadi produk baru otomatis tercentang. Produk nonaktif/stok habis otomatis tidak dicentang.
 * Checkout dari keranjang hanya memakai produk yang dicentang (cart_selected_items).
 */

require_once __DIR__ . '/stock.php';
require_once __DIR__ . '/product_code.php';

const CART_MAX_QTY = 99;

/** Isi keranjang yang sudah dibersihkan: [product_id => jumlah 1..CART_MAX_QTY]. */
function cart_items(): array
{
    $cart = $_SESSION['cart'] ?? [];
    if (!is_array($cart)) {
        return [];
    }

    $clean = [];
    foreach ($cart as $id => $qty) {
        $id  = (int) $id;
        $qty = (int) $qty;
        if ($id >= 1 && $qty >= 1) {
            $clean[$id] = min(CART_MAX_QTY, $qty);
        }
    }

    return $clean;
}

/** Tambah produk ke keranjang. Produk yang sama menambah jumlah (maks CART_MAX_QTY). */
function cart_add(int $productId, int $quantity = 1): void
{
    if ($productId < 1 || $quantity < 1) {
        return;
    }

    $cart = cart_items();
    $cart[$productId] = min(CART_MAX_QTY, (int) ($cart[$productId] ?? 0) + $quantity);
    $_SESSION['cart'] = $cart;
    cart_select($productId, true);   // produk yang baru ditambahkan langsung tercentang
}

/** Ubah jumlah produk yang sudah ada di keranjang (dibatasi 1..CART_MAX_QTY). */
function cart_set_quantity(int $productId, int $quantity): void
{
    $cart = cart_items();
    if (!isset($cart[$productId])) {
        return;
    }

    $cart[$productId] = max(1, min(CART_MAX_QTY, $quantity));
    $_SESSION['cart'] = $cart;
}

/** Hapus satu produk dari keranjang. */
function cart_remove(int $productId): void
{
    $cart = cart_items();
    unset($cart[$productId]);
    $_SESSION['cart'] = $cart;
    cart_select($productId, true);
}

/** Kosongkan keranjang. */
function cart_clear(): void
{
    $_SESSION['cart'] = [];
    $_SESSION['cart_skip'] = [];
}

/** Daftar produk di keranjang yang TIDAK dicentang: [product_id => true]. */
function cart_skipped(): array
{
    $skip  = $_SESSION['cart_skip'] ?? [];
    $items = cart_items();
    $clean = [];
    if (is_array($skip)) {
        foreach (array_keys($skip) as $id) {
            $id = (int) $id;
            if (isset($items[$id])) {
                $clean[$id] = true;
            }
        }
    }

    return $clean;
}

/** Centang (true) atau hapus centang (false) satu produk di keranjang. */
function cart_select(int $productId, bool $selected): void
{
    $skip = cart_skipped();
    if ($selected) {
        unset($skip[$productId]);
    } elseif (isset(cart_items()[$productId])) {
        $skip[$productId] = true;
    }
    $_SESSION['cart_skip'] = $skip;
}

/** Centang atau hapus centang semua produk di keranjang. */
function cart_select_all(bool $selected): void
{
    $_SESSION['cart_skip'] = $selected ? [] : array_fill_keys(array_keys(cart_items()), true);
}

/** Isi keranjang yang dicentang saja (yang akan dipesan): [product_id => jumlah]. */
function cart_selected_items(): array
{
    return array_diff_key(cart_items(), cart_skipped());
}

/** Total jumlah barang di keranjang. */
function cart_count(): int
{
    return (int) array_sum(cart_items());
}

/** Format uang dari sen, sama dengan rupiah(): mis. "Rp. 230.000". */
function cart_money(int $cents): string
{
    return 'Rp. ' . number_format($cents / 100, 0, ',', '.');
}

/**
 * Ambil data lengkap isi keranjang dari database (harga dan status terbaru).
 * Produk yang sudah tidak ada di database otomatis dibuang dari keranjang.
 *
 * Produk nonaktif/stok habis otomatis tidak dicentang (tidak ikut dipesan).
 *
 * Hasil:
 *   lines           daftar baris: id, name, image, status, available, sold_out, stock,
 *                   over_stock, max_qty, qty, unit_cents, subtotal_cents, selected
 *   total_cents     total belanja produk yang dicentang
 *   selected_count  jumlah produk (baris) yang dicentang
 *   selected_qty    jumlah barang (pcs) yang dicentang
 *   selectable      jumlah produk yang bisa dicentang (tersedia)
 *   all_selected    true jika semua produk yang tersedia sudah dicentang
 *   has_unavailable true jika ada produk dicentang yang jumlahnya melebihi stok (menahan checkout)
 *   removed         jumlah produk yang dibuang karena sudah tidak ada
 */
function cart_lines(PDO $pdo): array
{
    $result = [
        'lines' => [], 'total_cents' => 0, 'has_unavailable' => false, 'removed' => 0,
        'selected_count' => 0, 'selected_qty' => 0, 'selectable' => 0, 'all_selected' => false,
    ];

    $items = cart_items();
    if (!$items) {
        return $result;
    }

    $ids  = array_keys($items);
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare('SELECT id, name, price, image, status' . stock_select($pdo) . product_code_select($pdo) . ' FROM products WHERE id IN (' . $in . ')');
    $stmt->execute($ids);

    $byId = [];
    foreach ($stmt->fetchAll() as $row) {
        $byId[(int) $row['id']] = $row;
    }

    $kept = [];
    $skip = cart_skipped();
    foreach ($items as $id => $qty) {
        if (!isset($byId[$id])) {
            $result['removed']++;
            continue;
        }

        $product   = $byId[$id];
        $available = stock_can_buy($product);
        $stock     = stock_of($product);
        $overStock = $available && $stock !== null && $qty > $stock;   // jumlah melebihi stok tersisa
        $unit      = (int) round(((float) $product['price']) * 100);
        $subtotal  = $unit * $qty;

        if (!$available) {
            $skip[$id] = true;   // tidak tersedia: otomatis tidak dicentang
        }
        $selected = !isset($skip[$id]);

        if ($available) {
            $result['selectable']++;
        }
        if ($selected) {
            $result['total_cents'] += $subtotal;
            $result['selected_count']++;
            $result['selected_qty'] += $qty;
            if ($overStock) {
                $result['has_unavailable'] = true;
            }
        }

        $result['lines'][] = [
            'id'             => $id,
            'name'           => (string) $product['name'],
            'url'            => product_url($product),   // alamat detail (kode acak, bukan ID)
            'image'          => (string) $product['image'],
            'status'         => $product['status'],
            'available'      => $available,
            'sold_out'       => $product['status'] === 'active' && !$available,
            'stock'          => $stock,
            'over_stock'     => $overStock,
            'max_qty'        => stock_max_qty($product, CART_MAX_QTY),
            'qty'            => $qty,
            'unit_cents'     => $unit,
            'subtotal_cents' => $subtotal,
            'selected'       => $selected,
        ];
        $kept[$id] = $qty;
    }

    $result['all_selected'] = $result['selectable'] > 0 && $result['selected_count'] === $result['selectable'];
    $_SESSION['cart_skip']  = array_intersect_key($skip, $kept);

    if ($result['removed'] > 0) {
        $_SESSION['cart'] = $kept;
        cart_save($pdo);
    }

    return $result;
}

/** ID customer yang sedang login (keranjangnya disimpan di database), atau null. */
function cart_user_id(): ?int
{
    if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
        return null;
    }

    return (int) $_SESSION['user_id'];
}

/**
 * Simpan isi keranjang session ke tabel cart_items (hanya untuk customer login).
 * Produk yang sudah dihapus dari toko otomatis dilewati.
 */
function cart_save(PDO $pdo): void
{
    $userId = cart_user_id();
    if ($userId === null) {
        return;
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM cart_items WHERE user_id = :u')->execute(['u' => $userId]);

        $insert = $pdo->prepare(
            'INSERT INTO cart_items (user_id, product_id, quantity)
             SELECT :u, id, :q FROM products WHERE id = :p'
        );
        foreach (cart_items() as $productId => $qty) {
            $insert->execute(['u' => $userId, 'p' => $productId, 'q' => $qty]);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Keranjang belum tersimpan ke database: ' . $e->getMessage());
    }
}

/**
 * Saat customer login: ambil keranjang tersimpan, gabungkan dengan keranjang tamu di session
 * (untuk produk yang sama dipakai jumlah terbesar, bukan dijumlahkan), lalu simpan lagi.
 */
function cart_restore(PDO $pdo): void
{
    $userId = cart_user_id();
    if ($userId === null) {
        return;
    }

    try {
        $stmt = $pdo->prepare('SELECT product_id, quantity FROM cart_items WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Keranjang tersimpan belum dapat dimuat: ' . $e->getMessage());
        return;
    }

    $guest  = cart_items();
    $merged = $guest;
    $skip   = cart_skipped();
    foreach ($rows as $row) {
        $id  = (int) $row['product_id'];
        $qty = max(1, min(CART_MAX_QTY, (int) $row['quantity']));
        if ($guest && !isset($guest[$id])) {
            // Tamu sudah memilih isi keranjangnya sendiri: produk lama dari akun tidak ikut tercentang
            $skip[$id] = true;
        }
        $merged[$id] = max($merged[$id] ?? 0, $qty);
    }
    $_SESSION['cart']      = $merged;
    $_SESSION['cart_skip'] = $skip;

    cart_save($pdo);
}