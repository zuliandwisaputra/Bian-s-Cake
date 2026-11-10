<?php
/**
 * Halaman Kontak (customer) - mengikuti desain Figma "Kontak".
 * Halaman PUBLIK: bisa dibuka tamu, customer, dan admin tanpa login.
 *
 * File gambar yang dipakai (letakkan sendiri, lihat daftar di bawah):
 *   assets/images/icons/location.svg            ikon pin lokasi (baris Toko)
 *   assets/images/icons/email.svg               ikon amplop (baris Email)
 *   assets/images/icons/phone.svg               ikon telepon (baris Call)
 *   assets/images/icons/instagram.svg           logo Instagram (di bawah kartu)
 *   assets/images/icons/facebook.svg            logo Facebook (di bawah kartu)
 *   assets/images/social/instagram-profile.jpg  tangkapan layar profil Instagram
 *   assets/images/social/facebook-profile.jpg   tangkapan layar profil Facebook
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../includes/helpers.php';

// ---------- Data kontak (ubah di config/contact.php) ----------
$contact = require __DIR__ . '/../config/contact.php';

$items = [
    [
        'label' => 'Toko :',
        'icon'  => 'icons/location.svg',
        'text'  => $contact['address'],
        'href'  => '',
    ],
    [
        'label' => 'Email :',
        'icon'  => 'icons/email.svg',
        'text'  => $contact['email'],
        'href'  => 'mailto:' . $contact['email'],
    ],
    [
        'label' => 'Call :',
        'icon'  => 'icons/phone.svg',
        'text'  => $contact['phone'],
        'href'  => 'tel:' . preg_replace('/[^0-9+]/', '', $contact['phone']),
    ],
];

$socials = [
    [
        'name'  => 'Instagram',
        'url'   => $contact['instagram_url'],
        'icon'  => 'icons/instagram.svg',
        'photo' => 'social/instagram-profile.jpg',
    ],
    [
        'name'  => 'Facebook',
        'url'   => $contact['facebook_url'],
        'icon'  => 'icons/facebook.svg',
        'photo' => 'social/facebook-profile.jpg',
    ],
];

// ---------- Layout ----------
$pageTitle = "Kontak - Bian's Cake";
$pageCss   = ['customer.css'];
$navActive = 'kontak';

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';
?>

    <div class="page-heading">
        <h1 class="page-title">Kontak Kami</h1>
    </div>

    <section class="contact-panel" aria-label="Kontak Bian’s Cake">
        <div class="contact-card">

            <h2 class="contact-card__heading">Hubungi Kami</h2>

            <ul class="contact-list">
<?php foreach ($items as $item): ?>
<?php $icon = asset_image($item['icon']); ?>
                <li class="contact-item">
                    <span class="contact-item__icon">
<?php if ($icon !== ''): ?>
                        <img src="<?= $icon ?>" alt="">
<?php endif; ?>
                    </span>
                    <span class="contact-item__label"><?= e($item['label']) ?></span>
                    <p class="contact-item__value">
<?php if ($item['href'] !== ''): ?>
                        <a href="<?= e($item['href']) ?>"><?= e($item['text']) ?></a>
<?php else: ?>
                        <?= e($item['text']) ?>

<?php endif; ?>
                    </p>
                </li>
<?php endforeach; ?>
            </ul>

            <h2 class="contact-card__heading contact-card__heading--social">Media Sosial : Bian’s Cake</h2>

            <div class="social-grid">
<?php foreach ($socials as $social): ?>
<?php
    $photo   = asset_image($social['photo']);
    $icon    = asset_image($social['icon']);
    $hasLink = preg_match('#^https?://#i', $social['url']) === 1;
?>
                <div class="social-item">
                    <div class="social-card">
                        <div class="social-card__photo">
<?php if ($photo !== ''): ?>
                            <img src="<?= $photo ?>" alt="Profil <?= e($social['name']) ?> Bian’s Cake" loading="lazy">
<?php endif; ?>
                        </div>
                    </div>

<?php if ($hasLink): ?>
                    <a class="social-link" href="<?= e($social['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($social['name']) ?> Bian’s Cake">
<?php else: ?>
                    <span class="social-link" title="<?= e($social['name']) ?>">
<?php endif; ?>
<?php if ($icon !== ''): ?>
                        <img src="<?= $icon ?>" alt="">
<?php endif; ?>
<?php if ($hasLink): ?>
                    </a>
<?php else: ?>
                    </span>
<?php endif; ?>
                </div>
<?php endforeach; ?>
            </div>

        </div>
    </section>

<?php require __DIR__ . '/../includes/footer.php'; ?>