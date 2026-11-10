<?php
/**
 * Halaman WhatsApp (PUBLIK): bertanya tentang produk atau website.
 * WhatsApp BUKAN untuk checkout, pemesanan, atau pembayaran.
 *
 * URL: customer/whatsapp.php            (pertanyaan umum)
 *      customer/whatsapp.php?id=<id>    (pertanyaan tentang satu produk)
 *
 * Nomor diatur di config/whatsapp.php.
 *
 * File gambar yang dipakai (letakkan sendiri):
 *   assets/images/icons/whatsapp.svg      logo WhatsApp pada tombol (opsional)
 *   assets/images/icons/arrow-back.svg    panah putih pada tombol Kembali
 *   assets/images/products/<foto produk>  jika halaman dibuka dengan ?id=
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp.php';

// ---------- Produk (opsional) ----------
$rawId     = $_GET['id'] ?? null;
$productId = is_string($rawId)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

$product = null;
if ($productId !== false) {
    try {
        $stmt = $pdo->prepare('SELECT id, name, price, image FROM products WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $productId]);
        $product = $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        error_log('Gagal memuat produk untuk halaman WhatsApp: ' . $e->getMessage());
    }
}

$message = $product
    ? 'Halo Bian\'s Cake, saya ingin bertanya tentang produk ' . $product['name'] . '.'
    : 'Halo Bian\'s Cake, saya ingin bertanya tentang produk dan website Bian\'s Cake.';

$waUrl     = whatsapp_url($message);
$backUrl   = $product ? 'product_detail.php?id=' . (int) $product['id'] : 'index.php';
$photo     = ($product && !empty($product['image'])) ? asset_image('products/' . basename($product['image'])) : '';
$waImg     = asset_image('icons/whatsapp.svg');
$backImg   = asset_image('icons/arrow-back.svg');

// ---------- Layout ----------
$pageTitle = "Tanya via WhatsApp - Bian's Cake";
$pageCss   = ['customer.css', 'subpage.css'];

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
        <h1 class="sub-title">Tanya via WhatsApp</h1>
    </div>

    <section class="sub-panel" aria-label="Tanya via WhatsApp">
        <div class="sub-card wa-card">

            <h2 class="wa-card__heading">Punya Pertanyaan?</h2>
            <p class="wa-card__lead">Tanyakan seputar produk dan website Bian’s Cake langsung melalui WhatsApp.</p>

<?php if ($product): ?>
            <div class="wa-product">
                <div class="wa-product__photo">
<?php if ($photo !== ''): ?>
                    <img src="<?= $photo ?>" alt="<?= e($product['name']) ?>">
<?php endif; ?>
                </div>
                <div class="wa-product__info">
                    <p class="wa-product__label">Pertanyaan tentang</p>
                    <p class="wa-product__name"><?= e($product['name']) ?></p>
                    <p class="wa-product__price"><?= e(rupiah($product['price'])) ?></p>
                </div>
            </div>
<?php endif; ?>

<?php if ($waUrl !== ''): ?>
            <div class="wa-message">
                <p class="wa-message__label">Pesan yang akan dikirim:</p>
                <p class="wa-message__text"><?= e($message) ?></p>
            </div>

            <a class="wa-button" href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer">
<?php if ($waImg !== ''): ?>
                <img src="<?= $waImg ?>" alt="">
<?php endif; ?>
                Chat via WhatsApp
            </a>
            <p class="wa-number">Nomor WhatsApp: <?= e(whatsapp_display()) ?></p>
<?php else: ?>
            <p class="wa-unavailable">Nomor WhatsApp belum diatur.</p>
<?php endif; ?>

            <p class="wa-note">
                WhatsApp hanya untuk bertanya tentang produk dan website.
                Untuk memesan dan membayar, gunakan tombol <strong>Beli Sekarang</strong> di website.
            </p>

        </div>
    </section>

<?php require __DIR__ . '/../includes/footer.php'; ?>