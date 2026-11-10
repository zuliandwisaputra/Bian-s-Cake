<?php
/**
 * Footer publik Bian's Cake + penutup halaman (</div></body></html>).
 *
 * Dipakai di akhir halaman publik/customer:
 *   require __DIR__ . '/../includes/footer.php';
 * Opsional: isi $showSiteFooter = false; sebelum include untuk menyembunyikan footer
 * (dipakai halaman pemesanan). Halaman admin memakai includes/admin_footer.php,
 * jadi footer ini tidak tampil di admin.
 *
 * Data yang dipakai (tidak ada data baru): config/contact.php (alamat, email, telepon,
 * Instagram, Facebook) dan config/whatsapp.php (nomor WhatsApp). Bagian yang datanya
 * kosong otomatis disembunyikan. Gaya: assets/css/footer.css (dimuat oleh includes/header.php).
 * Membutuhkan $baseUrl (dari includes/public_session.php atau auth_check.php).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/whatsapp.php';

$showSiteFooter = $showSiteFooter ?? true;

if ($showSiteFooter) {
    $footerBase    = e($baseUrl ?? '');
    $footerFile    = __DIR__ . '/../config/contact.php';
    $footerContact = is_file($footerFile) ? include $footerFile : [];
    $footerContact = is_array($footerContact) ? $footerContact : [];

    $footerText = static fn(string $key): string => trim((string) ($footerContact[$key] ?? ''));
    $footerUrl  = static function (string $key) use ($footerContact): string {
        $url = trim((string) ($footerContact[$key] ?? ''));
        return preg_match('#^https?://#i', $url) === 1 ? $url : '';
    };

    $footerAddress   = $footerText('address');
    $footerEmail     = $footerText('email');
    $footerPhone     = $footerText('phone');
    $footerPhoneTel  = preg_replace('/[^0-9+]/', '', $footerPhone);
    $footerInstagram = $footerUrl('instagram_url');
    $footerFacebook  = $footerUrl('facebook_url');
    $footerWaReady   = whatsapp_url() !== '';
    $footerHasContact = $footerAddress !== '' || $footerEmail !== '' || $footerPhone !== '' || $footerWaReady
        || $footerInstagram !== '' || $footerFacebook !== '';
}
?>
<?php if ($showSiteFooter): ?>
    <footer class="site-footer">
        <div class="site-footer__inner">

            <div class="site-footer__col site-footer__brand">
                <a class="site-footer__logo" href="<?= $footerBase ?>/customer/index.php">Bian’s Cake</a>
                <p class="site-footer__script">Baked with Poetic Simplicity</p>
                <p class="site-footer__desc">Sentuhan klasik kue basah dan cantiknya kue ulang tahun, dibuat khusus untukmu</p>
            </div>

            <nav class="site-footer__col" aria-label="Navigasi footer">
                <h2 class="site-footer__title">Navigasi</h2>
                <ul class="site-footer__list">
                    <li><a href="<?= $footerBase ?>/customer/index.php">Home</a></li>
                    <li><a href="<?= $footerBase ?>/customer/contact.php">Kontak</a></li>
                    <li><a href="<?= $footerBase ?>/customer/cart.php">Keranjang</a></li>
<?php if ($footerWaReady): ?>
                    <li><a href="<?= $footerBase ?>/customer/whatsapp.php">Tanya via WhatsApp</a></li>
<?php endif; ?>
                </ul>
            </nav>

            <nav class="site-footer__col" aria-label="Kategori produk">
                <h2 class="site-footer__title">Kategori</h2>
                <ul class="site-footer__list">
                    <li><a href="<?= $footerBase ?>/customer/index.php?kategori=birthday_cake">Birthday Cake</a></li>
                    <li><a href="<?= $footerBase ?>/customer/index.php?kategori=kue_basah">Kue Basah</a></li>
                </ul>
            </nav>

<?php if ($footerHasContact): ?>
            <div class="site-footer__col">
                <h2 class="site-footer__title">Hubungi Kami</h2>
                <ul class="site-footer__list site-footer__contact">
<?php if ($footerAddress !== ''): ?>
                    <li><span class="site-footer__label">Alamat</span><span><?= e($footerAddress) ?></span></li>
<?php endif; ?>
<?php if ($footerEmail !== ''): ?>
                    <li><span class="site-footer__label">Email</span><a href="mailto:<?= e($footerEmail) ?>"><?= e($footerEmail) ?></a></li>
<?php endif; ?>
<?php if ($footerPhone !== ''): ?>
                    <li><span class="site-footer__label">Telepon</span><a href="tel:<?= e($footerPhoneTel) ?>"><?= e($footerPhone) ?></a></li>
<?php endif; ?>
<?php if ($footerWaReady): ?>
                    <li><span class="site-footer__label">WhatsApp</span><a href="<?= $footerBase ?>/customer/whatsapp.php"><?= e(whatsapp_display()) ?></a></li>
<?php endif; ?>
<?php if ($footerInstagram !== '' || $footerFacebook !== ''): ?>
                    <li class="site-footer__social"><span class="site-footer__label">Media Sosial</span>
<?php if ($footerInstagram !== ''): ?>
                        <a href="<?= e($footerInstagram) ?>" target="_blank" rel="noopener noreferrer">Instagram</a>
<?php endif; ?>
<?php if ($footerFacebook !== ''): ?>
                        <a href="<?= e($footerFacebook) ?>" target="_blank" rel="noopener noreferrer">Facebook</a>
<?php endif; ?>
                    </li>
<?php endif; ?>
                </ul>
            </div>
<?php endif; ?>

        </div>

        <div class="site-footer__bottom">
            <p>&copy; <?= date('Y') ?> Bian’s Cake. Seluruh hak cipta dilindungi.</p>
        </div>
    </footer>
<?php endif; ?>

</div><!-- /.page -->
</body>
</html>
