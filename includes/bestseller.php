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
 *   bestseller_render($data)  bagian "Paling laris" / "Pilihan kami" (kartu berperingkat)
 *   bestseller_ranks($data)   [product_id => peringkat] untuk lencana "Terlaris #1" di daftar menu
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/stock.php';

const BEST_LIMIT = 4;    // jumlah kue yang ditampilkan
const BEST_DAYS  = 90;   // rentang penjualan yang dihitung (hari)

function bestseller_list(PDO $pdo, int $limit = BEST_LIMIT): array
{
    $result  = ['items' => [], 'has_sales' => false];
    $inStock = stock_ready($pdo) ? ' AND p.stock > 0' : '';
    $cols    = 'p.id, p.name, p.price, p.image, p.category, p.status' . stock_select($pdo, 'p');

    // 1. Terlaris dari pesanan lunas
    $stmt = $pdo->prepare(
        "SELECT $cols, SUM(od.quantity) AS sold
           FROM order_details od
           JOIN orders o   ON o.id = od.order_id
           JOIN products p ON p.id = od.product_id
          WHERE o.status = 'paid'
            AND o.date >= (NOW() - INTERVAL " . BEST_DAYS . " DAY)
            AND p.status = 'active'$inStock
          GROUP BY p.id
          ORDER BY sold DESC, p.id ASC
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

/** Mahkota kecil untuk peringkat #1 (dekoratif). */
function bestseller_crown_svg(): string
{
    return '<svg class="best-card__crown" viewBox="0 0 32 24" aria-hidden="true" focusable="false">'
        . '<path d="M3 7l6.5 6L16 3l6.5 10L29 7l-3 14H6Z" fill="#FFE08A" stroke="#B0275C" stroke-width="2" stroke-linejoin="round"/>'
        . '<circle cx="16" cy="3" r="2.2" fill="#B0275C"/><circle cx="3" cy="7" r="2" fill="#B0275C"/><circle cx="29" cy="7" r="2" fill="#B0275C"/>'
        . '</svg>';
}

function bestseller_render(array $data): void
{
    if (!$data['items']) {
        return;
    }
    $hasSales = $data['has_sales'];
    ?>
        <section class="best" id="terlaris" aria-labelledby="best-title">
            <div class="container">
                <div class="best__head">
                    <div>
                        <p class="script best__script"><?= $hasSales ? 'Best seller' : 'Pilihan kami' ?></p>
                        <h2 class="best__title" id="best-title"><?= $hasSales ? 'Paling laris di Bian’s Cake' : 'Kue favorit pilihan dapur kami' ?></h2>
                        <p class="best__lead"><?= $hasSales ? 'Kue yang paling sering dipesan pelanggan kami.' : 'Belum tahu mau pesan apa? Mulai dari kue-kue ini.' ?></p>
                    </div>
                    <a class="best__all" href="#menu">Lihat semua menu <?= icon('chevron-right', 'ico--sm') ?></a>
                </div>
                <ol class="best__list">
<?php foreach ($data['items'] as $item): ?>
<?php
    $photo = !empty($item['image']) ? asset_image('products/' . basename((string) $item['image'])) : '';
    $isTop = !$item['pick'];
    $sold  = (int) $item['sold'];
?>
                    <li>
                        <a class="best-card<?= $item['rank'] === 1 ? ' best-card--first' : '' ?>" href="product_detail.php?id=<?= (int) $item['id'] ?>">
                            <span class="best-card__media">
<?php if ($photo !== ''): ?>
                                <img src="<?= $photo ?>" alt="" loading="lazy" width="300" height="375">
<?php else: ?>
                                <span class="product__placeholder"><?= icon('cake', 'ico--lg') ?></span>
<?php endif; ?>
<?php if ($isTop): ?>
                                <span class="best-card__rank" aria-hidden="true"><?= $item['rank'] === 1 ? bestseller_crown_svg() : '' ?><?= (int) $item['rank'] ?></span>
<?php else: ?>
                                <span class="best-card__rank best-card__rank--pick" aria-hidden="true"><?= icon('cake', 'ico--sm') ?></span>
<?php endif; ?>
                            </span>
                            <span class="best-card__body">
                                <span class="best-card__name"><?= $isTop ? '<span class="sr-only">Peringkat ' . (int) $item['rank'] . ': </span>' : '' ?><?= e((string) $item['name']) ?></span>
                                <span class="best-card__meta">
                                    <span class="price-tag"><?= e(rupiah($item['price'])) ?></span>
<?php if ($isTop && $sold > 0): ?>
                                    <span class="best-card__sold"><?= $sold > 999 ? '999+' : $sold ?> terjual</span>
<?php elseif (!$isTop): ?>
                                    <span class="best-card__pick">Pilihan</span>
<?php endif; ?>
                                </span>
                            </span>
                        </a>
                    </li>
<?php endforeach; ?>
                </ol>
            </div>
        </section>
    <?php
}
