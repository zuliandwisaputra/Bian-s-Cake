<?php
/**
 * Histori Pemesanan (admin): riwayat pesanan berstatus akhir (Selesai, Dibatalkan,
 * Pembayaran Ditolak) dengan pencarian dan filter tanggal pesanan. Hanya admin.
 * Halaman ini hanya membaca data; perubahan status dilakukan di Kelola Pesanan.
 * Tombol Detail membuka halaman detail pesanan yang sudah ada (admin/orders/detail.php).
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';   // admin_clean_query()
require_once __DIR__ . '/../../includes/history_admin.php';

$q    = admin_clean_query($_GET['q'] ?? '');
$from = history_clean_date($_GET['dari'] ?? null);
$to   = history_clean_date($_GET['sampai'] ?? null);
if ($from !== '' && $to !== '' && $from > $to) {
    [$from, $to] = [$to, $from];
}
$page   = orders_clean_page($_GET['page'] ?? null);
$hasFul = orders_has_fulfillment($pdo);

$list      = ['rows' => [], 'total' => 0, 'pages' => 1, 'page' => 1];
$loadError = false;
try {
    $list = history_list($pdo, $q, $from, $to, $page, $hasFul);
} catch (PDOException $e) {
    error_log('Gagal memuat histori pesanan: ' . $e->getMessage());
    $loadError = true;
}
$page     = $list['page'];
$offset   = ($page - 1) * ORDER_PER_PAGE;
$filtered = $q !== '' || $from !== '' || $to !== '';

$pageTitle     = "Histori Pemesanan - Admin Bian's Cake";
$adminActive   = 'history';
$adminExtraCss = ['admin-history.css'];

require __DIR__ . '/../../includes/admin_header.php';
?>
                <header class="adm-head">
                    <h1 class="adm-title">Histori Pemesanan</h1>
                    <p class="adm-subtitle">Riwayat pesanan yang sudah selesai, dibatalkan, atau pembayarannya ditolak</p>
                </header>
<?php if (!$hasFul): ?>
                <p class="adm-alert" role="status">Status pengerjaan pesanan belum aktif, sehingga pesanan selesai belum dapat tercatat. Jalankan database/migration_add_orders_fulfillment_status.sql.</p>
<?php endif; ?>
                <form class="adm-toolbar hist-toolbar" method="get" action="index.php" role="search">
                    <div class="adm-search">
                        <button type="submit" aria-label="Cari"><?= $icon('admin-search.svg') ?></button>
                        <label class="sr-only" for="q">Cari nama pelanggan atau nomor pesanan</label>
                        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Cari nama pelanggan/No pesanan." maxlength="100" autocomplete="off">
                    </div>
                    <div class="hist-date" role="group" aria-label="Filter tanggal pesanan">
                        <label class="hist-date__field"><span>Dari</span><input type="date" name="dari" value="<?= e($from) ?>"></label>
                        <label class="hist-date__field"><span>Sampai</span><input type="date" name="sampai" value="<?= e($to) ?>"></label>
                    </div>
                </form>
<?php if ($filtered): ?>
                <p class="hist-reset"><a href="index.php">Hapus filter</a></p>
<?php endif; ?>

                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <colgroup>
                            <col style="width:7%"><col style="width:12%"><col style="width:21%"><col style="width:17%"><col style="width:20%"><col style="width:14%"><col style="width:9%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">No Pesanan</th>
                                <th scope="col">Nama Pelanggan</th>
                                <th scope="col">Tanggal Pesanan</th>
                                <th scope="col">Total Pembayaran</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
<?php if ($loadError): ?>
                            <tr><td colspan="7" class="adm-empty">Riwayat pesanan belum dapat dimuat. Silakan coba lagi nanti.</td></tr>
<?php elseif (empty($list['rows'])): ?>
                            <tr><td colspan="7" class="adm-empty"><?= $filtered ? 'Riwayat tidak ditemukan.' : 'Belum ada riwayat pesanan.' ?></td></tr>
<?php else: ?>
<?php foreach ($list['rows'] as $i => $order): ?>
<?php [$statusText, $closed] = history_status($order); ?>
                            <tr>
                                <td data-label="No"><?= $offset + $i + 1 ?></td>
                                <td data-label="No Pesanan"><?= e(orders_code((int) $order['id'])) ?></td>
                                <td data-label="Nama Pelanggan" class="adm-name"><?= e($order['customer'] ?? '-') ?></td>
                                <td data-label="Tanggal Pesanan"><?= e(orders_format_date($order['date'])) ?></td>
                                <td data-label="Total Pembayaran">
                                    <span class="hist-total<?= $closed ? ' hist-total--unpaid' : '' ?>"><?= e(rupiah($order['total'])) ?><?php if ($closed): ?><small>Tidak dibayar</small><?php endif; ?></span>
                                </td>
                                <td data-label="Status"><span class="adm-badge<?= $closed ? ' is-off' : '' ?>"><?= e($statusText) ?></span></td>
                                <td data-label="Aksi">
                                    <div class="adm-actions">
                                        <a class="adm-btn adm-btn--light" href="../orders/detail.php?id=<?= (int) $order['id'] ?>">Detail</a>
                                    </div>
                                </td>
                            </tr>
<?php endforeach; ?>
<?php endif; ?>
                        </tbody>
                    </table>
                </div>
<?php if ($list['pages'] > 1): ?>
                <nav class="hist-pager" aria-label="Halaman riwayat pesanan">
<?php if ($page > 1): ?>
                    <a class="adm-btn adm-btn--light" href="<?= e(history_url($q, $from, $to, $page - 1)) ?>">&laquo; Sebelumnya</a>
<?php endif; ?>
                    <span class="hist-pager__info">Halaman <?= $page ?> dari <?= $list['pages'] ?> (<?= $list['total'] ?> pesanan)</span>
<?php if ($page < $list['pages']): ?>
                    <a class="adm-btn adm-btn--light" href="<?= e(history_url($q, $from, $to, $page + 1)) ?>">Berikutnya &raquo;</a>
<?php endif; ?>
                </nav>
<?php endif; ?>
                <script src="<?= $assetHref('js', 'admin-history.js') ?>"></script>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
