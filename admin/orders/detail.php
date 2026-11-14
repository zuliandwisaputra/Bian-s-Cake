<?php
/**
 * Detail Pesanan (admin): data pelanggan, produk, jumlah, tanggal, total, informasi pembayaran,
 * dan tindakan yang diizinkan (terima/tolak pembayaran, batalkan, status pengerjaan).
 * Hanya admin. Semua tindakan dikirim POST ke update_status.php (CSRF + validasi server).
 *
 * Tombol di kanan atas: "Kabari via WhatsApp" (pesan status terisi otomatis, includes/order_notify.php)
 * dan "Cetak slip dapur" (print.php).
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';   // admin_flash(), PRODUCT_CATEGORIES
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/orders_admin.php';
require_once __DIR__ . '/../../includes/order_timeline.php';
require_once __DIR__ . '/../../includes/order_notify.php';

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
$waUrl = $state === 'ok' ? order_whatsapp_url($order, $items, $baseUrl) : '';
$back  = orders_list_url($q, $page);

$pageTitle     = ($state === 'ok' ? 'Pesanan ' . orders_code((int) $order['id']) . ' - ' : '') . "Kelola Pesanan - Admin Bian's Cake";
$adminActive   = 'orders';

require __DIR__ . '/../../includes/admin_header.php';

$badgeFor = static function (string $status): string {
    return ['pending_payment' => 'badge--wait', 'waiting_verification' => 'badge--info', 'paid' => 'badge--ok',
            'payment_rejected' => 'badge--danger', 'cancelled' => 'badge--off'][$status] ?? 'badge--off';
};
$payBadge = ['pending' => 'badge--wait', 'waiting_verification' => 'badge--info', 'accepted' => 'badge--ok', 'rejected' => 'badge--danger'];
?>
            <header class="adm-head">
                <div>
                    <a class="back-link" href="<?= e($back) ?>"><?= icon('arrow-left', 'ico--sm') ?> Kelola Pesanan</a>
                    <h1 class="adm-title"><?= $state === 'ok' ? 'Pesanan ' . e(orders_code((int) $order['id'])) : 'Detail pesanan' ?></h1>
<?php if ($state === 'ok'): ?>
                    <p class="adm-subtitle">Dipesan <?= e(orders_format_date($order['date'])) ?> oleh <?= e($order['customer'] ?? '-') ?></p>
<?php endif; ?>
                </div>
<?php if ($state === 'ok'): ?>
                <div class="adm-head__actions">
<?php if ($waUrl !== ''): ?>
                    <a class="btn btn--wa" href="<?= e($waUrl) ?>" target="_blank" rel="noopener" title="Buka WhatsApp dengan pesan status pesanan yang sudah terisi"><?= icon('chat') ?> Kabari via WhatsApp</a>
<?php endif; ?>
                    <a class="btn btn--ghost" href="print.php?id=<?= (int) $order['id'] ?>" target="_blank" rel="noopener"><?= icon('printer') ?> Cetak slip dapur</a>
                </div>
<?php endif; ?>
            </header>
<?php if ($flash): ?>
            <p class="alert <?= $flash['type'] === 'success' ? 'alert--ok' : 'alert--error' ?> adm-flash" role="status"><?= icon($flash['type'] === 'success' ? 'check-circle' : 'alert') ?><span><?= e($flash['message']) ?></span></p>
<?php endif; ?>

<?php if ($state !== 'ok'): ?>
            <div class="adm-card adm-message-card">
                <p class="adm-message"><?= $state === 'invalid' ? 'Alamat pesanan tidak valid.' : ($state === 'notfound' ? 'Pesanan tidak ditemukan.' : 'Detail pesanan belum dapat dimuat. Muat ulang halaman ini sebentar lagi.') ?></p>
                <a class="btn" href="<?= e($back) ?>">Kembali ke daftar pesanan</a>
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
    $shipCents  = (int) round(((float) ($order['shipping_fee'] ?? 0)) * 100);
    $sumCents  += $shipCents;   // total pesanan = produk + ongkos kirim
    $totalCents = (int) round(((float) $order['total']) * 100);
    $stepText   = ($hasFul && $order['status'] === 'paid') ? (FULFILLMENT_LABELS[$order['fulfillment_status']] ?? '-') : '-';
?>
            <div class="od-layout">
                <div class="od-main">
                    <section class="adm-card" aria-labelledby="od-items">
                        <h2 class="adm-card__title" id="od-items">Produk dipesan</h2>
<?php if (empty($items)): ?>
                        <p class="adm-note">Rincian produk untuk pesanan ini tidak tersedia.</p>
<?php else: ?>
                        <div class="adm-table-wrap">
                            <table class="adm-table adm-table--compact">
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
                                        <td data-label="Produk" class="adm-name"><?= e($item['name'] ?? '(produk tidak tersedia)') ?><?php if (!empty($item['cake_message'])): ?><span class="od-cake-msg">Tulisan: “<?= e((string) $item['cake_message']) ?>”</span><?php endif; ?></td>
                                        <td data-label="Kategori"><?= e(PRODUCT_CATEGORIES[$item['category'] ?? ''] ?? '-') ?></td>
                                        <td data-label="Harga"><?= e(rupiah($item['price'])) ?></td>
                                        <td data-label="Jumlah"><?= (int) $item['quantity'] ?></td>
                                        <td data-label="Subtotal" class="adm-money"><?= e(rupiah($lineCents / 100)) ?></td>
                                    </tr>
<?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
<?php if ($shipCents > 0 || ($order['delivery_method'] ?? '') === 'delivery'): ?>
                        <p class="od-sum od-sum--ship"><span>Ongkos kirim<?= !empty($order['delivery_district']) ? ' (Kec. ' . e((string) $order['delivery_district']) . ')' : '' ?></span><span><?= $shipCents > 0 ? e(rupiah($shipCents / 100)) : 'Gratis' ?></span></p>
<?php endif; ?>
                        <p class="od-sum"><span>Total rincian</span><strong><?= e(rupiah($sumCents / 100)) ?></strong></p>
<?php if ($sumCents !== $totalCents): ?>
                        <p class="alert alert--error" role="alert"><?= icon('alert') ?><span>Total pesanan (<?= e(rupiah($order['total'])) ?>) tidak sama dengan jumlah rincian produk dan ongkos kirim. Periksa data sebelum memproses pesanan.</span></p>
<?php endif; ?>
<?php endif; ?>
                    </section>

<?php if (!empty($order['order_note'])): ?>
                    <section class="adm-card od-note" aria-labelledby="od-note">
                        <h2 class="adm-card__title" id="od-note"><?= icon('pencil') ?> Catatan pembeli</h2>
                        <p><?= e((string) $order['order_note']) ?></p>
                    </section>
<?php endif; ?>

<?php if (!empty($order['delivery_method'])): ?>
                    <section class="adm-card" aria-labelledby="od-ship">
                        <h2 class="adm-card__title" id="od-ship"><?= icon($order['delivery_method'] === 'delivery' ? 'truck' : 'store') ?> Pengiriman</h2>
                        <dl class="adm-dl">
                            <div><dt>Metode</dt><dd><?= $order['delivery_method'] === 'delivery' ? 'Diantar' : 'Ambil sendiri di toko' ?></dd></div>
<?php if (!empty($order['scheduled_date'])): ?>
                            <div><dt>Tanggal <?= $order['delivery_method'] === 'delivery' ? 'antar' : 'ambil' ?></dt><dd><?= e(date('d-m-Y', strtotime((string) $order['scheduled_date']))) ?></dd></div>
<?php endif; ?>
                            <div><dt><?= $order['delivery_method'] === 'delivery' ? 'Nama penerima' : 'Nama pengambil' ?></dt><dd><?= e((string) $order['recipient_name']) ?></dd></div>
                            <div><dt>No. HP</dt><dd><?= e((string) $order['contact_phone']) ?></dd></div>
<?php if ($order['delivery_method'] === 'delivery'): ?>
                            <div><dt>Alamat</dt><dd><?= e(delivery_address_text($order['delivery_address'], $order['delivery_rt'], $order['delivery_rw'] ?? '', $order['delivery_village'], $order['delivery_district'])) ?></dd></div>
<?php endif; ?>
                        </dl>
                    </section>
<?php endif; ?>

                    <section class="adm-card" aria-labelledby="od-pay">
                        <h2 class="adm-card__title" id="od-pay"><?= icon('wallet') ?> Pembayaran</h2>
<?php if (empty($payments)): ?>
                        <p class="adm-note">Belum ada data pembayaran untuk pesanan ini.</p>
<?php else: ?>
                        <div class="adm-table-wrap">
                            <table class="adm-table adm-table--compact">
                                <thead>
                                    <tr><th scope="col">Metode</th><th scope="col">Status</th><th scope="col">Tanggal</th></tr>
                                </thead>
                                <tbody>
<?php foreach ($payments as $payment): ?>
                                    <tr>
                                        <td data-label="Metode"><?= e($payment['method']) ?><?php if (!empty($payment['payment_type'])): ?> <small>(<?= e(str_replace('_', ' ', (string) $payment['payment_type'])) ?>)</small><?php endif; ?></td>
                                        <td data-label="Status"><span class="badge <?= $payBadge[$payment['status']] ?? 'badge--off' ?>"><?= e(PAYMENT_STATUS_LABELS[$payment['status']] ?? (string) $payment['status']) ?></span></td>
                                        <td data-label="Tanggal"><?= e(orders_format_date($payment['date'])) ?></td>
                                    </tr>
<?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
<?php endif; ?>
                        <p class="adm-note">Pembayaran Midtrans diperbarui otomatis dari data resmi Midtrans (bukan dari browser pelanggan). Tindakan admin dipakai untuk pembayaran manual atau lama.</p>
                    </section>
                </div>

                <aside class="od-side">
                    <section class="adm-card od-status" aria-labelledby="od-status">
                        <h2 class="adm-card__title" id="od-status">Status</h2>
                        <dl class="adm-dl adm-dl--stack">
                            <div><dt>Pesanan</dt><dd><span class="badge <?= $badgeFor((string) $order['status']) ?>"><?= e($statusText) ?></span></dd></div>
                            <div><dt>Pengerjaan</dt><dd><?= $stepText !== '-' ? '<span class="badge badge--plain">' . e($stepText) . '</span>' : '-' ?></dd></div>
                            <div><dt>Total harga</dt><dd class="od-total"><?= e(rupiah($order['total'])) ?></dd></div>
                        </dl>
                        <details class="od-track"<?= $order['status'] === 'paid' ? ' open' : '' ?>>
                            <summary>Riwayat status (dilihat pembeli)</summary>
                            <?php order_timeline_render(order_timeline($order), 'track--compact'); ?>
                        </details>

<?php if (empty($actions)): ?>
                        <p class="adm-note">
<?php if (in_array($order['status'], ORDER_STATUS_CLOSED, true)): ?>
                            Pesanan ini sudah ditutup, tidak ada tindakan yang tersedia.
<?php elseif ($order['status'] === 'paid' && !$hasFul): ?>
                            Pengerjaan pesanan belum dapat dikelola karena database belum diperbarui. Jalankan database/update_database.sql.
<?php elseif ($order['status'] === 'paid' && ($order['fulfillment_status'] ?? '') === 'completed'): ?>
                            Pesanan ini sudah selesai.
<?php elseif ($order['status'] === 'paid'): ?>
                            Pesanan berstatus Dibayar tetapi tidak ada pembayaran berstatus Diterima. Periksa data pembayaran sebelum memproses.
<?php else: ?>
                            Belum ada tindakan yang tersedia untuk status pesanan saat ini.
<?php endif; ?>
                        </p>
<?php else: ?>
                        <div class="od-actions">
<?php foreach ($actions as $key => $action): ?>
<?php $btnClass = ['light' => '', 'dark' => ' btn--dark', 'danger' => ' btn--danger'][$action['style']] ?? ''; ?>
                            <form method="post" action="update_status.php" data-confirm="<?= e($action['confirm']) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                <input type="hidden" name="action" value="<?= e($key) ?>">
                                <input type="hidden" name="q" value="<?= e($q) ?>">
                                <input type="hidden" name="page" value="<?= (int) $page ?>">
                                <button class="btn btn--block<?= $btnClass ?>" type="submit"><?= e($action['label']) ?></button>
                            </form>
<?php endforeach; ?>
                        </div>
<?php endif; ?>
                    </section>

                    <section class="adm-card" aria-labelledby="od-cust">
                        <h2 class="adm-card__title" id="od-cust"><?= icon('user') ?> Pelanggan</h2>
                        <dl class="adm-dl adm-dl--stack">
                            <div><dt>Nama</dt><dd><?= e($order['customer'] ?? '-') ?></dd></div>
                            <div><dt>Email</dt><dd class="od-break"><?= e($order['customer_email'] ?? '-') ?></dd></div>
                        </dl>
                    </section>
                </aside>
            </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
