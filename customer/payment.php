<?php
/**
 * Halaman pembayaran satu pesanan (customer login, hanya miliknya sendiri).
 * URL: customer/payment.php?order=<id>[&pay=1]
 *   - menanyakan status terbaru ke Midtrans (server-side) saat pesanan belum lunas
 *   - tombol "Bayar Sekarang" membuka popup Midtrans Snap dengan token yang tersimpan
 *   - pesanan yang tak dibayar > expiry_hours dibatalkan di sini
 * Status tidak pernah diubah dari browser.
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/checkout_data.php';
require_once __DIR__ . '/../includes/midtrans.php';
require_once __DIR__ . '/../includes/order_timeline.php';
require_once __DIR__ . '/../includes/shipping.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../auth/login.php');
    exit;
}
if (($_SESSION['role'] ?? '') === 'admin') {
    header('Location: ../admin/index.php');
    exit;
}

const PAY_STATUS_TEXT = [
    'pending_payment'      => 'Menunggu Pembayaran',
    'waiting_verification' => 'Menunggu Verifikasi',
    'paid'                 => 'Pembayaran Berhasil',
    'payment_rejected'     => 'Pembayaran Gagal',
    'cancelled'            => 'Dibatalkan / Kedaluwarsa',
];

$raw     = $_GET['order'] ?? null;
$orderId = is_string($raw) ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
$state   = 'ok';   // ok | notfound | error
$order   = null;
$lines   = [];
$syncMsg = '';

if ($orderId === false) {
    $state = 'notfound';
    http_response_code(404);
} else {
    try {
        $load = static function () use ($pdo, $orderId): ?array {
            $stmt = $pdo->prepare(
                'SELECT o.*, TIMESTAMPDIFF(SECOND, o.date, NOW()) AS age_seconds, p.gateway_order_id, p.snap_token, p.payment_type, p.status AS payment_status
                   FROM orders o LEFT JOIN payments p ON p.order_id = o.id
                  WHERE o.id = :id AND o.user_id = :u LIMIT 1'
            );
            $stmt->execute(['id' => $orderId, 'u' => (int) $_SESSION['user_id']]);
            $row = $stmt->fetch();
            return $row ?: null;
        };
        $order = $load();
        if ($order === null) {
            $state = 'notfound';
            http_response_code(404);
        } else {
            $cfg = midtrans_config();
            $hours = max(1, (int) ($cfg['expiry_hours'] ?? 24));
            if (in_array($order['status'], ['pending_payment', 'waiting_verification'], true) && !empty($order['gateway_order_id'])) {
                if (midtrans_ready()) {
                    $res = midtrans_sync_order($pdo, (string) $order['gateway_order_id']);
                    if (!$res['ok']) {
                        $syncMsg = 'Status terbaru belum dapat diperiksa. Muat ulang halaman sebentar lagi.';
                    }
                    $order = $load() ?? $order;
                }
                // Lewat batas waktu tanpa pembayaran -> batalkan (hanya jika masih menunggu)
                if ($order['status'] === 'pending_payment' && (int) $order['age_seconds'] > $hours * 3600) {
                    $pdo->beginTransaction();
                    $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = :id AND status = 'pending_payment'")->execute(['id' => $orderId]);
                    $pdo->prepare("UPDATE payments SET status = 'rejected' WHERE order_id = :id AND status = 'pending'")->execute(['id' => $orderId]);
                    $pdo->commit();
                    $order = $load() ?? $order;
                }
            }
            $stmt = $pdo->prepare(
                'SELECT pr.name, d.quantity, d.price, d.cake_message FROM order_details d JOIN products pr ON pr.id = d.product_id
                  WHERE d.order_id = :id ORDER BY d.id'
            );
            $stmt->execute(['id' => $orderId]);
            $lines = $stmt->fetchAll();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('payment.php: ' . $e->getMessage());
        $state = 'error';
        http_response_code(500);
    }
}

$cfg       = midtrans_config();
$canPay    = $state === 'ok' && $order['status'] === 'pending_payment' && !empty($order['snap_token']) && midtrans_ready();
$autoOpen  = $canPay && (($_GET['pay'] ?? '') === '1');
$statusCls = $state === 'ok' ? ($order['status'] === 'paid' ? ' is-paid' : (in_array($order['status'], ['cancelled', 'payment_rejected'], true) ? ' is-closed' : '')) : '';

// Judul dan keterangan mengikuti status pengerjaan (lacak pesanan)
$isPending = $state === 'ok' && $order['status'] === 'pending_payment';
$headline  = $state === 'ok' ? (PAY_STATUS_TEXT[$order['status']] ?? $order['status']) : '';
$timeline  = $state === 'ok' ? order_timeline($order) : [];
if ($state === 'ok' && $order['status'] === 'paid') {
    $ful = (string) ($order['fulfillment_status'] ?? 'not_started');
    if ($ful === 'completed') {
        $headline = 'Pesanan selesai';
    } elseif ($ful === 'ready') {
        $headline = ($order['delivery_method'] ?? '') === 'delivery' ? 'Sedang diantar' : (($order['delivery_method'] ?? '') === 'pickup' ? 'Siap diambil di toko' : 'Siap diambil/dikirim');
    } elseif ($ful === 'processing') {
        $headline = 'Kue sedang dibuat';
    }
}

$pageTitle = ($isPending || $state !== 'ok' ? 'Pembayaran' : 'Detail Pesanan') . " - Bian's Cake";
$pageCss   = [];
$showSiteFooter = false;

$statusIcon  = ['paid' => 'check-circle', 'pending_payment' => 'clock', 'waiting_verification' => 'clock', 'payment_rejected' => 'alert', 'cancelled' => 'x'];

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar_logo.php';
?>

        <div class="container page-head page-head--narrow">
            <a class="back-link" href="orders.php"><?= icon('arrow-left', 'ico--sm') ?> Pesanan saya</a>
            <h1 class="page-title"><?= ($isPending || $state !== 'ok') ? 'Pembayaran' : 'Detail pesanan' ?></h1>
        </div>

        <div class="container container--narrow">
<?php if ($state !== 'ok'): ?>
            <div class="card message-card">
                <?= icon('receipt', 'ico--lg') ?>
                <h2 class="message-card__title"><?= $state === 'notfound' ? 'Pesanan tidak ditemukan' : 'Halaman pembayaran belum dapat dimuat' ?></h2>
                <p><?= $state === 'notfound' ? 'Periksa daftar pesananmu, atau buat pesanan baru dari menu.' : 'Muat ulang halaman ini sebentar lagi.' ?></p>
                <a class="btn" href="orders.php">Lihat pesanan saya</a>
            </div>
<?php else: ?>
            <article class="card pay-card<?= $statusCls ?>" data-order="<?= (int) $order['id'] ?>">
                <div class="pay-card__head">
                    <span class="pay-card__icon"><?= icon($statusIcon[$order['status']] ?? 'receipt', 'ico--lg') ?></span>
                    <div>
                        <p class="pay-card__code">Pesanan #<?= (int) $order['id'] ?></p>
                        <h2 class="pay-card__status" role="status"><?= e($headline) ?></h2>
                    </div>
                </div>

<?php if ($order['status'] === 'paid' && ($order['fulfillment_status'] ?? 'not_started') === 'not_started'): ?>
                <p class="pay-card__lead">Terima kasih! Pembayaranmu sudah kami terima<?= !empty($order['payment_type']) ? ' (' . e(str_replace('_', ' ', (string) $order['payment_type'])) . ')' : '' ?>. Pesananmu akan segera kami proses.</p>
<?php elseif ($order['status'] === 'paid'): ?>
                <p class="pay-card__lead">Pantau perkembangan pesananmu di bawah. Halaman ini selalu menampilkan status terbaru.</p>
<?php elseif ($order['status'] === 'pending_payment'): ?>
                <p class="pay-card__lead">Selesaikan pembayaran dalam <?= (int) max(1, (int) ($cfg['expiry_hours'] ?? 24)) ?> jam. Setelah lewat batas waktu, pesanan dibatalkan otomatis.</p>
<?php elseif ($order['status'] === 'waiting_verification'): ?>
                <p class="pay-card__lead">Pembayaranmu sedang diverifikasi. Periksa kembali halaman ini beberapa saat lagi.</p>
<?php else: ?>
                <p class="pay-card__lead">Pesanan ini tidak dapat dibayar lagi. Buat pesanan baru dari menu.</p>
<?php endif; ?>
<?php if ($syncMsg !== ''): ?>
                <p class="alert alert--info" role="alert"><?= icon('alert') ?><span><?= e($syncMsg) ?></span></p>
<?php endif; ?>

                <section class="pay-track" aria-label="Status pesanan">
                    <h3 class="pay-track__title">Status pesanan</h3>
                    <?php order_timeline_render($timeline); ?>
                </section>

                <dl class="review">
<?php if (!empty($order['scheduled_date'])): ?>
                    <div><dt><?= icon('calendar', 'ico--sm') ?> Tanggal</dt><dd><?= e(co_format_date((string) $order['scheduled_date'])) ?></dd></div>
<?php endif; ?>
<?php if (!empty($order['delivery_method'])): ?>
                    <div><dt><?= icon($order['delivery_method'] === 'delivery' ? 'truck' : 'store', 'ico--sm') ?> Pengiriman</dt><dd><?= $order['delivery_method'] === 'delivery' ? 'Diantar' : 'Ambil sendiri di toko' ?></dd></div>
                    <div><dt><?= icon('user', 'ico--sm') ?> <?= $order['delivery_method'] === 'delivery' ? 'Penerima' : 'Pengambil' ?></dt><dd><?= e((string) $order['recipient_name']) ?>, <?= e((string) $order['contact_phone']) ?></dd></div>
<?php if ($order['delivery_method'] === 'delivery'): ?>
                    <div><dt><?= icon('pin', 'ico--sm') ?> Alamat</dt><dd><?= e(delivery_address_text($order['delivery_address'], $order['delivery_rt'], $order['delivery_rw'] ?? '', $order['delivery_village'], $order['delivery_district'])) ?></dd></div>
<?php else: $store = co_store_location(); ?>
                    <div><dt><?= icon('pin', 'ico--sm') ?> Lokasi</dt><dd><?= e($store['address']) ?><?php if ($store['map_url'] !== ''): ?> <a href="<?= e($store['map_url']) ?>" target="_blank" rel="noopener noreferrer">Google Maps</a><?php endif; ?></dd></div>
<?php endif; ?>
<?php endif; ?>
<?php if (!empty($order['order_note'])): ?>
                    <div><dt><?= icon('pencil', 'ico--sm') ?> Catatan</dt><dd><?= e((string) $order['order_note']) ?></dd></div>
<?php endif; ?>
                </dl>

                <ul class="review-lines">
<?php foreach ($lines as $l): ?>
                    <li>
                        <span><?= e($l['name']) ?> <small>&times; <?= (int) $l['quantity'] ?></small>
<?php if (!empty($l['cake_message'])): ?>
                            <small class="co-cake-msg">Tulisan: “<?= e((string) $l['cake_message']) ?>”</small>
<?php endif; ?>
                        </span>
                        <span><?= e(rupiah((float) $l['price'] * (int) $l['quantity'])) ?></span>
                    </li>
<?php endforeach; ?>
                </ul>
<?php $ship = (int) round((float) ($order['shipping_fee'] ?? 0)); ?>
<?php if (($order['delivery_method'] ?? '') === 'delivery' || $ship > 0): ?>
                <div class="co-sums">
                    <p class="co-total co-total--sub"><span>Subtotal produk</span><span><?= e(rupiah((float) $order['total'] - $ship)) ?></span></p>
                    <p class="co-total co-total--sub"><span>Ongkos kirim<?= !empty($order['delivery_district']) ? ' (Kec. ' . e((string) $order['delivery_district']) . ')' : '' ?></span><span><?= e(shipping_fee_text($ship)) ?></span></p>
                </div>
<?php endif; ?>
                <p class="co-total co-total--grand"><span>Total pembayaran</span><strong><?= e(rupiah($order['total'])) ?></strong></p>

<?php if ($canPay): ?>
<?php
    // Client Key memang dirancang Midtrans untuk browser (membuka popup Snap) dan tidak bisa
    // dipakai menarik uang. Server Key yang rahasia TIDAK pernah dikirim ke browser; hanya
    // dipakai includes/midtrans.php di server.
?>
                <div id="pay-root"
                     data-token="<?= e((string) $order['snap_token']) ?>"
                     data-client-key="<?= e((string) $cfg['client_key']) ?>"
                     data-snap-url="<?= e(midtrans_snap_js_url()) ?>"
                     data-return="payment.php?order=<?= (int) $order['id'] ?>"
                     data-auto="<?= $autoOpen ? '1' : '0' ?>"></div>
                <p id="pay-msg" class="pay-card__msg" role="alert" aria-live="polite"></p>
                <div class="pay-actions">
                    <button type="button" id="pay-open" class="btn btn--lg"><?= icon('lock') ?> Bayar Sekarang</button>
                    <a class="btn btn--lg btn--ghost" href="payment.php?order=<?= (int) $order['id'] ?>">Periksa status</a>
                </div>
                <p class="co-panel__hint"><?= icon('shield', 'ico--sm') ?> Pembayaran diproses aman oleh Midtrans.</p>
<?php else: ?>
                <div class="pay-actions">
                    <a class="btn btn--lg" href="orders.php">Lihat pesanan saya</a>
                    <a class="btn btn--lg btn--ghost" href="index.php#menu">Kembali ke menu</a>
                </div>
<?php endif; ?>
            </article>
<?php endif; ?>
        </div>

<?php if ($canPay): ?>
    <script src="<?= e($baseUrl) ?>/assets/js/payment.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/payment.js') ?>"></script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
