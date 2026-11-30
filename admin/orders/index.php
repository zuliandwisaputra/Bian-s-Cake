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
require_once __DIR__ . '/../../includes/midtrans.php';

$q      = admin_clean_query($_GET['q'] ?? '');
$page   = orders_clean_page($_GET['page'] ?? null);
$hasFul = orders_has_fulfillment($pdo);

// Perbarui pesanan Midtrans yang masih menunggu (notifikasi Midtrans tidak sampai di hosting gratis)
midtrans_sync_pending($pdo, null, 10, 60);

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

require __DIR__ . '/../../includes/admin_header.php';

// Kelas badge per status pesanan
$badgeFor = static function (string $status): string {
    return ['pending_payment' => 'badge--wait', 'waiting_verification' => 'badge--info', 'paid' => 'badge--ok',
            'payment_rejected' => 'badge--danger', 'cancelled' => 'badge--off'][$status] ?? 'badge--off';
};
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Kelola Pesanan</h1>
                    <p class="adm-subtitle">Periksa pembayaran dan perbarui status pengerjaan pesanan.</p>
                </div>
            </header>
<?php if ($flash): ?>
            <p class="alert <?= $flash['type'] === 'success' ? 'alert--ok' : 'alert--error' ?> adm-flash" role="status"><?= icon($flash['type'] === 'success' ? 'check-circle' : 'alert') ?><span><?= e($flash['message']) ?></span></p>
<?php endif; ?>
<?php if (!$hasFul): ?>
            <p class="alert alert--info adm-flash" role="status"><?= icon('alert') ?><span>Status pengerjaan pesanan belum aktif. Jalankan database/update_database.sql agar pengerjaan pesanan dapat dikelola.</span></p>
<?php endif; ?>

            <section class="adm-card">
                <div class="adm-toolbar">
                    <p class="adm-toolbar__count"><?= (int) $list['total'] ?> pesanan<?= $q !== '' ? ' cocok dengan “' . e($q) . '”' : '' ?></p>
                    <form class="adm-search" method="get" action="index.php" role="search">
                        <label class="sr-only" for="q">Cari kode pesanan atau nama pelanggan</label>
                        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Cari kode pesanan atau nama…" maxlength="100" autocomplete="off">
                        <button type="submit" aria-label="Cari"><?= icon('search') ?></button>
                    </form>
                </div>

                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th scope="col">Kode</th>
                                <th scope="col">Pelanggan</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Total</th>
                                <th scope="col">Status</th>
                                <th scope="col"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody>
<?php if ($loadError): ?>
                            <tr><td colspan="6" class="adm-empty">Daftar pesanan belum dapat dimuat. Muat ulang halaman ini sebentar lagi.</td></tr>
<?php elseif (empty($list['rows'])): ?>
                            <tr><td colspan="6" class="adm-empty"><?= $q !== '' ? 'Tidak ada pesanan yang cocok dengan pencarian ini.' : 'Belum ada pesanan. Pesanan dari website akan muncul di sini.' ?></td></tr>
<?php else: ?>
<?php foreach ($list['rows'] as $i => $order): ?>
<?php
    $statusText = ORDER_STATUS_LABELS[$order['status']] ?? (string) $order['status'];
    $stepText   = ($hasFul && $order['status'] === 'paid') ? (FULFILLMENT_LABELS[$order['fulfillment_status']] ?? null) : null;
?>
                            <tr>
                                <td data-label="Kode" class="adm-code"><?= e(orders_code((int) $order['id'])) ?></td>
                                <td data-label="Pelanggan" class="adm-name"><?= e($order['customer'] ?? '-') ?></td>
                                <td data-label="Tanggal"><?= e(orders_format_date($order['date'])) ?></td>
                                <td data-label="Total" class="adm-money"><?= e(rupiah($order['total'])) ?></td>
                                <td data-label="Status">
                                    <div class="adm-badges">
                                        <span class="badge <?= $badgeFor((string) $order['status']) ?>"><?= e($statusText) ?></span>
<?php if ($stepText !== null): ?>
                                        <span class="badge badge--plain"><?= e($stepText) ?></span>
<?php endif; ?>
                                    </div>
                                </td>
                                <td data-label="Aksi" class="adm-cell-action">
                                    <a class="btn btn--sm btn--ghost" href="<?= e(orders_detail_url((int) $order['id'], $q, $page)) ?>">Detail <?= icon('chevron-right', 'ico--sm') ?></a>
                                </td>
                            </tr>
<?php endforeach; ?>
<?php endif; ?>
                        </tbody>
                    </table>
                </div>
<?php if ($list['pages'] > 1): ?>
                <nav class="adm-pager" aria-label="Halaman daftar pesanan">
<?php if ($page > 1): ?>
                    <a class="btn btn--sm btn--ghost" href="<?= e(orders_list_url($q, $page - 1)) ?>"><?= icon('chevron-left', 'ico--sm') ?> Sebelumnya</a>
<?php endif; ?>
                    <span class="adm-pager__info">Halaman <?= $page ?> dari <?= $list['pages'] ?></span>
<?php if ($page < $list['pages']): ?>
                    <a class="btn btn--sm btn--ghost" href="<?= e(orders_list_url($q, $page + 1)) ?>">Berikutnya <?= icon('chevron-right', 'ico--sm') ?></a>
<?php endif; ?>
                </nav>
<?php endif; ?>
            </section>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
