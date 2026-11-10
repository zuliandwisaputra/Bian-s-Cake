<?php
/**
 * Detail Pesanan (admin): data pelanggan, produk, jumlah, tanggal, total, informasi pembayaran,
 * dan tindakan yang diizinkan (terima/tolak pembayaran, batalkan, status pengerjaan).
 * Hanya admin. Semua tindakan dikirim POST ke update_status.php (CSRF + validasi server).
 *
 * Catatan data: skema belum memiliki varian produk, bukti pembayaran, maupun data pengiriman,
 * sehingga bagian itu tidak ditampilkan.
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';   // admin_flash(), PRODUCT_CATEGORIES
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/orders_admin.php';

$q      = admin_clean_query($_GET['q'] ?? '');
$page   = orders_clean_page($_GET['page'] ?? null);
$hasFul = orders_has_fulfillment($pdo);
$rawId  = $_GET['id'] ?? null;
$id     = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

$state    = 'ok';   // ok | invalid | notfound | error
$order    = null;
$items    = [];
$payments = [];
if ($id === false) {
    $state = 'invalid';
    http_response_code(400);
} else {
    try {
        $order = orders_find($pdo, $id, $hasFul);
        if ($order === null) {
            $state = 'notfound';
            http_response_code(404);
        } else {
            $items    = orders_items($pdo, $id);
            $payments = orders_payments($pdo, $id);
        }
    } catch (PDOException $e) {
        error_log('Gagal memuat detail pesanan: ' . $e->getMessage());
        $state = 'error';
        http_response_code(500);
    }
}

$flash = admin_flash_pull();
$back  = orders_list_url($q, $page);

$pageTitle     = ($state === 'ok' ? 'Pesanan ' . orders_code((int) $order['id']) . ' - ' : '') . "Kelola Pesanan - Admin Bian's Cake";
$adminActive   = 'orders';
$adminExtraCss = ['admin-orders.css'];

require __DIR__ . '/../../includes/admin_header.php';
?>
                <header class="adm-head">
                    <h1 class="adm-title"><?= $state === 'ok' ? 'Detail Pesanan ' . e(orders_code((int) $order['id'])) : 'Detail Pesanan' ?></h1>
                </header>
<?php if ($flash): ?>
                <p class="adm-alert is-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>
                <div class="orders-top">
                    <a class="adm-btn adm-btn--light adm-btn--lg" href="<?= e($back) ?>">&larr; Kembali ke Daftar</a>
                </div>

<?php if ($state !== 'ok'): ?>
                <div class="adm-card orders-card">
                    <p class="orders-note">
<?= $state === 'invalid' ? 'Alamat pesanan tidak valid.' : ($state === 'notfound' ? 'Pesanan tidak ditemukan.' : 'Detail pesanan belum dapat dimuat. Silakan coba lagi nanti.') ?>
                    </p>
                </div>
<?php else: ?>
<?php
    $statusText = ORDER_STATUS_LABELS[$order['status']] ?? (string) $order['status'];
    $closed     = in_array($order['status'], ORDER_STATUS_CLOSED, true);
    $actions    = orders_available_actions($order, $payments, $hasFul);

    $sumCents = 0;
    foreach ($items as $item) {
        $sumCents += (int) round(((float) $item['price']) * 100) * (int) $item['quantity'];
    }
    $totalCents = (int) round(((float) $order['total']) * 100);
    $stepText   = ($hasFul && $order['status'] === 'paid') ? (FULFILLMENT_LABELS[$order['fulfillment_status']] ?? '-') : '-';
?>
                <section class="adm-card orders-card" aria-label="Ringkasan pesanan">
                    <h2 class="orders-card__title">Ringkasan Pesanan</h2>
                    <dl class="orders-dl">
                        <div><dt>Kode Pesanan</dt><dd><?= e(orders_code((int) $order['id'])) ?></dd></div>
                        <div><dt>Tanggal Pesanan</dt><dd><?= e(orders_format_date($order['date'])) ?></dd></div>
                        <div><dt>Status Pesanan</dt><dd><span class="adm-badge<?= $closed ? ' is-off' : '' ?>"><?= e($statusText) ?></span></dd></div>
                        <div><dt>Status Pengerjaan</dt><dd><?= $stepText !== '-' ? '<span class="adm-badge adm-badge--step">' . e($stepText) . '</span>' : '-' ?></dd></div>
                        <div><dt>Total Harga</dt><dd><?= e(rupiah($order['total'])) ?></dd></div>
                    </dl>
                </section>

<?php if (!empty($order['delivery_method'])): ?>
                <section class="adm-card orders-card" aria-label="Pengiriman">
                    <h2 class="orders-card__title">Pengiriman</h2>
                    <dl class="orders-dl">
                        <div><dt>Metode</dt><dd><?= $order['delivery_method'] === 'delivery' ? 'Diantar' : 'Ambil sendiri di toko' ?></dd></div>
<?php if (!empty($order['scheduled_date'])): ?>
                        <div><dt>Tanggal <?= $order['delivery_method'] === 'delivery' ? 'Antar' : 'Ambil' ?></dt><dd><?= e(date('d-m-Y', strtotime((string) $order['scheduled_date']))) ?></dd></div>
<?php endif; ?>
                        <div><dt><?= $order['delivery_method'] === 'delivery' ? 'Nama Penerima' : 'Nama Pengambil' ?></dt><dd><?= e((string) $order['recipient_name']) ?></dd></div>
                        <div><dt>No. HP</dt><dd><?= e((string) $order['contact_phone']) ?></dd></div>
<?php if ($order['delivery_method'] === 'delivery'): ?>
                        <div><dt>Alamat</dt><dd><?= e(trim($order['delivery_address'] . ', RT ' . $order['delivery_rt'] . ', Desa ' . $order['delivery_village'] . ', Kec. ' . $order['delivery_district'] . ', Kab. Indramayu')) ?></dd></div>
<?php endif; ?>
                    </dl>
                </section>
<?php endif; ?>

                <section class="adm-card orders-card" aria-label="Data pelanggan">
                    <h2 class="orders-card__title">Pelanggan</h2>
                    <dl class="orders-dl">
                        <div><dt>Nama</dt><dd><?= e($order['customer'] ?? '-') ?></dd></div>
                        <div><dt>Email</dt><dd><?= e($order['customer_email'] ?? '-') ?></dd></div>
                    </dl>
                </section>

                <section class="adm-card orders-card" aria-label="Produk dipesan">
                    <h2 class="orders-card__title">Produk Dipesan</h2>
<?php if (empty($items)): ?>
                    <p class="orders-note">Rincian produk untuk pesanan ini tidak tersedia.</p>
<?php else: ?>
                    <div class="adm-table-wrap orders-items-wrap">
                        <table class="adm-table">
                            <colgroup>
                                <col style="width:36%"><col style="width:18%"><col style="width:17%"><col style="width:10%"><col style="width:19%">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th scope="col">Produk</th>
                                    <th scope="col">Kategori</th>
                                    <th scope="col">Harga</th>
                                    <th scope="col">Jumlah</th>
                                    <th scope="col">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
<?php foreach ($items as $item): ?>
<?php $lineCents = (int) round(((float) $item['price']) * 100) * (int) $item['quantity']; ?>
                                <tr>
                                    <td data-label="Produk" class="adm-name"><?= e($item['name'] ?? '(produk tidak tersedia)') ?></td>
                                    <td data-label="Kategori"><?= e(PRODUCT_CATEGORIES[$item['category'] ?? ''] ?? '-') ?></td>
                                    <td data-label="Harga"><?= e(rupiah($item['price'])) ?></td>
                                    <td data-label="Jumlah"><?= (int) $item['quantity'] ?></td>
                                    <td data-label="Subtotal"><?= e(rupiah($lineCents / 100)) ?></td>
                                </tr>
<?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="orders-sum">Total rincian: <strong><?= e(rupiah($sumCents / 100)) ?></strong></p>
<?php if ($sumCents !== $totalCents): ?>
                    <p class="adm-alert is-error" role="alert">Total pesanan (<?= e(rupiah($order['total'])) ?>) tidak sama dengan jumlah rincian produk. Periksa data sebelum memproses pesanan.</p>
<?php endif; ?>
<?php endif; ?>
                </section>

                <section class="adm-card orders-card" aria-label="Informasi pembayaran">
                    <h2 class="orders-card__title">Pembayaran</h2>
<?php if (empty($payments)): ?>
                    <p class="orders-note">Belum ada data pembayaran untuk pesanan ini.</p>
<?php else: ?>
                    <div class="adm-table-wrap orders-items-wrap">
                        <table class="adm-table">
                            <colgroup><col style="width:25%"><col style="width:40%"><col style="width:35%"></colgroup>
                            <thead>
                                <tr><th scope="col">Metode</th><th scope="col">Status Pembayaran</th><th scope="col">Tanggal</th></tr>
                            </thead>
                            <tbody>
<?php foreach ($payments as $payment): ?>
<?php $payOff = $payment['status'] === 'rejected'; ?>
                                <tr>
                                    <td data-label="Metode"><?= e($payment['method']) ?><?php if (!empty($payment['payment_type'])): ?> <small>(<?= e(str_replace('_', ' ', (string) $payment['payment_type'])) ?>)</small><?php endif; ?></td>
                                    <td data-label="Status Pembayaran"><span class="adm-badge<?= $payOff ? ' is-off' : '' ?>"><?= e(PAYMENT_STATUS_LABELS[$payment['status']] ?? (string) $payment['status']) ?></span></td>
                                    <td data-label="Tanggal"><?= e(orders_format_date($payment['date'])) ?></td>
                                </tr>
<?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
<?php endif; ?>
                    <p class="orders-note">Pembayaran Midtrans diperbarui otomatis dari data resmi Midtrans (bukan dari browser pelanggan). Tindakan admin di bawah dipakai untuk pembayaran manual/lama.</p>
                </section>

                <section class="adm-card orders-card" aria-label="Tindakan">
                    <h2 class="orders-card__title">Tindakan</h2>
<?php if (empty($actions)): ?>
                    <p class="orders-note">
<?php if (in_array($order['status'], ORDER_STATUS_CLOSED, true)): ?>
                        Pesanan ini sudah ditutup, tidak ada tindakan yang tersedia.
<?php elseif ($order['status'] === 'paid' && !$hasFul): ?>
                        Pengerjaan pesanan belum dapat dikelola karena database belum diperbarui (migration_add_orders_fulfillment_status.sql).
<?php elseif ($order['status'] === 'paid' && ($order['fulfillment_status'] ?? '') === 'completed'): ?>
                        Pesanan ini sudah selesai.
<?php elseif ($order['status'] === 'paid'): ?>
                        Pesanan berstatus Dibayar tetapi tidak ada pembayaran berstatus Diterima. Periksa data pembayaran sebelum memproses.
<?php else: ?>
                        Belum ada tindakan yang tersedia untuk status pesanan saat ini.
<?php endif; ?>
                    </p>
<?php else: ?>
                    <div class="orders-actions">
<?php foreach ($actions as $key => $action): ?>
                        <form method="post" action="update_status.php" data-confirm="<?= e($action['confirm']) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                            <input type="hidden" name="action" value="<?= e($key) ?>">
                            <input type="hidden" name="q" value="<?= e($q) ?>">
                            <input type="hidden" name="page" value="<?= (int) $page ?>">
                            <button class="adm-btn adm-btn--lg adm-btn--<?= e($action['style']) ?>" type="submit"><?= e($action['label']) ?></button>
                        </form>
<?php endforeach; ?>
                    </div>
<?php endif; ?>
                </section>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
