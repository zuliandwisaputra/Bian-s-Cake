<?php
/**
 * Halaman utama Customer: katalog produk (dengan filter kategori).
 * Halaman PUBLIK: bisa dibuka tamu, customer, dan admin tanpa login
 * (lihat includes/public_session.php).
 *
 * File gambar yang dipakai (letakkan sendiri):
 *   assets/images/banner/hero-home.jpg               foto oval di hero
 *   assets/images/icons/category-birthday-cake.svg   ikon kategori Birthday Cake
 *   assets/images/icons/category-kue-basah.svg       ikon kategori Kue Basah
 *   assets/images/icons/cart.svg                     ikon "tambah ke keranjang"
 *   assets/images/products/<nama file di kolom products.image>
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/whatsapp.php';

// ---------- Kategori ----------
const DEFAULT_CATEGORY = 'birthday_cake';

$categories = [
    'birthday_cake' => [
        'label' => 'Birthday Cake',
        'title' => 'Menu Birthday Cake’s',
        'icon'  => 'icons/category-birthday-cake.svg',
    ],
    'kue_basah' => [
        'label' => 'Kue Basah',
        'title' => 'Menu Kue Basah',
        'icon'  => 'icons/category-kue-basah.svg',
    ],
];

$category = $_GET['kategori'] ?? DEFAULT_CATEGORY;
if (!is_string($category) || !isset($categories[$category])) {
    $category = DEFAULT_CATEGORY;
}

// ---------- Pencarian ----------
$searchQuery = $_GET['q'] ?? '';
$searchQuery = is_string($searchQuery) ? trim($searchQuery) : '';
$searchQuery = mb_substr($searchQuery, 0, 100);

// ---------- Ambil produk dari database ----------
$where  = ['category = :category'];
$params = ['category' => $category];

if ($searchQuery !== '') {
    $where[] = 'name LIKE :q';
    // escape karakter khusus LIKE agar % dan _ dianggap teks biasa
    $params['q'] = '%' . addcslashes($searchQuery, '\\%_') . '%';
}

$sql = 'SELECT id, name, price, image, status FROM products WHERE '
     . implode(' AND ', $where) . ' ORDER BY id ASC';

$products  = [];
$loadError = false;

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Gagal memuat produk: ' . $e->getMessage());
    $loadError = true;
}

// ---------- Pesan sekali tampil (mis. setelah tambah ke keranjang) ----------
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---------- Layout ----------
$pageTitle   = "Bian's Cake";
$pageCss     = ['customer.css', 'cart.css'];
$navActive   = 'home';
$navCategory = $category;

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';

$heroImg = asset_image('banner/hero-home.jpg');

// Tombol "Kue Kustom": langsung ke WhatsApp toko (nomor di config/whatsapp.php)
$customCakeUrl = whatsapp_url("Halo Bian's Cake, saya ingin memesan kue kustom. Boleh saya konsultasikan desain, ukuran, tanggal, dan harganya?");
$cartImg = asset_image('icons/cart.svg');
?>

    <!-- ===== Hero ===== -->
    <section class="hero">
        <div class="hero__photo">
<?php if ($heroImg !== ''): ?>
            <img src="<?= $heroImg ?>" alt="Birthday cake Bian’s Cake">
<?php endif; ?>
        </div>

        <div class="hero__main">
            <div class="hero__top">
                <h1 class="hero__title"><?= e($categories[$category]['title']) ?></h1>

                <nav class="hero__cats" aria-label="Kategori produk">
<?php foreach ($categories as $key => $cat): ?>
<?php $catIcon = asset_image($cat['icon']); ?>
                    <a class="hero__cat<?= $key === $category ? ' is-active' : '' ?>" href="index.php?kategori=<?= e($key) ?>"<?= $key === $category ? ' aria-current="page"' : '' ?>>
                        <span class="hero__cat-icon">
<?php if ($catIcon !== ''): ?>
                            <img src="<?= $catIcon ?>" alt="">
<?php endif; ?>
                        </span>
                        <?= e($cat['label']) ?>
                    </a>
<?php endforeach; ?>
                </nav>
            </div>

            <div class="hero__panel">
                <p class="hero__script">Baked with Poetic Simplicity</p>
                <p class="hero__text">Menghadirkan Kehangatan di Setiap Momen. <br>Dari gurih-manisnya kue basah favorit hingga <br>desain kue ulang tahun impianmu.</p>
<?php if ($customCakeUrl !== ''): ?>
                <a class="hero__cta" href="<?= e($customCakeUrl) ?>" target="_blank" rel="noopener noreferrer">Kue Kustom</a>
<?php endif; ?>
            </div>
        </div>
    </section>

    <!-- ===== Katalog produk ===== -->
    <section class="catalog" aria-label="Daftar produk">
<?php if ($flash): ?>
        <p class="catalog__flash is-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>" role="status"><?= e($flash['message']) ?><?php if (!empty($flash['link']['url']) && preg_match('/^[a-z_]+\.php$/', (string) $flash['link']['url']) === 1): ?> <a href="<?= e($flash['link']['url']) ?>"><?= e($flash['link']['label'] ?? 'Lihat') ?></a><?php endif; ?></p>
<?php endif; ?>

        <div class="catalog__grid">

<?php if ($loadError): ?>
            <p class="catalog__message">Produk belum dapat dimuat. Silakan coba lagi nanti.</p>
<?php elseif (empty($products)): ?>
            <p class="catalog__message"><?= $searchQuery !== '' ? 'Produk tidak ditemukan di kategori ini.' : 'Belum ada produk di kategori ini.' ?></p>
<?php else: ?>
<?php foreach ($products as $product): ?>
<?php
    $available = $product['status'] === 'active';
    $photo     = !empty($product['image']) ? asset_image('products/' . basename($product['image'])) : '';
    $detailUrl = 'product_detail.php?id=' . (int) $product['id'];
?>
            <article class="product-card<?= $available ? '' : ' is-unavailable' ?>">
                <div class="product-card__img">
<?php if ($photo !== ''): ?>
                    <img src="<?= $photo ?>" alt="<?= e($product['name']) ?>" loading="lazy">
<?php endif; ?>
                </div>

                <h2 class="product-card__name"><?= e($product['name']) ?></h2>
                <p class="product-card__price"><?= e(rupiah($product['price'])) ?></p>
                <p class="product-card__status"><?= $available ? 'Tersedia' : 'Tidak tersedia' ?></p>

                <div class="product-card__actions">
                    <!-- Lihat Detail Produk: aktif untuk semua produk, termasuk yang tidak tersedia -->
                    <a class="btn-detail" href="<?= $detailUrl ?>">Lihat Detail Produk</a>

                    <div class="product-card__buy">
                        <!-- Ikon cart = tambah ke keranjang -->
                        <form class="cart-form" method="post" action="cart_add.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                            <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                            <button class="product-card__cart" type="submit" aria-label="Tambah <?= e($product['name']) ?> ke keranjang"<?= $available ? '' : ' disabled' ?>>
<?php if ($cartImg !== ''): ?>
                                <img src="<?= $cartImg ?>" alt="">
<?php endif; ?>
                            </button>
                        </form>

                        <!-- Beli Sekarang = langsung ke checkout -->
<?php if ($available): ?>
                        <a class="btn-buy" href="checkout.php?product_id=<?= (int) $product['id'] ?>">Beli Sekarang</a>
<?php else: ?>
                        <button class="btn-buy" type="button" disabled>Beli Sekarang</button>
<?php endif; ?>
                    </div>
                </div>
            </article>
<?php endforeach; ?>
<?php endif; ?>

        </div>
    </section>

<?php require __DIR__ . '/../includes/footer.php'; ?>