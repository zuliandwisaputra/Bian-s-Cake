<?php
/**
 * Kelola Pesanan (admin): daftar pesanan + pencarian kode pesanan / nama pelanggan.
 * Hanya admin (includes/admin_check.php). Pesanan hanya berasal dari tabel orders
 * (checkout website); permintaan kue custom via WhatsApp tidak masuk ke sini.
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';   // admin_flash(), admin_clean_query()
require_once __DIR__ . '/../../includes/orders_admin.php';

$q      = admin_clean_query($_GET['q'] ?? '');
$page   = orders_clean_page($_GET['page'] ?? null);
$hasFul = orders_has_fulfillment($pdo);

$list      = ['rows' => [], 'total' => 0, 'pages' => 1, 'page' => 1];
$loadError = false;
try {
    $list = orders_list($pdo, $q, $page, $hasFul);
} catch (PDOException $e) {
    error_log('Gagal memuat daftar pesanan: ' . $e->getMessage());
    $loadError = true;
}
$page   = $list['page'];
$flash  = admin_flash_pull();
$offset = ($page - 1) * ORDER_PER_PAGE;

$pageTitle     = "Kelola Pesanan - Admin Bian's Cake";
$adminActive   = 'orders';
$adminExtraCss = ['admin-orders.css'];

require __DIR__ . '/../../includes/admin_header.php';
?>
                <header class="adm-head">
                    <h1 class="adm-title">Kelola Pesanan</h1>
                </header>
<?php if ($flash): ?>
                <p class="adm-alert is-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>
<?php if (!$hasFul): ?>
                <p class="adm-alert" role="status">Status pengerjaan pesanan belum aktif. Jalankan database/migration_add_orders_fulfillment_status.sql agar pengerjaan pesanan dapat dikelola.</p>
<?php endif; ?>
                <div class="adm-toolbar adm-toolbar--single">
                    <form class="adm-search" method="get" action="index.php" role="search">
                        <button type="submit" aria-label="Cari"><?= $icon('admin-search.svg') ?></button>
                        <label class="sr-only" for="q">Cari kode pesanan atau nama pelanggan</label>
                        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Cari kode pesanan, nama pelanggan..." maxlength="100" autocomplete="off">
                    </form>
                </div>

                <div class="adm-table-wrap orders-table-wrap">
                    <table class="adm-table">
                        <colgroup>
                            <col style="width:8%"><col style="width:14%"><col style="width:23%"><col style="width:17%"><col style="width:22%"><col style="width:16%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">Kode Pesanan</th>
                                <th scope="col">Nama Pelanggan</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
<?php if ($loadError): ?>
                            <tr><td colspan="6" class="adm-empty">Daftar pesanan belum dapat dimuat. Silakan coba lagi nanti.</td></tr>
<?php elseif (empty($list['rows'])): ?>
                            <tr><td colspan="6" class="adm-empty"><?= $q !== '' ? 'Pesanan tidak ditemukan.' : 'Belum ada pesanan.' ?></td></tr>
<?php else: ?>
<?php foreach ($list['rows'] as $i => $order): ?>
<?php
    $statusText = ORDER_STATUS_LABELS[$order['status']] ?? (string) $order['status'];
    $closed     = in_array($order['status'], ORDER_STATUS_CLOSED, true);
    $stepText   = ($hasFul && $order['status'] === 'paid') ? (FULFILLMENT_LABELS[$order['fulfillment_status']] ?? null) : null;
?>
                            <tr>
                                <td data-label="No"><?= $offset + $i + 1 ?></td>
                                <td data-label="Kode Pesanan"><?= e(orders_code((int) $order['id'])) ?></td>
                                <td data-label="Nama Pelanggan" class="adm-name"><?= e($order['customer'] ?? '-') ?></td>
                                <td data-label="Tanggal"><?= e(orders_format_date($order['date'])) ?></td>
                                <td data-label="Status">
                                    <div class="orders-status">
                                        <span class="adm-badge<?= $closed ? ' is-off' : '' ?>"><?= e($statusText) ?></span>
<?php if ($stepText !== null): ?>
                                        <span class="adm-badge adm-badge--step"><?= e($stepText) ?></span>
<?php endif; ?>
                                    </div>
                                </td>
                                <td data-label="Aksi">
                                    <div class="adm-actions">
                                        <a class="adm-btn adm-btn--light" href="<?= e(orders_detail_url((int) $order['id'], $q, $page)) ?>">Detail</a>
                                    </div>
                                </td>
                            </tr>
<?php endforeach; ?>
<?php endif; ?>
                        </tbody>
                    </table>
                </div>
<?php if ($list['pages'] > 1): ?>
                <nav class="orders-pager" aria-label="Halaman daftar pesanan">
<?php if ($page > 1): ?>
                    <a class="adm-btn adm-btn--light" href="<?= e(orders_list_url($q, $page - 1)) ?>">&laquo; Sebelumnya</a>
<?php endif; ?>
                    <span class="orders-pager__info">Halaman <?= $page ?> dari <?= $list['pages'] ?> (<?= $list['total'] ?> pesanan)</span>
<?php if ($page < $list['pages']): ?>
                    <a class="adm-btn adm-btn--light" href="<?= e(orders_list_url($q, $page + 1)) ?>">Berikutnya &raquo;</a>
<?php endif; ?>
                </nav>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
