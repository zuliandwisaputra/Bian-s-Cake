<?php
/**
 * Footer publik Bian's Cake + penutup halaman (</main></div></body></html>).
 *
 * Dipakai di akhir halaman publik/customer:
 *   require __DIR__ . '/../includes/footer.php';
 * Opsional: isi $showSiteFooter = false; sebelum include untuk menampilkan footer ringkas
 * (dipakai halaman pemesanan). Halaman admin memakai includes/admin_footer.php.
 *
 * Data yang dipakai: config/contact.php (alamat, email, telepon, Instagram, Facebook) dan
 * config/whatsapp.php (nomor WhatsApp). Bagian yang datanya kosong otomatis disembunyikan.
 * Membutuhkan $baseUrl (dari includes/public_session.php).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/whatsapp.php';

$showSiteFooter = $showSiteFooter ?? true;
$footerBase     = e($baseUrl ?? '');

if ($showSiteFooter) {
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
    $footerHasContact = $footerAddress !== '' || $footerEmail !== '' || $footerPhone !== '' || $footerWaReady;
}
?>
    </main>

<?php if ($showSiteFooter): ?>
    <footer class="site-footer">
        <div class="piping piping--up" aria-hidden="true"></div>
        <div class="site-footer__body">
            <div class="container site-footer__grid">

                <div class="site-footer__brand">
                    <a class="brand brand--light" href="<?= $footerBase ?>/customer/index.php">Bian’s Cake</a>
                    <p class="script site-footer__script">Baked with Poetic Simplicity</p>
                    <p class="site-footer__desc">Sentuhan klasik kue basah dan cantiknya kue ulang tahun, dibuat khusus untukmu.</p>
<?php if ($footerInstagram !== '' || $footerFacebook !== ''): ?>
                    <div class="site-footer__social">
<?php if ($footerInstagram !== ''): ?>
                        <a href="<?= e($footerInstagram) ?>" target="_blank" rel="noopener noreferrer" aria-label="Instagram Bian’s Cake"><?= icon('instagram') ?></a>
<?php endif; ?>
<?php if ($footerFacebook !== ''): ?>
                        <a href="<?= e($footerFacebook) ?>" target="_blank" rel="noopener noreferrer" aria-label="Facebook Bian’s Cake"><?= icon('facebook') ?></a>
<?php endif; ?>
                    </div>
<?php endif; ?>
                </div>

                <nav class="site-footer__col" aria-label="Navigasi footer">
                    <h2 class="site-footer__title">Belanja</h2>
                    <ul>
                        <li><a href="<?= $footerBase ?>/customer/index.php?kategori=birthday_cake#menu">Birthday Cake</a></li>
                        <li><a href="<?= $footerBase ?>/customer/index.php?kategori=kue_basah#menu">Kue Basah</a></li>
                        <li><a href="<?= $footerBase ?>/customer/cart.php">Keranjang</a></li>
                        <li><a href="<?= $footerBase ?>/customer/orders.php">Pesanan Saya</a></li>
                    </ul>
                </nav>

                <nav class="site-footer__col" aria-label="Bantuan">
                    <h2 class="site-footer__title">Bantuan</h2>
                    <ul>
                        <li><a href="<?= $footerBase ?>/customer/contact.php">Kontak</a></li>
<?php if ($footerAddress !== ''): ?>
                        <li><a href="<?= $footerBase ?>/customer/contact.php#lokasi">Lokasi toko</a></li>
<?php endif; ?>
<?php if ($footerWaReady): ?>
                        <li><a href="<?= $footerBase ?>/customer/whatsapp.php">Tanya via WhatsApp</a></li>
<?php endif; ?>
                    </ul>
                </nav>

<?php if ($footerHasContact): ?>
                <div class="site-footer__col">
                    <h2 class="site-footer__title">Hubungi Kami</h2>
                    <ul class="site-footer__contact">
<?php if ($footerAddress !== ''): ?>
                        <li><?= icon('pin', 'ico--sm') ?><a href="<?= $footerBase ?>/customer/contact.php#lokasi" title="Lihat lokasi toko di peta"><?= e($footerAddress) ?></a></li>
<?php endif; ?>
<?php if ($footerWaReady): ?>
                        <li><?= icon('chat', 'ico--sm') ?><a href="<?= $footerBase ?>/customer/whatsapp.php">WhatsApp <?= e(whatsapp_display()) ?></a></li>
<?php endif; ?>
<?php if ($footerPhone !== ''): ?>
                        <li><?= icon('phone', 'ico--sm') ?><a href="tel:<?= e($footerPhoneTel) ?>"><?= e($footerPhone) ?></a></li>
<?php endif; ?>
<?php if ($footerEmail !== ''): ?>
                        <li><?= icon('mail', 'ico--sm') ?><a href="mailto:<?= e($footerEmail) ?>"><?= e($footerEmail) ?></a></li>
<?php endif; ?>
                    </ul>
                </div>
<?php endif; ?>

            </div>

            <div class="container site-footer__bottom">
                <p>&copy; <?= date('Y') ?> Bian’s Cake, Balongan, Indramayu.</p>
            </div>
        </div>
    </footer>
<?php else: ?>
    <footer class="mini-footer">
        <div class="container">
            <p>&copy; <?= date('Y') ?> Bian’s Cake. Butuh bantuan? <a href="<?= $footerBase ?>/customer/contact.php">Hubungi kami</a></p>
        </div>
    </footer>
<?php endif; ?>

</div><!-- /.page -->
</body>
</html>
