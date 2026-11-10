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
 * File gambar: assets/images/products/<foto produk> (jika halaman dibuka dengan ?id=).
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

// ---------- Layout ----------
$pageTitle = "Tanya via WhatsApp - Bian's Cake";

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';
?>

        <div class="container page-head">
            <a class="back-link" href="<?= e($backUrl) ?>"><?= icon('arrow-left', 'ico--sm') ?> Kembali</a>
            <h1 class="page-title">Tanya via WhatsApp</h1>
            <p class="page-lead">Tanyakan seputar kue, desain kustom, atau cara memesan. Pesan di bawah sudah kami siapkan, kamu tinggal kirim.</p>
        </div>

        <div class="container">
            <section class="card wa-card" aria-label="Tanya via WhatsApp">
<?php if ($product): ?>
                <div class="wa-product">
                    <span class="wa-product__photo">
<?php if ($photo !== ''): ?>
                        <img src="<?= $photo ?>" alt="<?= e($product['name']) ?>">
<?php else: ?>
                        <?= icon('cake', 'ico--lg') ?>
<?php endif; ?>
                    </span>
                    <div>
                        <p class="wa-product__label">Pertanyaan tentang</p>
                        <p class="wa-product__name"><?= e($product['name']) ?></p>
                        <span class="price-tag"><?= e(rupiah($product['price'])) ?></span>
                    </div>
                </div>
<?php endif; ?>

<?php if ($waUrl !== ''): ?>
                <div class="wa-bubble">
                    <p class="wa-bubble__label">Pesan yang akan dikirim</p>
                    <p class="wa-bubble__text"><?= e($message) ?></p>
                </div>

                <a class="btn btn--lg btn--wa btn--block" href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer"><?= icon('chat') ?> Buka WhatsApp</a>
                <p class="wa-number">Nomor WhatsApp Bian’s Cake: <strong><?= e(whatsapp_display()) ?></strong></p>
<?php else: ?>
                <p class="alert alert--info"><?= icon('alert') ?><span>Nomor WhatsApp toko belum diatur. Hubungi kami lewat halaman <a href="contact.php">Kontak</a>.</span></p>
<?php endif; ?>

                <p class="wa-note">Untuk memesan dan membayar, gunakan tombol <strong>Beli Sekarang</strong> di halaman kue agar pesananmu tercatat.</p>
            </section>
        </div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
