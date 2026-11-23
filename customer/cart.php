<?php
/**
 * Halaman Keranjang Belanja - mengikuti desain Figma "Keranjang".
 * Publik: tamu boleh mengisi keranjang; login baru diminta saat menekan "Bayar".
 * Isi keranjang ada di session (includes/cart.php); harga selalu dari database.
 * Pembeli mencentang produk yang ingin dipesan; hanya yang dicentang ikut ke pemesanan,
 * sisanya tetap di keranjang. Centang dikirim ke cart_update.php (action pick / pick_all);
 * assets/js/cart.js mengirimnya tanpa memuat ulang halaman.
 *
 * File gambar: assets/images/products/<foto produk> (gambar tiap baris).
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/cart.php';

$isAdmin   = ($_SESSION['role'] ?? '') === 'admin';
$data      = [
    'lines' => [], 'total_cents' => 0, 'has_unavailable' => false, 'removed' => 0,
    'selected_count' => 0, 'selected_qty' => 0, 'selectable' => 0, 'all_selected' => false,
];
$loadError = false;

if (!$isAdmin) {
    try {
        $data = cart_lines($pdo);
    } catch (PDOException $e) {
        error_log('Gagal memuat keranjang: ' . $e->getMessage());
        $loadError = true;
    }
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$lines       = $data['lines'];
$canCheckout = !$isAdmin && !$loadError && !empty($lines) && $data['selected_count'] > 0
    && !$data['has_unavailable'] && $data['total_cents'] > 0;
$unpicked    = count($lines) - (int) $data['selected_count'];

$pageTitle = "Keranjang Belanja - Bian's Cake";
$navActive = '';

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';

$jsFile    = dirname(__DIR__) . '/assets/js/cart.js';
$jsHref    = $assets . '/js/cart.js?v=' . (is_file($jsFile) ? filemtime($jsFile) : 0);
$itemCount = 0;
foreach ($lines as $line) {
    $itemCount += (int) $line['qty'];
}
?>

        <div class="container page-head">
            <h1 class="page-title">Keranjang belanja</h1>
<?php if (!$isAdmin && !$loadError && !empty($lines)): ?>
            <p class="page-lead"><?= $itemCount ?> barang di keranjangmu. Centang kue yang ingin dipesan sekarang; sisanya tetap tersimpan.</p>
<?php endif; ?>
        </div>

        <div class="container">
<?php if ($flash): ?>
            <p class="alert <?= ($flash['type'] ?? '') === 'success' ? 'alert--ok' : 'alert--error' ?> page-flash" role="status"><?= icon(($flash['type'] ?? '') === 'success' ? 'check-circle' : 'alert') ?><span><?= e($flash['message'] ?? '') ?></span></p>
<?php endif; ?>
<?php if ($data['removed'] > 0): ?>
            <p class="alert alert--info page-flash" role="status"><?= icon('alert') ?><span><?= (int) $data['removed'] ?> produk sudah tidak dijual di toko dan dihapus dari keranjang.</span></p>
<?php endif; ?>

<?php if ($isAdmin || $loadError || empty($lines)): ?>
            <div class="card message-card">
                <?= icon('bag', 'ico--lg') ?>
<?php if ($isAdmin): ?>
                <h2 class="message-card__title">Keranjang tidak tersedia untuk admin</h2>
                <p>Akun admin tidak dapat berbelanja. Masuk dengan akun pelanggan untuk mencoba pemesanan.</p>
<?php elseif ($loadError): ?>
                <h2 class="message-card__title">Keranjang belum dapat dimuat</h2>
                <p>Muat ulang halaman ini sebentar lagi.</p>
<?php else: ?>
                <h2 class="message-card__title">Keranjangmu masih kosong</h2>
                <p>Pilih kue dari menu, lalu tekan ikon keranjang untuk menyimpannya di sini.</p>
<?php endif; ?>
                <a class="btn" href="index.php#menu">Lihat menu</a>
            </div>
<?php else: ?>
            <div class="cart-layout">
                <section class="card cart-list" aria-labelledby="cart-list-title">
                    <div class="cart-list__head">
                        <h2 class="cart-list__title" id="cart-list-title">Isi keranjang</h2>
                        <form method="post" action="cart_update.php" data-confirm="Kosongkan seluruh isi keranjang?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="clear">
                            <button class="link-btn link-btn--danger" type="submit"><?= icon('trash', 'ico--sm') ?> Kosongkan</button>
                        </form>
                    </div>

                    <div class="cart-list__bar">
                        <form class="pick-form" method="post" action="cart_update.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="pick_all">
                            <label class="pick-label" for="pick-all">
                                <input class="pick" type="checkbox" id="pick-all" name="picked" value="1" data-autosubmit<?= $data['all_selected'] ? ' checked' : '' ?><?= $data['selectable'] === 0 ? ' disabled' : '' ?>>
                                Pilih semua
                            </label>
                            <noscript><button class="link-btn" type="submit">Terapkan</button></noscript>
                        </form>
                        <p class="cart-list__count"><?= (int) $data['selected_count'] ?> dari <?= count($lines) ?> produk dicentang</p>
                    </div>

                    <ul class="cart-items">
<?php foreach ($lines as $line): ?>
<?php $photo = $line['image'] !== '' ? asset_image('products/' . basename($line['image'])) : ''; ?>
                        <li class="cart-item<?= $line['available'] ? '' : ' is-off' ?><?= $line['selected'] ? '' : ' is-unpicked' ?>">
                            <form class="cart-item__pick pick-form" method="post" action="cart_update.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= (int) $line['id'] ?>">
                                <input type="hidden" name="action" value="pick">
                                <input class="pick" type="checkbox" id="pick-<?= (int) $line['id'] ?>" name="picked" value="1" data-autosubmit aria-label="Pesan <?= e($line['name']) ?>"<?= $line['selected'] ? ' checked' : '' ?><?= $line['available'] ? '' : ' disabled' ?>>
                                <noscript><button class="link-btn" type="submit">Terapkan</button></noscript>
                            </form>
                            <a class="cart-item__thumb" href="product_detail.php?id=<?= (int) $line['id'] ?>" tabindex="-1" aria-hidden="true">
<?php if ($photo !== ''): ?>
                                <img src="<?= $photo ?>" alt="" loading="lazy">
<?php else: ?>
                                <?= icon('cake') ?>
<?php endif; ?>
                            </a>
                            <div class="cart-item__info">
                                <a class="cart-item__name" href="product_detail.php?id=<?= (int) $line['id'] ?>"><?= e($line['name']) ?></a>
                                <p class="cart-item__unit"><?= e(cart_money($line['unit_cents'])) ?> / pcs</p>
<?php if (!$line['available']): ?>
                                <p class="cart-item__off"><?= icon('alert', 'ico--sm') ?> <?= $line['sold_out'] ? 'Stok habis.' : 'Tidak tersedia.' ?> Tidak ikut dipesan.</p>
<?php elseif ($line['over_stock']): ?>
                                <p class="cart-item__off"><?= icon('alert', 'ico--sm') ?> Stok tinggal <?= (int) $line['stock'] ?>. Kurangi jumlahnya<?= $line['selected'] ? ' atau hapus centangnya' : '' ?>.</p>
<?php elseif ($line['stock'] !== null && $line['stock'] <= STOCK_LOW): ?>
                                <p class="cart-item__stock"><?= icon('package', 'ico--sm') ?> Sisa <?= (int) $line['stock'] ?></p>
<?php endif; ?>
                            </div>
                            <form class="qty" method="post" action="cart_update.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= (int) $line['id'] ?>">
                                <button type="submit" name="action" value="decrease" id="dec-<?= (int) $line['id'] ?>" aria-label="Kurangi jumlah <?= e($line['name']) ?>"<?= $line['qty'] <= 1 ? ' disabled' : '' ?>><?= icon('minus', 'ico--sm') ?></button>
                                <span class="qty__num" aria-label="Jumlah <?= e($line['name']) ?>"><?= (int) $line['qty'] ?></span>
                                <button type="submit" name="action" value="increase" id="inc-<?= (int) $line['id'] ?>" aria-label="Tambah jumlah <?= e($line['name']) ?>"<?= (!$line['available'] || $line['qty'] >= $line['max_qty']) ? ' disabled' : '' ?>><?= icon('plus', 'ico--sm') ?></button>
                            </form>
                            <p class="cart-item__total"><?= $line['available'] ? e(cart_money($line['subtotal_cents'])) : '-' ?></p>
                            <form class="cart-item__remove" method="post" action="cart_update.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= (int) $line['id'] ?>">
                                <input type="hidden" name="action" value="remove">
                                <button class="icon-btn" type="submit" aria-label="Hapus <?= e($line['name']) ?> dari keranjang" title="Hapus"><?= icon('trash') ?></button>
                            </form>
                        </li>
<?php endforeach; ?>
                    </ul>
                </section>

                <aside class="card cart-summary" aria-labelledby="cart-summary-title">
                    <h2 class="cart-summary__title" id="cart-summary-title">Ringkasan</h2>
                    <p class="cart-summary__row"><span>Total (<?= (int) $data['selected_qty'] ?> barang)</span><strong><?= e(cart_money($data['total_cents'])) ?></strong></p>
                    <p class="cart-summary__hint">Tanggal, pengiriman, dan pembayaran dipilih di langkah berikutnya.</p>
                    <form method="post" action="cart_checkout.php">
                        <?= csrf_field() ?>
                        <button class="btn btn--lg btn--block" type="submit"<?= $canCheckout ? '' : ' disabled' ?>>Lanjut ke pemesanan</button>
                    </form>
<?php if ($data['selected_count'] === 0): ?>
                    <p class="cart-summary__note"><?= icon('alert', 'ico--sm') ?> Centang minimal satu produk untuk dipesan.</p>
<?php elseif ($data['has_unavailable']): ?>
                    <p class="cart-summary__note"><?= icon('alert', 'ico--sm') ?> Jumlah produk yang dicentang melebihi stok. Kurangi jumlahnya atau hapus centangnya.</p>
<?php elseif (empty($_SESSION['user_id'])): ?>
                    <p class="cart-summary__note"><?= icon('lock', 'ico--sm') ?> Kamu akan diminta masuk atau daftar sebelum memesan.</p>
<?php endif; ?>
<?php if ($unpicked > 0 && $data['selected_count'] > 0): ?>
                    <p class="cart-summary__note"><?= icon('bag', 'ico--sm') ?> <?= $unpicked ?> produk tidak dicentang dan tetap tersimpan di keranjang.</p>
<?php endif; ?>
                    <a class="btn btn--ghost btn--block" href="index.php#menu">Tambah kue lain</a>
                </aside>
            </div>
<?php endif; ?>
        </div>

    <script src="<?= $jsHref ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
