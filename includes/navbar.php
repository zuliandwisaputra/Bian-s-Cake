<?php
/**
 * Navbar customer (lingkaran dekorasi + bar navigasi).
 * Sesuai desain: Home, Kontak, kolom pencarian, tombol Masuk (tamu) atau
 * Keluar (sudah login), ikon keranjang (dengan badge jumlah barang), ikon profil.
 * Ikon keranjang disembunyikan untuk akun admin (admin tidak memakai keranjang).
 *
 * Variabel opsional:
 *   $navActive   ('home' | 'kontak') menu yang sedang aktif
 *   $searchQuery (string) isi kolom pencarian
 *   $navCategory (string) kategori aktif, diteruskan ke form pencarian
 * Membutuhkan session aktif ($_SESSION) dan $baseUrl
 * (dari includes/public_session.php atau auth_check.php).
 *
 * File gambar yang dipakai (letakkan sendiri, lihat daftar di README tahap ini):
 *   assets/images/logo/logo-bians-cake.png   logo navbar (jika belum ada: teks)
 *   assets/images/icons/search.svg           ikon kaca pembesar di kolom cari
 *   assets/images/icons/user.svg             ikon profil di kanan navbar
 *   assets/images/icons/cart.svg             ikon keranjang (hitam)
 */

require_once __DIR__ . '/helpers.php';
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

$logoImg   = asset_image('logo/logo-bians-cake.png');
$searchImg = asset_image('icons/search.svg');
$userImg   = asset_image('icons/user.svg');
$cartImg   = asset_image('icons/cart.svg');
?>
    <!-- Lingkaran dekorasi atas (murni CSS) -->
    <div class="scallop" aria-hidden="true">
        <span></span><span></span><span></span><span></span><span></span><span></span>
        <span></span><span></span><span></span><span></span><span></span><span></span>
    </div>

    <nav class="site-nav" aria-label="Navigasi utama">
        <div class="site-nav__inner">
            <a class="site-nav__logo" href="<?= $base ?>/customer/index.php">
<?php if ($logoImg !== ''): ?>
                <img src="<?= $logoImg ?>" alt="Bian’s Cake">
<?php else: ?>
                Bian’s Cake
<?php endif; ?>
            </a>

            <div class="site-nav__links">
                <a class="site-nav__link<?= $navActive === 'home' ? ' is-active' : '' ?>" href="<?= $base ?>/customer/index.php"<?= $navActive === 'home' ? ' aria-current="page"' : '' ?>>Home</a>
                <a class="site-nav__link<?= $navActive === 'kontak' ? ' is-active' : '' ?>" href="<?= $base ?>/customer/contact.php"<?= $navActive === 'kontak' ? ' aria-current="page"' : '' ?>>Kontak</a>
            </div>

            <form class="site-nav__search" method="get" action="<?= $base ?>/customer/index.php" role="search">
<?php if ($navCategory !== ''): ?>
                <input type="hidden" name="kategori" value="<?= e($navCategory) ?>">
<?php endif; ?>
                <label class="sr-only" for="nav-search">Cari nama produk</label>
                <button class="site-nav__search-btn" type="submit" aria-label="Cari">
<?php if ($searchImg !== ''): ?>
                    <img src="<?= $searchImg ?>" alt="">
<?php endif; ?>
                </button>
                <input type="text" id="nav-search" name="q" value="<?= e($searchQuery) ?>" placeholder="Cari nama produk" maxlength="100" autocomplete="off">
            </form>

            <div class="site-nav__actions">
<?php if ($isLoggedIn): ?>
                <a class="site-nav__btn" href="<?= $base ?>/auth/logout.php">Keluar</a>
<?php else: ?>
                <a class="site-nav__btn" href="<?= $base ?>/auth/login.php">Masuk</a>
<?php endif; ?>
<?php if (!$isAdmin): ?>
                <a class="site-nav__cart" href="<?= $base ?>/customer/cart.php" aria-label="Keranjang belanja, <?= $cartCount > 0 ? $cartCount . ' barang' : 'kosong' ?>">
<?php if ($cartImg !== ''): ?>
                    <img src="<?= $cartImg ?>" alt="">
<?php else: ?>
                    <span class="site-nav__cart-text">Keranjang</span>
<?php endif; ?>
<?php if ($cartCount > 0): ?>
                    <span class="site-nav__badge" aria-hidden="true"><?= e($cartBadge) ?></span>
<?php endif; ?>
                </a>
<?php endif; ?>
                <span class="site-nav__avatar" title="<?= e($_SESSION['name'] ?? '') ?>">
<?php if ($userImg !== ''): ?>
                    <img src="<?= $userImg ?>" alt="">
<?php endif; ?>
                </span>
            </div>
        </div>
    </nav>