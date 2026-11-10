<?php
/**
 * Halaman Kontak (customer). Halaman PUBLIK: bisa dibuka tamu, customer, dan admin tanpa login.
 *
 * Data kontak diubah di config/contact.php; nomor WhatsApp di config/whatsapp.php.
 * File gambar yang dipakai (opsional):
 *   assets/images/social/instagram-profile.jpg  tangkapan layar profil Instagram
 *   assets/images/social/facebook-profile.jpg   tangkapan layar profil Facebook
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/whatsapp.php';

// ---------- Data kontak (ubah di config/contact.php) ----------
$contact = require __DIR__ . '/../config/contact.php';

$items = [
    [
        'label' => 'Toko',
        'icon'  => 'pin',
        'text'  => $contact['address'],
        'href'  => $contact['address'] !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($contact['address']) : '',
        'cta'   => 'Buka di Google Maps',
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
            <p class="page-lead">Tanya stok, desain kue kustom, atau status pesananmu lewat WhatsApp, telepon, atau email.</p>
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
                            <a class="contact__link" href="<?= e($item['href']) ?>" target="_blank" rel="noopener noreferrer"><?= e($item['cta']) ?></a>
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

<?php require __DIR__ . '/../includes/footer.php'; ?>
