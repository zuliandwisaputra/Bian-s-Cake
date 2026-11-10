<?php
/**
 * Detail Produk (PUBLIK) - mengikuti desain Figma "Detail Produk".
 * Bisa dibuka tamu, customer, dan admin tanpa login.
 *
 * URL: customer/product_detail.php?id=<id produk>
 *
 * Deskripsi produk (kolom products.description):
 *   - Teks sebelum baris "Detail Spesifikasi Produk:" tampil di samping foto.
 *   - Baris "Detail Spesifikasi Produk:" dan teks sesudahnya tampil sebagai
 *     blok spesifikasi di bawah foto. Pisahkan paragraf dengan baris kosong.
 *
 * File gambar yang dipakai (letakkan sendiri):
 *   assets/images/products/<nama file di kolom products.image>   foto produk
 *   assets/images/icons/cart.svg                                 ikon tambah ke keranjang
 *   assets/images/icons/arrow-back.svg                           panah putih pada tombol Kembali
 *   assets/images/icons/whatsapp.svg                             logo WhatsApp (opsional)
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp.php';
require_once __DIR__ . '/../includes/csrf.php';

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

// ---------- Validasi ID dari URL ----------
$rawId     = $_GET['id'] ?? null;
$productId = is_string($rawId)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

$state   = 'ok';   // ok | invalid | notfound | error
$product = null;

if ($productId === false) {
    $state = 'invalid';
    http_response_code(400);
} else {
    try {
        $stmt = $pdo->prepare(
            'SELECT id, name, category, price, description, image, status
               FROM products WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $productId]);
        $product = $stmt->fetch();

        if (!$product) {
            $state = 'notfound';
            http_response_code(404);
        }
    } catch (PDOException $e) {
        error_log('Gagal memuat detail produk: ' . $e->getMessage());
        $state = 'error';
        http_response_code(500);
    }
}

$available = $state === 'ok' && $product['status'] === 'active';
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
$cartImg   = asset_image('icons/cart.svg');
$backImg   = asset_image('icons/arrow-back.svg');
$waImg     = asset_image('icons/whatsapp.svg');

// Pesan sekali tampil (mis. setelah menambah ke keranjang)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---------- Layout ----------
$pageTitle = ($state === 'ok' ? $product['name'] . ' - ' : '') . "Bian's Cake";
$pageCss   = ['customer.css', 'subpage.css', 'cart.css'];

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar_logo.php';
?>

    <div class="sub-topbar">
        <a class="sub-back" href="<?= e($backUrl) ?>">
            <span class="sub-back__pill">
                <span>Kembali</span>
                <span class="sub-back__icon" aria-hidden="true">
<?php if ($backImg !== ''): ?>
                    <img src="<?= $backImg ?>" alt="">
<?php else: ?>
                    &larr;
<?php endif; ?>
                </span>
            </span>
        </a>
        <h1 class="sub-title">Detail Produk</h1>
    </div>

    <section class="sub-panel" aria-label="Detail produk">
<?php if ($flash): ?>
        <p class="cart-flash is-<?= ($flash['type'] ?? '') === 'success' ? 'success' : 'error' ?>" role="status"><?= e($flash['message'] ?? '') ?><?php if (!empty($flash['link']['url']) && preg_match('/^[a-z_]+\.php$/', (string) $flash['link']['url']) === 1): ?> <a href="<?= e($flash['link']['url']) ?>"><?= e($flash['link']['label'] ?? 'Lihat') ?></a><?php endif; ?></p>
<?php endif; ?>
<?php if ($state !== 'ok'): ?>
        <div class="sub-card sub-card--message">
            <p class="sub-message">
<?php if ($state === 'invalid'): ?>
                Alamat produk tidak valid.
<?php elseif ($state === 'notfound'): ?>
                Produk tidak ditemukan.
<?php else: ?>
                Produk belum dapat dimuat. Silakan coba lagi nanti.
<?php endif; ?>
            </p>
            <a class="sub-link-btn" href="index.php">Lihat Katalog</a>
        </div>
<?php else: ?>
        <article class="sub-card pd<?= $available ? '' : ' is-unavailable' ?>">

            <div class="pd__top">
                <div class="pd__photo">
<?php if ($photo !== ''): ?>
                    <img src="<?= $photo ?>" alt="<?= e($product['name']) ?>">
<?php endif; ?>
                </div>

                <div class="pd__info">
                    <span class="pd__category"><?= e($categoryLabels[$product['category']] ?? '') ?></span>
                    <h2 class="pd__name"><?= e($product['name']) ?></h2>

                    <p class="pd__meta">
                        <span class="pd__price"><?= e(rupiah($product['price'])) ?></span>
                        <span class="pd__status<?= $available ? '' : ' is-off' ?>"><?= $available ? 'Tersedia' : 'Tidak tersedia' ?></span>
                    </p>

                    <div class="pd__desc">
<?php if ($paragraphs): ?>
<?php foreach ($paragraphs as $paragraph): ?>
                        <p><?= nl2br(e($paragraph)) ?></p>
<?php endforeach; ?>
<?php elseif ($specTitle === ''): ?>
                        <p>Deskripsi produk belum tersedia.</p>
<?php endif; ?>
                    </div>
                </div>
            </div>

<?php if ($specTitle !== ''): ?>
            <div class="pd__spec">
                <p class="pd__spec-title"><?= e($specTitle) ?></p>
<?php if ($specBody !== ''): ?>
                <p class="pd__spec-body"><?= e($specBody) ?></p>
<?php endif; ?>
            </div>
<?php endif; ?>

            <div class="pd__actions">
<?php if ($waReady): ?>
                <a class="pd__wa" href="whatsapp.php?id=<?= (int) $product['id'] ?>">
<?php if ($waImg !== ''): ?>
                    <img src="<?= $waImg ?>" alt="">
<?php endif; ?>
                    Tanya via WhatsApp
                </a>
<?php endif; ?>

                <div class="pd__buy">
                    <!-- Ikon cart = tambah ke keranjang (tamu boleh; diatur cart_add.php) -->
                    <form class="pd__cart-form" method="post" action="cart_add.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return" value="detail">
                        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                        <button class="pd__cart" type="submit" aria-label="Tambah <?= e($product['name']) ?> ke keranjang"<?= $available ? '' : ' disabled' ?>>
<?php if ($cartImg !== ''): ?>
                            <img src="<?= $cartImg ?>" alt="">
<?php endif; ?>
                        </button>
                    </form>

                    <!-- Beli Sekarang = langsung ke checkout -->
<?php if ($available): ?>
                    <a class="pd__buy-btn" href="checkout.php?product_id=<?= (int) $product['id'] ?>">Beli Sekarang</a>
<?php else: ?>
                    <button class="pd__buy-btn" type="button" disabled>Beli Sekarang</button>
<?php endif; ?>
                </div>
            </div>

        </article>
<?php endif; ?>
    </section>

<?php require __DIR__ . '/../includes/footer.php'; ?>