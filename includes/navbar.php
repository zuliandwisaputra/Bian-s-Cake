<?php
/**
 * Navbar customer (lengket di atas saat digulir): logo, Home, Kontak, kolom pencarian,
 * Masuk/Keluar, keranjang (dengan jumlah barang), dan tautan akun.
 * Ikon keranjang disembunyikan untuk akun admin (admin tidak memakai keranjang).
 * Membuka <main id="main">; ditutup oleh includes/footer.php.
 *
 * Variabel opsional:
 *   $navActive   ('home' | 'kontak' | 'orders') menu yang sedang aktif
 *   $searchQuery (string) isi kolom pencarian
 *   $navCategory (string) kategori aktif, diteruskan ke form pencarian
 *   $navBump     (bool)   true = badge keranjang memantul (baru saja menambah kue)
 * Membutuhkan session aktif ($_SESSION) dan $baseUrl (dari includes/public_session.php).
 *
 * Logo (opsional): assets/images/logo/logo-bians-cake.png. Jika belum ada, logo tampil sebagai teks.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/cart.php';

$navActive   = $navActive ?? '';
$searchQuery = $searchQuery ?? '';
$navCategory = $navCategory ?? '';
$base        = e($baseUrl ?? '');
$isLoggedIn  = !empty($_SESSION['user_id']) && !empty($_SESSION['role']);
$isAdmin     = ($_SESSION['role'] ?? '') === 'admin';

// Jumlah total barang di keranjang (session: $_SESSION['cart'] = [id => jumlah])
$cartCount = $isAdmin ? 0 : cart_count();
$cartBadge = $cartCount > 99 ? '99+' : (string) $cartCount;

$logoImg = asset_image('logo/logo-bians-cake.png');

// Tautan akun: tamu -> login, customer -> Pesanan Saya, admin -> dashboard admin
if (!$isLoggedIn) {
    $accountHref  = $base . '/auth/login.php';
    $accountLabel = 'Masuk ke akun';
} elseif ($isAdmin) {
    $accountHref  = $base . '/admin/index.php';
    $accountLabel = 'Dashboard admin';
} else {
    $accountHref  = $base . '/customer/orders.php';
    $accountLabel = 'Pesanan saya';
}
$navLink = static function (string $key, string $href, string $label) use ($navActive): string {
    $on = $navActive === $key;
    return '<a class="nav__link' . ($on ? ' is-active' : '') . '" href="' . $href . '"' . ($on ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
};
?>
    <header class="site-header">
        <div class="container nav">
            <a class="brand" href="<?= $base ?>/customer/index.php" aria-label="Bian’s Cake, ke beranda">
<?php if ($logoImg !== ''): ?>
                <img src="<?= $logoImg ?>" alt="Bian’s Cake">
<?php else: ?>
                Bian’s Cake
<?php endif; ?>
            </a>

            <nav class="nav__links" aria-label="Navigasi utama">
                <?= $navLink('home', $base . '/customer/index.php', 'Menu') ?>
                <?= $navLink('kontak', $base . '/customer/contact.php', 'Kontak') ?>
<?php if ($isLoggedIn && !$isAdmin): ?>
                <?= $navLink('orders', $base . '/customer/orders.php', 'Pesanan') ?>
<?php endif; ?>
            </nav>

            <form class="nav__search" method="get" action="<?= $base ?>/customer/index.php" role="search">
<?php if ($navCategory !== ''): ?>
                <input type="hidden" name="kategori" value="<?= e($navCategory) ?>">
<?php endif; ?>
                <label class="sr-only" for="nav-search">Cari nama kue</label>
                <input type="search" id="nav-search" name="q" value="<?= e($searchQuery) ?>" placeholder="Cari kue…" maxlength="100" autocomplete="off">
                <button type="submit" aria-label="Cari"><?= icon('search') ?></button>
            </form>

            <div class="nav__actions">
<?php if ($isLoggedIn): ?>
                <a class="nav__text-btn" href="<?= $base ?>/auth/logout.php">Keluar</a>
<?php else: ?>
                <a class="btn btn--sm" href="<?= $base ?>/auth/login.php">Masuk</a>
<?php endif; ?>
<?php if (!$isAdmin): ?>
                <a class="nav__icon" href="<?= $base ?>/customer/cart.php" aria-label="Keranjang, <?= $cartCount > 0 ? $cartCount . ' barang' : 'kosong' ?>" title="Keranjang">
                    <?= icon('bag') ?>
<?php if ($cartCount > 0): ?>
                    <span class="nav__badge<?= !empty($navBump) ? ' nav__badge--bump' : '' ?>" aria-hidden="true"><?= e($cartBadge) ?></span>
<?php endif; ?>
                </a>
<?php endif; ?>
<?php if ($isLoggedIn): ?>
                <a class="nav__icon<?= $navActive === 'orders' ? ' is-active' : '' ?>" href="<?= $accountHref ?>" aria-label="<?= e($accountLabel) ?> (<?= e($_SESSION['name'] ?? '') ?>)" title="<?= e($accountLabel) ?>"><?= icon('user') ?></a>
<?php endif; ?>
            </div>
        </div>
        <div class="piping" aria-hidden="true"></div>
    </header>

    <main id="main" class="site-main">
