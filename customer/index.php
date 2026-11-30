<?php
/**
 * Halaman utama Customer: katalog produk (dengan filter kategori).
 * Halaman PUBLIK: bisa dibuka tamu, customer, dan admin tanpa login
 * (lihat includes/public_session.php).
 *
 * File gambar yang dipakai (letakkan sendiri):
 *   assets/images/<HERO_IMAGE>                       foto di hero (nama file diatur di includes/helpers.php)
 *   assets/images/products/<nama file di kolom products.image>
 * Ikon memakai includes/icons.php (SVG inline).
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/whatsapp.php';
require_once __DIR__ . '/../includes/stock.php';
require_once __DIR__ . '/../includes/product_code.php';
require_once __DIR__ . '/../includes/location.php';
require_once __DIR__ . '/../includes/bestseller.php';
require_once __DIR__ . '/../includes/midtrans.php';

// ---------- Kategori ----------
const DEFAULT_CATEGORY = 'birthday_cake';

$categories = [
    'birthday_cake' => [
        'label' => 'Birthday Cake',
        'title' => 'Birthday Cake',
        'icon'  => 'cake',
    ],
    'kue_basah' => [
        'label' => 'Kue Basah',
        'title' => 'Kue Basah',
        'icon'  => 'cake-slice',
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

// Kue yang bisa dibeli tampil lebih dulu; kue habis (stok 0) atau tidak tersedia otomatis pindah ke bawah.
$canBuy = stock_ready($pdo) ? "(status = 'active' AND (stock IS NULL OR stock > 0))" : "(status = 'active')";
$sql = 'SELECT id, name, price, image, status' . stock_select($pdo) . product_code_select($pdo) . ' FROM products WHERE '
     . implode(' AND ', $where) . ' ORDER BY ' . $canBuy . ' DESC, id ASC';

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

// ---------- Best seller (dari pesanan lunas; acak harian bila belum ada penjualan) ----------
$best      = ['items' => [], 'has_sales' => false];
$bestRanks = [];
if (!$loadError) {
    // Hosting tanpa notifikasi Midtrans (mis. InfinityFree): tanyakan status pesanan yang masih
    // menunggu pembayaran, paling sering 2 menit sekali, agar kue yang baru dibeli ikut terhitung.
    midtrans_sync_pending($pdo, null, 3, 120);
    try {
        $best      = bestseller_list($pdo);
        $bestRanks = bestseller_ranks($best);
    } catch (PDOException $e) {
        error_log('Gagal memuat best seller: ' . $e->getMessage());
    }
}

// ---------- Pesan sekali tampil (mis. setelah tambah ke keranjang) ----------
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---------- Layout ----------
$pageTitle   = "Bian's Cake";
$pageCss     = [];
$navActive   = 'home';
$navCategory = $category;
$navBump     = $flash && ($flash['type'] ?? '') === 'success' && !empty($flash['link']);   // baru menambah ke keranjang

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';

$heroImg = asset_image(HERO_IMAGE);   // foto banner: ganti di includes/helpers.php

// Tombol "Kue Kustom": langsung ke WhatsApp toko (nomor di config/whatsapp.php)
$customCakeUrl = whatsapp_url("Halo Bian's Cake, saya ingin memesan kue kustom. Boleh saya konsultasikan desain, ukuran, tanggal, dan harganya?");
$productCount  = count($products);
?>

        <section class="hero">
            <div class="container hero__inner">
                <div class="hero__copy">
                    <p class="script hero__script">Baked with Poetic Simplicity</p>
                    <h1 class="hero__title">Kue ulang tahun dan kue basah, dibuat khusus untukmu</h1>
                    <p class="hero__lead">Dari gurih-manisnya kue basah favorit hingga desain kue ulang tahun impianmu, dibuat di dapur kami di Balongan, Indramayu.</p>
                    <div class="hero__cta">
                        <a class="btn btn--lg" href="#menu">Lihat menu</a>
<?php if ($customCakeUrl !== ''): ?>
                        <a class="btn btn--lg btn--ghost" href="<?= e($customCakeUrl) ?>" target="_blank" rel="noopener noreferrer"><?= icon('chat') ?> Pesan kue kustom</a>
<?php endif; ?>
                    </div>
                    <ul class="hero__facts">
                        <li><?= icon('truck') ?><span>Diantar ke seluruh Kabupaten Indramayu, atau ambil di toko</span></li>
                        <li><?= icon('calendar') ?><span>Birthday cake dijadwalkan 3 atau 7 hari setelah pesan</span></li>
                        <li><?= icon('shield') ?><span>Bayar online dengan QRIS, e-wallet, atau transfer bank</span></li>
                    </ul>
                </div>

                <figure class="hero__media">
<?php if ($heroImg !== ''): ?>
                    <img src="<?= $heroImg ?>" alt="Birthday cake stroberi buatan Bian’s Cake" width="520" height="650" fetchpriority="high">
<?php endif; ?>
                    <figcaption class="hero__tag">Dibuat sesuai pesanan</figcaption>
                </figure>
            </div>
        </section>

<?php if ($searchQuery === '') { bestseller_render($best); } ?>

        <section class="menu" id="menu" aria-labelledby="menu-title">
            <div class="container">
                <div class="menu__head">
                    <div>
                        <h2 class="menu__title" id="menu-title"><?= e($categories[$category]['title']) ?></h2>
<?php if ($searchQuery !== ''): ?>
                        <p class="menu__meta">Hasil pencarian “<?= e($searchQuery) ?>”: <?= $productCount ?> kue. <a href="index.php?kategori=<?= e($category) ?>#menu">Hapus pencarian</a></p>
<?php elseif (!$loadError): ?>
                        <p class="menu__meta"><?= $productCount ?> pilihan kue</p>
<?php endif; ?>
                    </div>

                    <nav class="tabs" aria-label="Kategori produk">
<?php foreach ($categories as $key => $cat): ?>
                        <a class="tabs__item<?= $key === $category ? ' is-active' : '' ?>" href="index.php?kategori=<?= e($key) ?><?= $searchQuery !== '' ? '&amp;q=' . e(rawurlencode($searchQuery)) : '' ?>#menu"<?= $key === $category ? ' aria-current="page"' : '' ?>>
                            <?= icon($cat['icon']) ?><?= e($cat['label']) ?>
                        </a>
<?php endforeach; ?>
                    </nav>
                </div>

<?php if ($flash): ?>
                <p class="alert <?= ($flash['type'] ?? '') === 'success' ? 'alert--ok' : 'alert--error' ?> menu__flash" role="status">
                    <?= icon(($flash['type'] ?? '') === 'success' ? 'check-circle' : 'alert') ?>
                    <span><?= e($flash['message'] ?? '') ?><?php if (!empty($flash['link']['url']) && preg_match('/^[a-z_]+\.php$/', (string) $flash['link']['url']) === 1): ?> <a href="<?= e($flash['link']['url']) ?>"><?= e($flash['link']['label'] ?? 'Lihat') ?></a><?php endif; ?></span>
                </p>
<?php endif; ?>

<?php if ($loadError): ?>
                <div class="empty">
                    <?= icon('alert', 'ico--lg') ?>
                    <p>Menu belum dapat dimuat. Muat ulang halaman ini sebentar lagi.</p>
                </div>
<?php elseif (empty($products)): ?>
                <div class="empty">
                    <?= icon($categories[$category]['icon'], 'ico--lg') ?>
                    <p><?= $searchQuery !== '' ? 'Tidak ada kue dengan nama itu di kategori ini. Coba kata lain atau lihat kategori lainnya.' : 'Belum ada kue di kategori ini. Lihat kategori lainnya.' ?></p>
                </div>
<?php else: ?>
                <div class="product-grid">
<?php foreach ($products as $product): ?>
<?php
    $available = stock_can_buy($product);
    $stockTag  = $product['status'] === 'active' ? stock_label($product) : null;
    $photo     = !empty($product['image']) ? asset_image('products/' . basename($product['image'])) : '';
    $detailUrl = e(product_url($product));   // ?kue=<nama>-<kode acak>, bukan ID angka
?>
                    <article class="product<?= $available ? '' : ' is-unavailable' ?>">
                        <a class="product__media" href="<?= $detailUrl ?>" tabindex="-1" aria-hidden="true">
<?php if ($photo !== ''): ?>
                            <img src="<?= $photo ?>" alt="" loading="lazy" width="300" height="375" style="view-transition-name: kue-<?= e(product_key($product)) ?>">
<?php else: ?>
                            <span class="product__placeholder"><?= icon($categories[$category]['icon'], 'ico--lg') ?></span>
<?php endif; ?>
<?php if (!$available): ?>
                            <span class="badge badge--off product__flag"><?= $product['status'] === 'active' ? 'Stok habis' : 'Tidak tersedia' ?></span>
<?php elseif (isset($bestRanks[(int) $product['id']])): ?>
                            <span class="badge badge--plain product__flag product__best"><?= icon('chart', 'ico--sm') ?> Terlaris #<?= $bestRanks[(int) $product['id']] ?></span>
<?php endif; ?>
                        </a>
                        <div class="product__body">
                            <h3 class="product__name"><a href="<?= $detailUrl ?>"><?= e($product['name']) ?></a></h3>
                            <p class="product__price">
                                <span class="price-tag"><?= e(rupiah($product['price'])) ?></span>
<?php if ($stockTag && $available): ?>
                                <span class="stock <?= $stockTag['class'] ?>"><?= e($stockTag['text']) ?></span>
<?php endif; ?>
                            </p>
                            <div class="product__actions">
                                <form method="post" action="cart_add.php">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="kue" value="<?= e(product_key($product)) ?>">
                                    <input type="hidden" name="q" value="<?= e($searchQuery) ?>">
                                    <button class="btn btn--soft btn--icon" type="submit" aria-label="Tambah <?= e($product['name']) ?> ke keranjang" title="Tambah ke keranjang"<?= $available ? '' : ' disabled' ?>><?= icon('bag-plus') ?></button>
                                </form>
<?php if ($available): ?>
                                <a class="btn btn--block" href="<?= e(product_url($product, 'checkout.php')) ?>">Beli Sekarang</a>
<?php else: ?>
                                <button class="btn btn--block" type="button" disabled>Beli Sekarang</button>
<?php endif; ?>
                            </div>
                        </div>
                    </article>
<?php endforeach; ?>
                </div>
<?php endif; ?>
            </div>
        </section>

<?php $loc = store_location(); ?>
<?php if ($loc['address'] !== ''): ?>
        <section class="visit" aria-labelledby="visit-title">
            <div class="container shopfront shopfront--sm">
                <div class="shopfront__awning" aria-hidden="true"></div>
                <div class="visit__card">
                    <span class="visit__icon" aria-hidden="true"><?= store_mascot_svg() ?></span>
                    <div class="visit__text">
                        <h2 class="visit__title" id="visit-title">Mampir ke toko kami</h2>
                        <p class="visit__address"><?= icon('pin', 'ico--sm') ?> <?= e($loc['address']) ?></p>
                        <p class="visit__note">Ambil pesananmu langsung di toko, atau kami antar ke seluruh Kabupaten Indramayu.</p>
                    </div>
                    <div class="visit__actions">
                        <a class="btn" href="contact.php#lokasi"><?= icon('map') ?> Lihat lokasi</a>
                        <a class="btn btn--ghost" href="<?= e($loc['directions_url']) ?>" target="_blank" rel="noopener noreferrer">Petunjuk arah</a>
                    </div>
                </div>
            </div>
        </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
