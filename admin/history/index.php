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

require __DIR__ . '/../../includes/admin_header.php';
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Histori Pemesanan</h1>
                    <p class="adm-subtitle">Pesanan yang sudah selesai, dibatalkan, atau pembayarannya ditolak.</p>
                </div>
            </header>
<?php if (!$hasFul): ?>
            <p class="alert alert--info adm-flash" role="status"><?= icon('alert') ?><span>Status pengerjaan pesanan belum aktif, sehingga pesanan selesai belum dapat tercatat. Jalankan database/migration_add_orders_fulfillment_status.sql.</span></p>
<?php endif; ?>

            <section class="adm-card">
                <form class="adm-toolbar hist-toolbar" method="get" action="index.php" role="search">
                    <div class="adm-search">
                        <label class="sr-only" for="q">Cari nama pelanggan atau nomor pesanan</label>
                        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Cari nama pelanggan atau no. pesanan…" maxlength="100" autocomplete="off">
                        <button type="submit" aria-label="Cari"><?= icon('search') ?></button>
                    </div>
                    <div class="hist-date" role="group" aria-label="Filter tanggal pesanan">
                        <label class="hist-date__field"><span>Dari</span><input class="input" type="date" name="dari" value="<?= e($from) ?>"></label>
                        <label class="hist-date__field"><span>Sampai</span><input class="input" type="date" name="sampai" value="<?= e($to) ?>"></label>
                    </div>
<?php if ($filtered): ?>
                    <a class="adm-link" href="index.php"><?= icon('x', 'ico--sm') ?> Hapus filter</a>
<?php endif; ?>
                </form>

                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th scope="col">No. pesanan</th>
                                <th scope="col">Pelanggan</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Total</th>
                                <th scope="col">Status</th>
                                <th scope="col"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody>
<?php if ($loadError): ?>
                            <tr><td colspan="6" class="adm-empty">Riwayat pesanan belum dapat dimuat. Muat ulang halaman ini sebentar lagi.</td></tr>
<?php elseif (empty($list['rows'])): ?>
                            <tr><td colspan="6" class="adm-empty"><?= $filtered ? 'Tidak ada riwayat yang cocok dengan filter ini.' : 'Belum ada riwayat pesanan.' ?></td></tr>
<?php else: ?>
<?php foreach ($list['rows'] as $i => $order): ?>
<?php [$statusText, $closed] = history_status($order); ?>
                            <tr>
                                <td data-label="No. pesanan" class="adm-code"><?= e(orders_code((int) $order['id'])) ?></td>
                                <td data-label="Pelanggan" class="adm-name"><?= e($order['customer'] ?? '-') ?></td>
                                <td data-label="Tanggal"><?= e(orders_format_date($order['date'])) ?></td>
                                <td data-label="Total" class="adm-money">
                                    <span class="<?= $closed ? 'hist-total--unpaid' : '' ?>"><?= e(rupiah($order['total'])) ?></span><?php if ($closed): ?> <small class="hist-note">tidak dibayar</small><?php endif; ?>
                                </td>
                                <td data-label="Status"><span class="badge <?= $closed ? ($order['status'] === 'payment_rejected' ? 'badge--danger' : 'badge--off') : 'badge--ok' ?>"><?= e($statusText) ?></span></td>
                                <td data-label="Aksi" class="adm-cell-action"><a class="btn btn--sm btn--ghost" href="../orders/detail.php?id=<?= (int) $order['id'] ?>">Detail <?= icon('chevron-right', 'ico--sm') ?></a></td>
                            </tr>
<?php endforeach; ?>
<?php endif; ?>
                        </tbody>
                    </table>
                </div>
<?php if ($list['pages'] > 1): ?>
                <nav class="adm-pager" aria-label="Halaman riwayat pesanan">
<?php if ($page > 1): ?>
                    <a class="btn btn--sm btn--ghost" href="<?= e(history_url($q, $from, $to, $page - 1)) ?>"><?= icon('chevron-left', 'ico--sm') ?> Sebelumnya</a>
<?php endif; ?>
                    <span class="adm-pager__info">Halaman <?= $page ?> dari <?= $list['pages'] ?> (<?= $list['total'] ?> pesanan)</span>
<?php if ($page < $list['pages']): ?>
                    <a class="btn btn--sm btn--ghost" href="<?= e(history_url($q, $from, $to, $page + 1)) ?>">Berikutnya <?= icon('chevron-right', 'ico--sm') ?></a>
<?php endif; ?>
                </nav>
<?php endif; ?>
            </section>
            <script src="<?= $assetHref('js', 'admin-history.js') ?>"></script>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
