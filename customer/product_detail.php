<?php
/**
 * Detail Produk (PUBLIK) - mengikuti desain Figma "Detail Produk".
 * Bisa dibuka tamu, customer, dan admin tanpa login.
 *
 * URL: customer/product_detail.php?kue=<nama-produk>-<kode acak>
 *      contoh: product_detail.php?kue=hello-kitty-pinky-k7q2xm9a
 *      Produk dicari dari KODE ACAK, bukan ID angka, sehingga alamat produk lain tidak
 *      bisa ditebak dengan mengganti angka (lihat includes/product_code.php).
 *
 * Deskripsi produk (kolom products.description):
 *   - Teks sebelum baris "Detail Spesifikasi Produk:" tampil di samping foto.
 *   - Baris "Detail Spesifikasi Produk:" dan teks sesudahnya tampil sebagai
 *     blok spesifikasi di bawah foto. Pisahkan paragraf dengan baris kosong.
 *
 * File gambar yang dipakai (letakkan sendiri):
 *   assets/images/products/<nama file di kolom products.image>   foto produk
 * Ikon memakai includes/icons.php (SVG inline).
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/stock.php';
require_once __DIR__ . '/../includes/product_code.php';

$categoryLabels = [
    'birthday_cake' => 'Birthday Cake',
    'kue_basah'     => 'Kue Basah',
];

/** Pecah deskripsi menjadi [paragraf-paragraf, judul spesifikasi, isi spesifikasi]. */
function split_product_description(?string $text): array
{
    $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));
    if ($text === '') {
        return [[], '', ''];
    }

    $intro = $text;
    $spec  = '';
    $pos   = mb_stripos($text, 'Detail Spesifikasi Produk:');
    if ($pos !== false) {
        $intro = trim(mb_substr($text, 0, $pos));
        $spec  = trim(mb_substr($text, $pos));
    }

    $paragraphs = $intro === '' ? [] : preg_split('/\n{2,}/', $intro);

    $specTitle = '';
    $specBody  = '';
    if ($spec !== '') {
        $parts     = explode("\n", $spec, 2);
        $specTitle = trim($parts[0]);
        $specBody  = trim($parts[1] ?? '');
    }

    return [$paragraphs, $specTitle, $specBody];
}

// ---------- Cari produk dari kode di URL ----------
$rawKey  = $_GET['kue'] ?? null;   // ?id=<angka> (alamat lama) tidak lagi diterima
$state   = 'ok';   // ok | invalid | notfound | error
$product = null;

if (!is_string($rawKey) || $rawKey === '') {
    $state = 'invalid';
    http_response_code(400);
} else {
    try {
        $product = product_find($pdo, $rawKey, 'id, name, category, price, description, image, status' . stock_select($pdo));

        if (!$product) {
            $state = 'notfound';
            http_response_code(404);
        } elseif ($rawKey !== product_key($product)) {
            // Kode benar tetapi nama di alamat berbeda (mis. nama produk sudah diganti):
            // arahkan ke alamat yang benar.
            header('Location: ' . product_url($product), true, 301);
            exit;
        }
    } catch (PDOException $e) {
        error_log('Gagal memuat detail produk: ' . $e->getMessage());
        $state = 'error';
        http_response_code(500);
    }
}

$available = $state === 'ok' && stock_can_buy($product);
$soldOut   = $state === 'ok' && $product['status'] === 'active' && !$available;   // aktif tetapi stok habis
$stockTag  = ($state === 'ok' && $product['status'] === 'active') ? stock_label($product) : null;
$backUrl   = 'index.php';
$photo     = '';
$paragraphs = [];
$specTitle  = '';
$specBody   = '';

if ($state === 'ok') {
    if (isset($categoryLabels[$product['category']])) {
        $backUrl .= '?kategori=' . $product['category'];
    }
    if (!empty($product['image'])) {
        $photo = asset_image('products/' . basename($product['image']));
    }
    [$paragraphs, $specTitle, $specBody] = split_product_description($product['description']);
}

$waReady   = whatsapp_url() !== '';

// Pesan sekali tampil (mis. setelah menambah ke keranjang)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---------- Layout ----------
$pageTitle = ($state === 'ok' ? $product['name'] . ' - ' : '') . "Bian's Cake";
$pageCss   = [];
$navActive = 'home';
$navBump   = $flash && ($flash['type'] ?? '') === 'success' && !empty($flash['link']);   // baru menambah ke keranjang

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';

$categoryLabel = $state === 'ok' ? ($categoryLabels[$product['category']] ?? '') : '';
?>

        <div class="container page-head">
            <nav class="crumbs" aria-label="Lokasi halaman">
                <a href="index.php#menu">Menu</a>
<?php if ($categoryLabel !== ''): ?>
                <?= icon('chevron-right', 'ico--sm') ?>
                <a href="<?= e($backUrl) ?>#menu"><?= e($categoryLabel) ?></a>
<?php endif; ?>
<?php if ($state === 'ok'): ?>
                <?= icon('chevron-right', 'ico--sm') ?>
                <span aria-current="page"><?= e($product['name']) ?></span>
<?php endif; ?>
            </nav>
        </div>

        <div class="container">
<?php if ($flash): ?>
            <p class="alert <?= ($flash['type'] ?? '') === 'success' ? 'alert--ok' : 'alert--error' ?> page-flash" role="status">
                <?= icon(($flash['type'] ?? '') === 'success' ? 'check-circle' : 'alert') ?>
                <span><?= e($flash['message'] ?? '') ?><?php if (!empty($flash['link']['url']) && preg_match('/^[a-z_]+\.php$/', (string) $flash['link']['url']) === 1): ?> <a href="<?= e($flash['link']['url']) ?>"><?= e($flash['link']['label'] ?? 'Lihat') ?></a><?php endif; ?></span>
            </p>
<?php endif; ?>

<?php if ($state !== 'ok'): ?>
            <div class="card message-card">
                <?= icon('cake', 'ico--lg') ?>
                <h1 class="message-card__title"><?= $state === 'invalid' ? 'Alamat produk tidak valid' : ($state === 'notfound' ? 'Produk tidak ditemukan' : 'Produk belum dapat dimuat') ?></h1>
                <p><?= $state === 'error' ? 'Muat ulang halaman ini sebentar lagi.' : 'Kue yang kamu cari mungkin sudah tidak dijual. Lihat pilihan kue lainnya di menu.' ?></p>
                <a class="btn" href="index.php#menu">Lihat menu</a>
            </div>
<?php else: ?>
            <article class="pd<?= $available ? '' : ' is-unavailable' ?>">
                <div class="pd__media">
<?php if ($photo !== ''): ?>
                    <img src="<?= $photo ?>" alt="<?= e($product['name']) ?>" width="560" height="700" style="view-transition-name: kue-<?= e(product_key($product)) ?>">
<?php else: ?>
                    <span class="product__placeholder"><?= icon('cake', 'ico--lg') ?></span>
<?php endif; ?>
                </div>

                <div class="pd__info">
<?php if ($categoryLabel !== ''): ?>
                    <span class="badge badge--plain"><?= e($categoryLabel) ?></span>
<?php endif; ?>
                    <h1 class="pd__name"><?= e($product['name']) ?></h1>

                    <div class="pd__meta">
                        <span class="price-tag pd__price"><?= e(rupiah($product['price'])) ?></span>
<?php if ($stockTag): ?>
                        <span class="stock stock--lg <?= $stockTag['class'] ?>"><?= icon($available ? 'package' : 'x', 'ico--sm') ?> <?= e($available ? ($stockTag['class'] === 'stock--low' ? 'Tinggal ' . stock_of($product) . ' lagi' : 'Stok tersedia: ' . stock_of($product)) : 'Stok habis') ?></span>
<?php else: ?>
                        <span class="badge <?= $available ? 'badge--ok' : 'badge--off' ?>"><?= $available ? 'Tersedia' : 'Tidak tersedia' ?></span>
<?php endif; ?>
                    </div>

                    <div class="pd__desc">
<?php if ($paragraphs): ?>
<?php foreach ($paragraphs as $paragraph): ?>
                        <p><?= nl2br(e($paragraph)) ?></p>
<?php endforeach; ?>
<?php elseif ($specTitle === ''): ?>
                        <p class="pd__muted">Deskripsi kue ini belum tersedia. Tanyakan detailnya lewat WhatsApp.</p>
<?php endif; ?>
                    </div>

                    <div class="pd__actions">
<?php if ($available): ?>
                        <a class="btn btn--lg" href="<?= e(product_url($product, 'checkout.php')) ?>">Beli Sekarang</a>
<?php else: ?>
                        <button class="btn btn--lg" type="button" disabled>Beli Sekarang</button>
<?php endif; ?>
                        <form method="post" action="cart_add.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="return" value="detail">
                            <input type="hidden" name="kue" value="<?= e(product_key($product)) ?>">
                            <button class="btn btn--lg btn--soft" type="submit"<?= $available ? '' : ' disabled' ?>><?= icon('bag-plus') ?> Tambah ke keranjang</button>
                        </form>
                    </div>
<?php if (!$available): ?>
                    <p class="pd__muted"><?= $soldOut ? 'Stok kue ini sedang habis.' : 'Kue ini sedang tidak tersedia.' ?> Tanyakan jadwal tersedianya lewat WhatsApp.</p>
<?php endif; ?>

                    <ul class="pd__notes">
<?php if ($product['category'] === 'birthday_cake'): ?>
                        <li><?= icon('calendar') ?><span>Pilih tanggal ambil atau antar (3 atau 7 hari lagi) saat memesan.</span></li>
<?php endif; ?>
                        <li><?= icon('truck') ?><span>Diantar ke seluruh Kabupaten Indramayu, atau ambil sendiri di toko.</span></li>
<?php if ($waReady): ?>
                        <li><?= icon('chat') ?><span>Ada pertanyaan? <a href="<?= e(product_url($product, 'whatsapp.php')) ?>">Tanya tentang kue ini via WhatsApp</a></span></li>
<?php endif; ?>
                    </ul>
                </div>
            </article>

<?php if ($specTitle !== ''): ?>
            <section class="card pd__spec" aria-labelledby="spec-title">
                <h2 class="pd__spec-title" id="spec-title"><?= e(rtrim($specTitle, ':')) ?></h2>
<?php if ($specBody !== ''): ?>
                <p class="pd__spec-body"><?= e($specBody) ?></p>
<?php endif; ?>
            </section>
<?php endif; ?>
<?php endif; ?>
        </div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
