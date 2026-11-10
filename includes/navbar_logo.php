<?php
/**
 * Navbar sederhana (hanya logo) untuk halaman Detail Produk dan WhatsApp,
 * sesuai desain Figma "Detail Produk". Memakai gaya .site-nav dari customer.css.
 *
 * Membutuhkan $baseUrl (dari includes/public_session.php atau auth_check.php).
 * File gambar (opsional): assets/images/logo/logo-bians-cake.png
 *   (jika belum ada, logo tampil sebagai teks)
 */

require_once __DIR__ . '/helpers.php';

$base    = e($baseUrl ?? '');
$logoImg = asset_image('logo/logo-bians-cake.png');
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
        </div>
    </nav>