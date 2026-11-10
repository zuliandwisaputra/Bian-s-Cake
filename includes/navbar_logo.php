<?php
/**
 * Navbar ringkas untuk halaman pemesanan dan pembayaran (checkout.php, payment.php):
 * hanya logo dan tanda pembayaran aman, supaya pelanggan fokus menyelesaikan pesanan.
 * Membuka <main id="main">; ditutup oleh includes/footer.php.
 *
 * Membutuhkan $baseUrl (dari includes/public_session.php).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';

$base    = e($baseUrl ?? '');
$logoImg = asset_image('logo/logo-bians-cake.png');
?>
    <header class="site-header site-header--focus">
        <div class="container nav nav--focus">
            <a class="brand" href="<?= $base ?>/customer/index.php" aria-label="Bian’s Cake, ke beranda">
<?php if ($logoImg !== ''): ?>
                <img src="<?= $logoImg ?>" alt="Bian’s Cake">
<?php else: ?>
                Bian’s Cake
<?php endif; ?>
            </a>
            <p class="nav__secure"><?= icon('shield', 'ico--sm') ?> Pembayaran aman lewat Midtrans</p>
        </div>
        <div class="piping" aria-hidden="true"></div>
    </header>

    <main id="main" class="site-main">
