<?php
/**
 * Admin - Laporan Penjualan: ringkasan pendapatan, produk terlaris, dan daftar pesanan terjual
 * untuk rentang tanggal tertentu, plus tombol "Unduh Excel" (report_export.php).
 * Hanya membaca data. Definisi "terjual" sama dengan Dashboard (includes/report_data.php).
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/report_data.php';

const REPORT_PAGE_ROWS = 50;   // baris pesanan yang ditampilkan di halaman (Excel berisi semuanya)

$range  = report_range($_GET);
$from   = $range['from'];
$to     = $range['to'];
$query  = http_build_query(['dari' => $from, 'sampai' => $to]);
$data   = null;

try {
    $data = report_load($pdo, $from, $to);
} catch (PDOException $e) {
    error_log('Gagal memuat laporan: ' . $e->getMessage());
}

$number = static fn($n): string => number_format((float) $n, 0, ',', '.');

$pageTitle   = "Laporan Penjualan - Admin Bian's Cake";
$adminActive = 'report';

require __DIR__ . '/../includes/admin_header.php';
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Laporan penjualan</h1>
                    <p class="adm-subtitle">Pesanan yang sudah dibayar pada <strong><?= e(report_range_text($from, $to)) ?></strong>.</p>
                </div>
<?php if ($data): ?>
                <div class="adm-head__actions">
                    <a class="btn" href="report_export.php?<?= e($query) ?>"><?= icon('download') ?> Unduh Excel</a>
                </div>
<?php endif; ?>
            </header>

<?php if ($range['error'] !== ''): ?>
            <p class="alert alert--info adm-flash" role="status"><?= icon('alert') ?><span><?= e($range['error']) ?></span></p>
<?php endif; ?>

            <section class="adm-card rep-filter" aria-label="Pilih periode laporan">
                <nav class="rep-presets" aria-label="Periode cepat">
<?php foreach (report_presets() as $label => [$pf, $pt]): ?>
<?php $on = $pf === $from && $pt === $to; ?>
                    <a class="rep-preset<?= $on ? ' is-active' : '' ?>" href="report.php?<?= e(http_build_query(['dari' => $pf, 'sampai' => $pt])) ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
                </nav>
                <form class="rep-range" method="get" action="report.php">
                    <label class="hist-date__field"><span>Dari</span><input class="input" type="date" name="dari" value="<?= e($from) ?>" required></label>
                    <label class="hist-date__field"><span>Sampai</span><input class="input" type="date" name="sampai" value="<?= e($to) ?>" required></label>
                    <button class="btn btn--soft btn--sm" type="submit">Tampilkan</button>
                </form>
            </section>

<?php if (!$data): ?>
            <div class="adm-card adm-message-card">
                <p class="adm-message">Laporan belum dapat dimuat. Muat ulang halaman ini sebentar lagi.</p>
            </div>
<?php else: ?>
<?php $s = $data['summary']; ?>
            <div class="stats">
                <article class="stat stat--main">
                    <span class="stat__icon"><?= icon('wallet') ?></span>
                    <h2 class="stat__label">Pendapatan</h2>
                    <p class="stat__value"><?= e(rupiah($s['revenue'])) ?></p>
                    <p class="stat__note"><?= $s['shipping'] > 0 ? 'Termasuk ongkir ' . e(rupiah($s['shipping'])) : 'Dari pesanan yang sudah dibayar' ?></p>
                </article>
                <article class="stat">
                    <span class="stat__icon"><?= icon('receipt') ?></span>
                    <h2 class="stat__label">Pesanan terjual</h2>
                    <p class="stat__value"><?= e($number($s['orders'])) ?></p>
                    <p class="stat__note">Sudah dibayar</p>
                </article>
                <article class="stat">
                    <span class="stat__icon"><?= icon('cake') ?></span>
                    <h2 class="stat__label">Kue terjual</h2>
                    <p class="stat__value"><?= e($number($s['qty'])) ?></p>
                    <p class="stat__note">Jumlah barang</p>
                </article>
                <article class="stat">
                    <span class="stat__icon"><?= icon('chart') ?></span>
                    <h2 class="stat__label">Rata-rata pesanan</h2>
                    <p class="stat__value stat__value--money"><?= e(rupiah(round($s['average']))) ?></p>
                    <p class="stat__note">Per pesanan</p>
                </article>
            </div>

<?php if (!$data['orders']): ?>
            <div class="adm-card adm-message-card">
                <p class="adm-message">Belum ada pesanan terjual pada periode ini. Pilih periode lain di atas.</p>
            </div>
<?php else: ?>
            <section class="adm-card" aria-labelledby="rep-products">
                <div class="adm-card__head">
                    <h2 class="adm-card__title" id="rep-products"><?= icon('package') ?> Produk terlaris</h2>
                </div>
                <div class="adm-table-wrap">
                    <table class="adm-table rep-table">
                        <thead>
                            <tr><th scope="col">Produk</th><th scope="col">Kategori</th><th scope="col" class="num">Terjual</th><th scope="col" class="num">Pendapatan</th><th scope="col">Porsi</th></tr>
                        </thead>
                        <tbody>
<?php foreach ($data['products'] as $p): ?>
<?php $share = $s['products'] > 0 ? $p['revenue'] / $s['products'] * 100 : 0; ?>
                            <tr>
                                <td data-label="Produk"><strong><?= e($p['name']) ?></strong></td>
                                <td data-label="Kategori"><?= e($p['category']) ?></td>
                                <td data-label="Terjual" class="num"><?= e($number($p['qty'])) ?></td>
                                <td data-label="Pendapatan" class="num"><?= e(rupiah($p['revenue'])) ?></td>
                                <td data-label="Porsi">
                                    <span class="rep-share-wrap">
                                        <span class="rep-share"><span class="rep-share__bar" style="width: <?= number_format(max(2, $share), 1, '.', '') ?>%"></span></span>
                                        <span class="rep-share__pct"><?= e(number_format($share, $share < 10 ? 1 : 0, ',', '.')) ?>%</span>
                                    </span>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="adm-note">Porsi = bagian pendapatan produk (tanpa ongkir).</p>
            </section>

            <section class="adm-card" aria-labelledby="rep-orders">
                <div class="adm-card__head">
                    <h2 class="adm-card__title" id="rep-orders"><?= icon('clipboard') ?> Pesanan terjual</h2>
                    <span class="adm-toolbar__count"><?= e($number($s['orders'])) ?> pesanan</span>
                </div>
                <div class="adm-table-wrap">
                    <table class="adm-table rep-table">
                        <thead>
                            <tr><th scope="col">No.</th><th scope="col">Dibayar</th><th scope="col">Pelanggan</th><th scope="col">Produk</th><th scope="col">Cara kirim</th><th scope="col" class="num">Total</th></tr>
                        </thead>
                        <tbody>
<?php foreach (array_slice(array_reverse($data['orders']), 0, REPORT_PAGE_ROWS) as $o): ?>
                            <tr>
                                <td data-label="No."><a class="adm-link" href="orders/detail.php?id=<?= (int) $o['id'] ?>">#<?= (int) $o['id'] ?></a></td>
                                <td data-label="Dibayar"><?= e(orders_format_date($o['sold_at'])) ?></td>
                                <td data-label="Pelanggan"><?= e((string) ($o['customer'] ?? '-')) ?></td>
                                <td data-label="Produk" class="rep-items"><?= e(implode(', ', $o['items'])) ?></td>
                                <td data-label="Cara kirim"><span><?= e(report_method_text($o['delivery_method'] ?? null)) ?><?= !empty($o['delivery_district']) ? '<small> · ' . e((string) $o['delivery_district']) . '</small>' : '' ?></span></td>
                                <td data-label="Total" class="num"><strong><?= e(rupiah($o['total'])) ?></strong></td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
<?php if ($s['orders'] > REPORT_PAGE_ROWS): ?>
                <p class="adm-note">Menampilkan <?= REPORT_PAGE_ROWS ?> pesanan terbaru. Daftar lengkap ada di file Excel.</p>
<?php endif; ?>
            </section>
<?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
