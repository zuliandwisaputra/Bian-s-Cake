<?php
/**
 * Halaman Keranjang Belanja - mengikuti desain Figma "Keranjang".
 * Publik: tamu boleh mengisi keranjang; login baru diminta saat menekan "Bayar".
 * Isi keranjang ada di session (includes/cart.php); harga selalu dari database.
 *
 * File gambar yang dipakai (letakkan sendiri):
 *   assets/images/products/<foto produk>   gambar tiap baris
 *   assets/images/icons/trash.svg          ikon tempat sampah pada "Hapus Semua" (opsional)
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/cart.php';

$isAdmin   = ($_SESSION['role'] ?? '') === 'admin';
$data      = ['lines' => [], 'total_cents' => 0, 'has_unavailable' => false, 'removed' => 0];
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
$canCheckout = !$isAdmin && !$loadError && !empty($lines) && !$data['has_unavailable'] && $data['total_cents'] > 0;

// Ikon tempat sampah (bertinta CSS); dilewati jika file belum ada
$trashFile = dirname(__DIR__) . '/assets/images/icons/trash.svg';
$trashIcon = '';
if (is_file($trashFile)) {
    $baseEnc   = implode('/', array_map('rawurlencode', explode('/', (string) ($baseUrl ?? ''))));
    $trashIcon = '<span class="cart-ai" style="--ai:url(' . $baseEnc . '/assets/images/icons/trash.svg)" aria-hidden="true"></span>';
}

$pageTitle = "Keranjang Belanja - Bian's Cake";
$pageCss   = ['customer.css', 'cart.css'];
$navActive = '';

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';

$jsFile = dirname(__DIR__) . '/assets/js/cart.js';
$jsHref = $assets . '/js/cart.js?v=' . (is_file($jsFile) ? filemtime($jsFile) : 0);
?>

    <div class="cart-top">
        <h1 class="cart-title">Keranjang Belanja</h1>
    </div>

    <section class="cart-panel" aria-label="Isi keranjang">

<?php if ($flash): ?>
        <p class="cart-flash is-<?= ($flash['type'] ?? '') === 'success' ? 'success' : 'error' ?>" role="status"><?= e($flash['message'] ?? '') ?></p>
<?php endif; ?>

<?php if ($data['removed'] > 0): ?>
        <p class="cart-flash is-error" role="status"><?= (int) $data['removed'] ?> produk sudah tidak tersedia di toko dan dihapus dari keranjang.</p>
<?php endif; ?>

<?php if ($isAdmin): ?>
        <div class="cart-empty">
            <p class="cart-empty__text">Akun admin tidak dapat menggunakan keranjang.</p>
            <a class="cart-pill cart-pill--link" href="index.php">Lihat Katalog</a>
        </div>
<?php elseif ($loadError): ?>
        <div class="cart-empty">
            <p class="cart-empty__text">Keranjang belum dapat dimuat. Silakan coba lagi nanti.</p>
            <a class="cart-pill cart-pill--link" href="index.php">Kembali Berbelanja</a>
        </div>
<?php elseif (empty($lines)): ?>
        <div class="cart-empty">
            <p class="cart-empty__text">Keranjang masih kosong.</p>
            <a class="cart-pill cart-pill--link" href="index.php">Mulai Belanja</a>
        </div>
<?php else: ?>
        <div class="cart-card">
            <div class="cart-card__bar">
                <form method="post" action="cart_update.php" data-confirm="Kosongkan seluruh isi keranjang?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="clear">
                    <button class="cart-clear" type="submit"><?= $trashIcon ?><span>Hapus Semua</span></button>
                </form>
            </div>

            <table class="cart-table">
                <colgroup>
                    <col style="width:41%"><col style="width:22%"><col style="width:18%"><col style="width:19%">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col">Produk</th>
                        <th scope="col">Harga</th>
                        <th scope="col">Pcs</th>
                        <th scope="col">Total</th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($lines as $line): ?>
<?php $photo = $line['image'] !== '' ? asset_image('products/' . basename($line['image'])) : ''; ?>
                    <tr class="cart-row<?= $line['available'] ? '' : ' is-off' ?>">
                        <td data-label="Produk">
                            <div class="cart-product">
                                <div class="cart-thumb">
<?php if ($photo !== ''): ?>
                                    <img src="<?= $photo ?>" alt="<?= e($line['name']) ?>" loading="lazy">
<?php endif; ?>
                                </div>
                                <div class="cart-name">
                                    <?= e($line['name']) ?>
<?php if (!$line['available']): ?>
                                    <span class="cart-off">Tidak tersedia. Hapus agar bisa melanjutkan.</span>
<?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td class="cart-money" data-label="Harga"><?= e(cart_money($line['unit_cents'])) ?></td>
                        <td data-label="Pcs">
                            <form class="cart-qty-form" method="post" action="cart_update.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= (int) $line['id'] ?>">
                                <div class="cart-qty">
                                    <button type="submit" name="action" value="decrease" aria-label="Kurangi jumlah <?= e($line['name']) ?>"<?= $line['qty'] <= 1 ? ' disabled' : '' ?>>&minus;</button>
                                    <span class="cart-qty__num" aria-label="Jumlah"><?= (int) $line['qty'] ?></span>
                                    <button type="submit" name="action" value="increase" aria-label="Tambah jumlah <?= e($line['name']) ?>"<?= (!$line['available'] || $line['qty'] >= CART_MAX_QTY) ? ' disabled' : '' ?>>+</button>
                                </div>
                            </form>
                            <form method="post" action="cart_update.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= (int) $line['id'] ?>">
                                <input type="hidden" name="action" value="remove">
                                <button class="cart-remove" type="submit" aria-label="Hapus <?= e($line['name']) ?> dari keranjang">Hapus</button>
                            </form>
                        </td>
                        <td class="cart-money cart-money--total" data-label="Total"><?= $line['available'] ? e(cart_money($line['subtotal_cents'])) : '-' ?></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="cart-summary">
            <p class="cart-summary__total">
                <span>Total Belanja</span>
                <strong><?= e(cart_money($data['total_cents'])) ?></strong>
            </p>

            <a class="cart-pill cart-pill--link" href="index.php">Kembali Berbelanja</a>

            <form method="post" action="cart_checkout.php">
                <?= csrf_field() ?>
                <button class="cart-pill" type="submit"<?= $canCheckout ? '' : ' disabled' ?>>Bayar</button>
            </form>
<?php if ($data['has_unavailable']): ?>
            <p class="cart-summary__note">Hapus produk yang tidak tersedia untuk melanjutkan ke pembayaran.</p>
<?php elseif (empty($_SESSION['user_id'])): ?>
            <p class="cart-summary__note">Anda akan diminta masuk terlebih dahulu sebelum membayar.</p>
<?php endif; ?>
        </div>
<?php endif; ?>

    </section>

    <script src="<?= $jsHref ?>"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>