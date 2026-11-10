<?php
/**
 * Fungsi keranjang belanja (disimpan di session, tanpa tabel database).
 * Struktur: $_SESSION['cart'] = [ product_id => jumlah ]
 *
 * Membutuhkan session yang sudah berjalan (includes/public_session.php atau auth_check.php).
 * Dipakai oleh customer/cart_add.php, cart_update.php, cart_checkout.php, dan cart.php.
 * Harga SELALU diambil dari database (lihat cart_lines), bukan dari input pengguna.
 */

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
}

/** Kosongkan keranjang. */
function cart_clear(): void
{
    $_SESSION['cart'] = [];
}

/** Total jumlah barang di keranjang. */
function cart_count(): int
{
    return (int) array_sum(cart_items());
}

/** Format uang sesuai desain keranjang, mis. "RP.230.000". */
function cart_money(int $cents): string
{
    return 'RP.' . number_format($cents / 100, 0, ',', '.');
}

/**
 * Ambil data lengkap isi keranjang dari database (harga dan status terbaru).
 * Produk yang sudah tidak ada di database otomatis dibuang dari keranjang.
 *
 * Hasil:
 *   lines           daftar baris: id, name, image, status, available, qty,
 *                   unit_cents, subtotal_cents
 *   total_cents     total belanja (hanya produk yang tersedia)
 *   has_unavailable true jika ada produk nonaktif di keranjang
 *   removed         jumlah produk yang dibuang karena sudah tidak ada
 */
function cart_lines(PDO $pdo): array
{
    $result = ['lines' => [], 'total_cents' => 0, 'has_unavailable' => false, 'removed' => 0];

    $items = cart_items();
    if (!$items) {
        return $result;
    }

    $ids  = array_keys($items);
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare('SELECT id, name, price, image, status FROM products WHERE id IN (' . $in . ')');
    $stmt->execute($ids);

    $byId = [];
    foreach ($stmt->fetchAll() as $row) {
        $byId[(int) $row['id']] = $row;
    }

    $kept = [];
    foreach ($items as $id => $qty) {
        if (!isset($byId[$id])) {
            $result['removed']++;
            continue;
        }

        $product   = $byId[$id];
        $available = $product['status'] === 'active';
        $unit      = (int) round(((float) $product['price']) * 100);
        $subtotal  = $unit * $qty;

        if ($available) {
            $result['total_cents'] += $subtotal;
        } else {
            $result['has_unavailable'] = true;
        }

        $result['lines'][] = [
            'id'             => $id,
            'name'           => (string) $product['name'],
            'image'          => (string) $product['image'],
            'status'         => $product['status'],
            'available'      => $available,
            'qty'            => $qty,
            'unit_cents'     => $unit,
            'subtotal_cents' => $subtotal,
        ];
        $kept[$id] = $qty;
    }

    if ($result['removed'] > 0) {
        $_SESSION['cart'] = $kept;
    }

    return $result;
}