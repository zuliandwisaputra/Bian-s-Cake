<?php
/**
 * Halaman Kontak (customer). Halaman PUBLIK: bisa dibuka tamu, customer, dan admin tanpa login.
 *
 * Data kontak & lokasi toko (peta, jam buka) diubah di config/contact.php; nomor WhatsApp di
 * config/whatsapp.php. Bagian "Lokasi toko" punya jangkar #lokasi (dituju dari beranda & footer).
 * Peta memakai Google Maps tanpa API key (iframe, dimuat saat mendekati layar).
 * File gambar yang dipakai (opsional):
 *   assets/images/social/instagram-profile.jpg  tangkapan layar profil Instagram
 *   assets/images/social/facebook-profile.jpg   tangkapan layar profil Facebook
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp.php';
require_once __DIR__ . '/../includes/location.php';

// ---------- Data kontak (ubah di config/contact.php) ----------
$contact = require __DIR__ . '/../config/contact.php';
$loc     = store_location();

$items = [
    [
        'label' => 'Toko',
        'icon'  => 'pin',
        'text'  => $contact['address'],
        'href'  => '#lokasi',
        'cta'   => 'Lihat peta lokasi',
    ],
    [
        'label' => 'Email',
        'icon'  => 'mail',
        'text'  => $contact['email'],
        'href'  => 'mailto:' . $contact['email'],
        'cta'   => '',
    ],
    [
        'label' => 'Telepon',
        'icon'  => 'phone',
        'text'  => $contact['phone'],
        'href'  => 'tel:' . preg_replace('/[^0-9+]/', '', $contact['phone']),
        'cta'   => '',
    ],
];

$socials = [
    [
        'name'  => 'Instagram',
        'url'   => $contact['instagram_url'],
        'icon'  => 'instagram',
        'photo' => 'social/instagram-profile.jpg',
    ],
    [
        'name'  => 'Facebook',
        'url'   => $contact['facebook_url'],
        'icon'  => 'facebook',
        'photo' => 'social/facebook-profile.jpg',
    ],
];

$waUrl = whatsapp_url("Halo Bian's Cake, saya ingin bertanya.");

// ---------- Layout ----------
$pageTitle = "Kontak - Bian's Cake";
$navActive = 'kontak';

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';
?>

        <div class="container page-head">
            <h1 class="page-title">Kontak kami</h1>
            <p class="page-lead">Tanya stok, desain kue kustom, atau status pesananmu lewat WhatsApp, telepon, atau email. Bisa juga datang langsung ke toko.</p>
        </div>

        <div class="container contact">
            <section class="card contact__card" aria-labelledby="contact-title">
                <h2 class="contact__title" id="contact-title">Hubungi Bian’s Cake</h2>
                <ul class="contact__list">
<?php foreach ($items as $item): ?>
<?php if (trim((string) $item['text']) === '') { continue; } ?>
                    <li class="contact__item">
                        <span class="contact__icon"><?= icon($item['icon']) ?></span>
                        <div>
                            <p class="contact__label"><?= e($item['label']) ?></p>
<?php if ($item['cta'] !== ''): ?>
                            <p class="contact__value"><?= e($item['text']) ?></p>
                            <a class="contact__link" href="<?= e($item['href']) ?>"><?= e($item['cta']) ?></a>
<?php else: ?>
                            <a class="contact__value" href="<?= e($item['href']) ?>"><?= e($item['text']) ?></a>
<?php endif; ?>
                        </div>
                    </li>
<?php endforeach; ?>
                </ul>
<?php if ($waUrl !== ''): ?>
                <a class="btn btn--lg btn--wa btn--block" href="<?= e($waUrl) ?>" target="_blank" rel="noopener noreferrer"><?= icon('chat') ?> Chat WhatsApp <?= e(whatsapp_display()) ?></a>
<?php endif; ?>
            </section>

            <section class="contact__social" aria-labelledby="social-title">
                <h2 class="contact__title" id="social-title">Lihat karya terbaru kami</h2>
                <div class="social-grid">
<?php foreach ($socials as $social): ?>
<?php
    $photo   = asset_image($social['photo']);
    $hasLink = preg_match('#^https?://#i', (string) $social['url']) === 1;
    $tag     = $hasLink ? 'a' : 'div';
?>
                    <<?= $tag ?> class="social-card"<?= $hasLink ? ' href="' . e($social['url']) . '" target="_blank" rel="noopener noreferrer"' : '' ?>>
                        <span class="social-card__photo">
<?php if ($photo !== ''): ?>
                            <img src="<?= $photo ?>" alt="Profil <?= e($social['name']) ?> Bian’s Cake" loading="lazy">
<?php endif; ?>
                        </span>
                        <span class="social-card__name"><?= icon($social['icon']) ?> <?= e($social['name']) ?></span>
                    </<?= $tag ?>>
<?php endforeach; ?>
                </div>
            </section>
        </div>

<?php if ($loc['embed_url'] !== ''): ?>
        <section class="container location" id="lokasi" aria-labelledby="lokasi-title">
            <div class="shopfront">
            <div class="shopfront__awning" aria-hidden="true"><span class="shopfront__sign">Bian’s Cake</span></div>
            <div class="card location__card">
                <div class="location__map">
                    <span class="location__placeholder" aria-hidden="true"><?= icon('map') ?><span>Memuat peta…</span></span>
                    <iframe src="<?= e($loc['embed_url']) ?>" title="Peta lokasi toko Bian’s Cake" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
                    <span class="location__bubble" aria-hidden="true"><?= icon('pin', 'ico--sm') ?> Toko kami di sini!</span>
                </div>
                <div class="location__info">
                    <div class="location__head">
                        <p class="location__eyebrow"><?= icon('pin', 'ico--sm') ?> Lokasi toko</p>
                        <h2 class="location__title" id="lokasi-title">Mampir ke Bian’s Cake</h2>
                        <?= store_mascot_svg('location__mascot') ?>
                    </div>
<?php if ($loc['address'] !== ''): ?>
                    <p class="location__address"><?= e($loc['address']) ?></p>
<?php endif; ?>
<?php if ($loc['hours']): ?>
                    <div class="location__hours">
                        <p class="location__label"><?= icon('clock', 'ico--sm') ?> Jam buka</p>
                        <dl>
<?php foreach ($loc['hours'] as $row): ?>
                            <div><dt><?= e($row['days']) ?></dt><dd><?= e($row['time']) ?></dd></div>
<?php endforeach; ?>
                        </dl>
                    </div>
<?php endif; ?>
                    <ul class="location__notes">
                        <li><?= icon('store', 'ico--sm') ?> Pesanan bisa diambil langsung di toko.</li>
                        <li><?= icon('truck', 'ico--sm') ?> Diantar ke seluruh Kabupaten Indramayu.</li>
                    </ul>
                    <div class="location__actions">
                        <a class="btn" href="<?= e($loc['directions_url']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('map') ?> Petunjuk arah</a>
                        <a class="btn btn--ghost" href="<?= e($loc['maps_url']) ?>" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a>
                    </div>
                </div>
            </div>
            </div>
        </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
