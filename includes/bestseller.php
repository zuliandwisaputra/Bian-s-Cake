<?php
/**
 * Best seller: kue paling laris di beranda (customer/index.php).
 *
 *   bestseller_list($pdo) -> ['items' => [...], 'has_sales' => bool]
 *     items: produk aktif yang stoknya masih ada, urut terlaris. Tiap item berisi data produk +
 *            sold (jumlah terjual) dan rank (1, 2, ...) bila dari penjualan, atau pick = true bila
 *            hanya pengisi.
 *     Penjualan dihitung dari pesanan LUNAS (orders.status = 'paid') dalam BEST_DAYS hari terakhir.
 *     Bila penjualan belum cukup (mis. toko baru), sisa tempat diisi kue acak yang berganti tiap hari
 *     (bukan tiap muat ulang). Pengisi tidak diberi label "terlaris", agar jujur ke pembeli.
 *     Begitu pesanan lunas masuk, kue itu otomatis naik ke daftar terlaris.
 *
 *   bestseller_render($data)  bagian "Paling laris" / "Pilihan kami" yang ringkas, di atas pita
 *                             pink bersprinkles. Tiap kue diberi medali (emas/perak/perunggu/pink),
 *                             jumlah terjual, dan bar popularitas; kue #1 berbingkai emas + pita
 *                             TERLARIS. Foto kue selalu tampil UTUH (potret 3:4, tidak dipotong).
 *                             Tiga tata letak (BEST_LAYOUT):
 *                               'polaroid' foto polaroid miring dengan selotip (di HP digeser)
 *                               'etalase'  foto berbingkai lengkung di atas rak (di HP digeser)
 *                               'papan'    papan peringkat 2 x 2 dengan foto kecil (paling ringkas)
 *   bestseller_ranks($data)   [product_id => peringkat] untuk lencana "Terlaris #1" di daftar menu
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/stock.php';
require_once __DIR__ . '/product_code.php';

const BEST_LIMIT = 4;    // jumlah kue yang ditampilkan
const BEST_DAYS  = 90;   // rentang penjualan yang dihitung (hari)
const BEST_LAYOUT = 'polaroid';   // tata letak: 'polaroid', 'etalase', atau 'papan'
const BEST_LAYOUTS = ['polaroid', 'etalase', 'papan'];

function bestseller_list(PDO $pdo, int $limit = BEST_LIMIT): array
{
    $result  = ['items' => [], 'has_sales' => false];
    $inStock = stock_ready($pdo) ? ' AND p.stock > 0' : '';
    $cols    = 'p.id, p.name, p.price, p.image, p.category, p.status' . stock_select($pdo, 'p') . product_code_select($pdo, 'p');

    // 1. Terlaris dari pesanan lunas
    //    Jumlah terjual dihitung dulu di subquery (GROUP BY product_id saja), baru digabung ke produk.
    //    Bentuk ini sah di semua mode MySQL/MariaDB, termasuk ONLY_FULL_GROUP_BY yang aktif di
    //    sebagian hosting; "SELECT p.name ... GROUP BY p.id" ditolak MariaDB pada mode itu.
    $stmt = $pdo->prepare(
        "SELECT $cols, s.sold
           FROM (SELECT od.product_id, SUM(od.quantity) AS sold
                   FROM order_details od
                   JOIN orders o ON o.id = od.order_id
                  WHERE o.status = 'paid'
                    AND o.date >= (NOW() - INTERVAL " . BEST_DAYS . " DAY)
                  GROUP BY od.product_id) s
           JOIN products p ON p.id = s.product_id
          WHERE p.status = 'active'$inStock
          ORDER BY s.sold DESC, p.id ASC
          LIMIT " . max(1, $limit)
    );
    $stmt->execute();
    $rank = 0;
    foreach ($stmt->fetchAll() as $row) {
        $row['sold'] = (int) $row['sold'];
        $row['rank'] = ++$rank;
        $row['pick'] = false;
        $result['items'][] = $row;
    }
    $result['has_sales'] = $rank > 0;

    // 2. Pengisi: kue acak yang tetap sama sepanjang hari (seed = tanggal)
    $need = $limit - count($result['items']);
    if ($need > 0) {
        $skip   = array_map(static fn(array $r): int => (int) $r['id'], $result['items']);
        $notIn  = $skip ? ' AND p.id NOT IN (' . implode(',', $skip) . ')' : '';
        $seed   = (int) date('Ymd');
        $stmt   = $pdo->query(
            "SELECT $cols, 0 AS sold FROM products p
              WHERE p.status = 'active'$inStock$notIn
              ORDER BY RAND($seed) LIMIT $need"
        );
        foreach ($stmt->fetchAll() as $row) {
            $row['sold'] = 0;
            $row['rank'] = null;
            $row['pick'] = true;
            $result['items'][] = $row;
        }
    }

    return $result;
}

/** [product_id => peringkat] khusus kue yang benar-benar terjual (untuk lencana di daftar menu). */
function bestseller_ranks(array $data): array
{
    $ranks = [];
    foreach ($data['items'] as $item) {
        if (!$item['pick'] && $item['rank'] !== null) {
            $ranks[(int) $item['id']] = (int) $item['rank'];
        }
    }
    return $ranks;
}

/** Warna medali per peringkat: [isi, gelap, terang]. Peringkat >3 dan pilihan = pink. */
function bestseller_medal_colors(?int $rank): array
{
    return match ($rank) {
        1       => ['#F6C443', '#C98A00', '#FFE9A6'],   // emas
        2       => ['#C9D1DD', '#7F8BA0', '#EEF2F7'],   // perak
        3       => ['#E2A06D', '#A9622C', '#F7D4B6'],   // perunggu
        default => ['#F6CAD7', '#B0275C', '#FFF0F4'],   // pink
    };
}

/** Medali roset (SVG dekoratif): angka peringkat, atau hati untuk "pilihan". */
function bestseller_medal_svg(?int $rank, string $class = ''): string
{
    [$fill, $dark, $light] = bestseller_medal_colors($rank);
    $center = $rank !== null
        ? '<text x="24" y="28.5" text-anchor="middle" font-family="Yeseva One, Georgia, serif" font-size="17" fill="#3A2224">' . $rank . '</text>'
        : '<path d="M24 31s-7.5-4.6-7.5-9.7a4.3 4.3 0 0 1 7.5-2.9 4.3 4.3 0 0 1 7.5 2.9C31.5 26.4 24 31 24 31Z" fill="#B0275C"/>';
    $crown = $rank === 1
        ? '<path d="M13 5.5l4.2 3.6L24 1l6.8 8.1 4.2-3.6-1.8 8.5H14.8Z" fill="#FFE08A" stroke="#C98A00" stroke-width="1.6" stroke-linejoin="round"/>'
        : '';
    return '<svg class="medal' . ($class !== '' ? ' ' . $class : '') . '" viewBox="0 0 48 64" aria-hidden="true" focusable="false">'
        . '<path d="M15 34 9 62l8.5-5.5L22 64l4-27Z" fill="#B0275C"/><path d="M33 34l6 28-8.5-5.5L26 64l-4-27Z" fill="#8E1D49"/>'
        . '<circle cx="24" cy="26" r="19" fill="' . $fill . '"/>'
        . '<circle cx="24" cy="26" r="19" fill="none" stroke="' . $dark . '" stroke-width="3.2" stroke-dasharray="2.2 2.6"/>'
        . '<circle cx="24" cy="26" r="13" fill="' . $light . '" stroke="' . $dark . '" stroke-width="1.5"/>'
        . $center . $crown
        . '</svg>';
}

/** Bintang kilau kecil (dekoratif). */
function bestseller_sparkle_svg(string $class): string
{
    return '<svg class="sparkle ' . $class . '" viewBox="0 0 32 32" aria-hidden="true" focusable="false">'
        . '<path d="M16 2c1.4 8 4 10.6 12 12-8 1.4-10.6 4-12 12-1.4-8-4-10.6-12-12 8-1.4 10.6-4 12-12Z" fill="#FFE08A" stroke="#fff" stroke-width="2" stroke-linejoin="round"/></svg>';
}

function bestseller_render(array $data, ?string $layout = null): void
{
    if (!$data['items']) {
        return;
    }
    $layout   = in_array($layout ?? BEST_LAYOUT, BEST_LAYOUTS, true) ? ($layout ?? BEST_LAYOUT) : BEST_LAYOUTS[0];
    $hasSales = $data['has_sales'];
    $maxSold  = 1;
    foreach ($data['items'] as $it) {
        $maxSold = max($maxSold, (int) $it['sold']);
    }
    ?>
        <section class="best best--<?= $layout ?>" id="terlaris" aria-labelledby="best-title">
            <div class="piping piping--up best__edge" aria-hidden="true"></div>
            <div class="best__band">
                <div class="container best__wrap">
                    <div class="best__head">
                        <div>
                            <p class="script best__script"><?= bestseller_sparkle_svg('best__spark') ?><?= $hasSales ? 'Best seller' : 'Pilihan kami' ?></p>
                            <h2 class="best__title" id="best-title"><?= $hasSales ? 'Paling laris di Bian’s Cake' : 'Kue favorit pilihan dapur kami' ?></h2>
                            <p class="best__lead"><?= $hasSales ? 'Dihitung dari pesanan ' . BEST_DAYS . ' hari terakhir.' : 'Belum ada yang terlaris, ini rekomendasi dapur kami hari ini.' ?></p>
                        </div>
                        <a class="best__all" href="#menu">Lihat semua menu <?= icon('chevron-right', 'ico--sm') ?></a>
                    </div>

                    <ol class="best__list">
<?php foreach ($data['items'] as $item): ?>
<?php
    $isTop = !$item['pick'];
    $rank  = $isTop ? (int) $item['rank'] : null;
    $sold  = (int) $item['sold'];
    $img   = !empty($item['image']) ? asset_image('products/' . basename((string) $item['image'])) : '';
    $pct   = $isTop ? max(8, min(100, (int) round($sold * 100 / $maxSold))) : 0;
    $class = 'best-item' . ($isTop ? ' best-item--rank-' . min(4, $rank) : ' best-item--pick') . ($rank === 1 ? ' best-item--first' : '');
?>
                        <li class="<?= $class ?>">
                            <a class="best-item__link" href="<?= e(product_url($item)) ?>">
                                <span class="best-item__media"<?= $img !== '' ? " style=\"--photo: url('" . $img . "')\"" : '' ?>>
<?php if ($img !== ''): ?>
                                    <img src="<?= $img ?>" alt="" loading="lazy" width="300" height="400">
<?php else: ?>
                                    <?= icon('cake', 'ico--lg') ?>
<?php endif; ?>
<?php if ($rank === 1): ?>
                                    <span class="best-item__ribbon" aria-hidden="true">Terlaris</span>
<?php endif; ?>
                                </span>
                                <?= bestseller_medal_svg($rank, 'best-item__medal') ?>
<?php if ($rank === 1): ?>
                                <?= bestseller_sparkle_svg('best-item__spark') ?>
<?php endif; ?>
                                <span class="best-item__body">
                                    <span class="best-item__name"><?= $isTop ? '<span class="sr-only">Peringkat ' . $rank . ': </span>' : '' ?><?= e((string) $item['name']) ?></span>
                                    <span class="best-item__meta">
                                        <span class="price-tag"><?= e(rupiah($item['price'])) ?></span>
<?php if ($isTop && $sold > 0): ?>
                                        <span class="best-item__sold"><?= $sold > 999 ? '999+' : $sold ?> terjual</span>
<?php elseif (!$isTop): ?>
                                        <span class="best-item__pick">Pilihan</span>
<?php endif; ?>
                                    </span>
<?php if ($isTop): ?>
                                    <span class="best-item__meter" aria-hidden="true"><span style="width: <?= $pct ?>%"></span></span>
<?php endif; ?>
                                </span>
                            </a>
                        </li>
<?php endforeach; ?>
                    </ol>
                </div>
            </div>
            <div class="piping best__edge" aria-hidden="true"></div>
        </section>
    <?php
}
