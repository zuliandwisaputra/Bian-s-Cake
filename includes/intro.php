<?php
/**
 * Animasi pembuka "kue dihias": tampil SEKALI setelah pembeli berhasil masuk.
 *  - auth/login.php menyalakan $_SESSION['bc_intro'] (pembeli, bukan admin, dan bukan saat
 *    melanjutkan pemesanan agar tidak menyela checkout).
 *  - includes/header.php memanggil intro_take() lalu intro_render() di awal <body>.
 * Urutan gerak diatur CSS (assets/css/site.css, bagian "Animasi pembuka"); motion.js hanya
 * menangani tombol Lewati / Esc dan membuang elemen setelah selesai. Tanpa JavaScript atau
 * dengan "kurangi gerakan", animasi ini tidak ditampilkan sama sekali.
 */

require_once __DIR__ . '/helpers.php';

if (!function_exists('intro_take')) {
    /** Nama depan pembeli bila animasi pembuka perlu tampil (sekaligus mematikan penandanya), atau null. */
    function intro_take(): ?string
    {
        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['bc_intro'])) {
            return null;
        }
        unset($_SESSION['bc_intro']);
        if (($_SESSION['role'] ?? '') !== 'customer') {
            return null;
        }
        $parts = preg_split('/\s+/u', trim((string) ($_SESSION['name'] ?? ''))) ?: [];

        return mb_substr((string) ($parts[0] ?? ''), 0, 20);
    }
}

if (!function_exists('intro_render')) {
    function intro_render(string $name): void
    {
        // Taburan sprinkles: arah (x, y), putaran, warna, jeda
        $sprinkles = [
            [-118, -70, 40, '#B0275C', 0], [-96, 10, -30, '#FFE8A3', 60], [-74, -112, 75, '#2F7A4F', 120],
            [-26, -128, -50, '#F6CAD7', 30], [30, -126, 20, '#8E1D49', 90], [82, -108, -70, '#FFE8A3', 10],
            [112, -54, 35, '#2F7A4F', 140], [106, 22, -20, '#B0275C', 50], [-60, 60, 60, '#8E1D49', 110],
            [62, 64, -45, '#F6CAD7', 70], [-130, -18, -80, '#8E1D49', 160], [128, -10, 85, '#F6CAD7', 20],
        ];
        ?>
<div class="intro">
    <div class="intro__stage">
        <div class="intro__art">
            <svg class="intro__cake" viewBox="0 0 160 150" aria-hidden="true" focusable="false">
                <ellipse class="intro__glow" cx="80" cy="24" rx="16" ry="16"/>
                <path class="intro__plate draw" pathLength="1" d="M14 138 H146" style="--d: 0s"/>
                <rect class="intro__tier intro__tier--bottom draw" pathLength="1" x="30" y="92" width="100" height="44" rx="10" style="--d: .1s"/>
                <path class="intro__drip draw" pathLength="1" d="M30 104 q8.33 11 16.67 0 q8.33 11 16.67 0 q8.33 11 16.66 0 q8.34 11 16.67 0 q8.33 11 16.67 0 q8.33 11 16.66 0" style="--d: .35s"/>
                <rect class="intro__tier intro__tier--top draw" pathLength="1" x="48" y="58" width="64" height="36" rx="9" style="--d: .25s"/>
                <path class="intro__drip draw" pathLength="1" d="M48 68 q8 10 16 0 q8 10 16 0 q8 10 16 0 q8 10 16 0" style="--d: .5s"/>
                <g class="intro__dots">
                    <circle cx="50" cy="122" r="2.6"/><circle cx="70" cy="126" r="2.6"/><circle cx="90" cy="122" r="2.6"/><circle cx="110" cy="126" r="2.6"/>
                </g>
                <g class="intro__candle">
                    <rect x="75.5" y="34" width="9" height="24" rx="2.5"/>
                    <path d="M75.5 41 l9 -4 M75.5 49 l9 -4" />
                </g>
                <path class="intro__flame" d="M80 12 C85 19 87 24 80 31 C73 24 75 19 80 12 Z"/>
            </svg>
<?php foreach ($sprinkles as [$x, $y, $r, $color, $delay]): ?>
            <span class="intro__sprinkle" style="--x: <?= (int) $x ?>px; --y: <?= (int) $y ?>px; --r: <?= (int) $r ?>deg; --c: <?= e($color) ?>; --sd: <?= (int) $delay ?>ms"></span>
<?php endforeach; ?>
        </div>
        <p class="intro__hello">Selamat datang<?= $name !== '' ? ',' : '' ?></p>
        <p class="intro__name" id="intro-name"><?= $name !== '' ? e($name) : 'di Bian’s Cake' ?></p>
        <p class="intro__lead">Kue favoritmu sudah menunggu.</p>
    </div>
    <button class="intro__skip" type="button">Lewati</button>
</div>
<?php
    }
}
