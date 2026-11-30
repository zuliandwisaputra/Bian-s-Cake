<?php
/**
 * Pesanan Saya (customer login): daftar pesanan milik pelanggan sendiri, terbaru di atas.
 * Pesanan yang menunggu pembayaran bisa dibayar ulang lewat customer/payment.php.
 * Hanya MEMBACA data; status tidak pernah diubah di halaman ini.
 *
 *  - Tamu  -> diarahkan ke halaman login
 *  - Admin -> diarahkan ke Kelola Pesanan (admin/orders/index.php)
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/orders_admin.php';   // orders_has_fulfillment(), orders_format_date()
require_once __DIR__ . '/../includes/midtrans.php';

if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
    header('Location: ../auth/login.php');
    exit;
}
if ($_SESSION['role'] === 'admin') {
    header('Location: ../admin/orders/index.php');
    exit;
}

const MY_ORDERS_LIMIT = 50;

$userId    = (int) $_SESSION['user_id'];
$orders    = [];
$items     = [];   // order_id => [ [name, quantity, image], ... ]
$loadError = false;

// Status pembayaran terbaru dari Midtrans (pengganti notifikasi yang tidak sampai di hosting gratis)
midtrans_sync_pending($pdo, $userId, 5, 30);

try {
    $hasFul = orders_has_fulfillment($pdo);
    $stmt = $pdo->prepare(
        'SELECT id, date, status, total' . ($hasFul ? ', fulfillment_status' : '') . (orders_has_checkout($pdo) ? ', delivery_method' : '') . '
           FROM orders WHERE user_id = :u
          ORDER BY date DESC, id DESC
          LIMIT ' . (int) MY_ORDERS_LIMIT
    );
    $stmt->execute(['u' => $userId]);
    $orders = $stmt->fetchAll();

    if ($orders) {
        $ids  = array_map(static fn($o): int => (int) $o['id'], $orders);
        $in   = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            'SELECT d.order_id, d.quantity, p.name, p.image
               FROM order_details d LEFT JOIN products p ON p.id = d.product_id
              WHERE d.order_id IN (' . $in . ')
              ORDER BY d.id'
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $items[(int) $row['order_id']][] = $row;
        }
    }
} catch (PDOException $e) {
    error_log('Gagal memuat pesanan pelanggan: ' . $e->getMessage());
    $loadError = true;
}

/** [teks, kelas badge, keterangan] status pesanan untuk pelanggan. */
function my_order_status(array $o): array
{
    switch ($o['status']) {
        case 'pending_payment':
            return ['Menunggu pembayaran', 'badge--wait', 'Selesaikan pembayaran agar pesanan diproses.'];
        case 'waiting_verification':
            return ['Menunggu verifikasi', 'badge--info', 'Pembayaranmu sedang diperiksa.'];
        case 'payment_rejected':
            return ['Pembayaran gagal', 'badge--danger', 'Pembayaran tidak berhasil. Buat pesanan baru jika masih ingin memesan.'];
        case 'cancelled':
            return ['Dibatalkan', 'badge--off', 'Pesanan dibatalkan atau melewati batas waktu pembayaran.'];
        case 'paid':
            $method = (string) ($o['delivery_method'] ?? '');
            $steps = [
                'not_started' => ['Pembayaran diterima', 'Pesananmu masuk antrean pembuatan.'],
                'processing'  => ['Sedang dibuat', 'Kuemu sedang kami siapkan.'],
                'ready'       => $method === 'delivery' ? ['Sedang diantar', 'Kue sedang dalam perjalanan ke alamatmu.']
                               : ($method === 'pickup' ? ['Siap diambil', 'Kuemu sudah siap, silakan ambil di toko.'] : ['Siap diambil/dikirim', 'Kuemu sudah siap.']),
                'completed'   => ['Selesai', 'Terima kasih sudah memesan di Bian’s Cake.'],
            ];
            [$text, $note] = $steps[$o['fulfillment_status'] ?? 'not_started'] ?? $steps['not_started'];
            return [$text, 'badge--ok', $note];
        default:
            return [(string) $o['status'], 'badge--off', ''];
    }
}

$pageTitle = "Pesanan Saya - Bian's Cake";
$navActive = 'orders';

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar.php';
?>

        <div class="container page-head">
            <h1 class="page-title">Pesanan saya</h1>
            <p class="page-lead">Pantau status pesananmu. Pesanan yang belum dibayar bisa dibayar dari sini.</p>
        </div>

        <div class="container">
<?php if ($loadError): ?>
            <div class="card message-card">
                <?= icon('alert', 'ico--lg') ?>
                <h2 class="message-card__title">Daftar pesanan belum dapat dimuat</h2>
                <p>Muat ulang halaman ini sebentar lagi.</p>
            </div>
<?php elseif (!$orders): ?>
            <div class="card message-card">
                <?= icon('receipt', 'ico--lg') ?>
                <h2 class="message-card__title">Belum ada pesanan</h2>
                <p>Pesanan yang kamu buat akan muncul di sini, lengkap dengan statusnya.</p>
                <a class="btn" href="index.php#menu">Lihat menu</a>
            </div>
<?php else: ?>
            <ul class="orders">
<?php foreach ($orders as $o): ?>
<?php
    [$statusText, $badge, $note] = my_order_status($o);
    $lines  = $items[(int) $o['id']] ?? [];
    $first  = $lines[0] ?? null;
    $thumb  = ($first && !empty($first['image'])) ? asset_image('products/' . basename($first['image'])) : '';
    $count  = 0;
    foreach ($lines as $l) {
        $count += (int) $l['quantity'];
    }
    $title  = $first ? (string) ($first['name'] ?? 'Produk') : 'Pesanan';
    $others = count($lines) - 1;
?>
                <li class="card order-row">
                    <span class="order-row__thumb">
<?php if ($thumb !== ''): ?>
                        <img src="<?= $thumb ?>" alt="" loading="lazy">
<?php else: ?>
                        <?= icon('cake') ?>
<?php endif; ?>
                    </span>
                    <div class="order-row__info">
                        <p class="order-row__code">Pesanan #<?= (int) $o['id'] ?>, <?= e(orders_format_date($o['date'])) ?></p>
                        <p class="order-row__title"><?= e($title) ?><?= $others > 0 ? ' dan ' . $others . ' kue lainnya' : '' ?></p>
                        <p class="order-row__note"><?= $count ?> barang. <?= e($note) ?></p>
                    </div>
                    <div class="order-row__side">
                        <span class="badge <?= $badge ?>"><?= e($statusText) ?></span>
                        <span class="order-row__total"><?= e(rupiah($o['total'])) ?></span>
<?php if ($o['status'] === 'pending_payment'): ?>
                        <a class="btn btn--sm" href="payment.php?order=<?= (int) $o['id'] ?>">Bayar</a>
<?php elseif ($o['status'] === 'paid'): ?>
                        <a class="btn btn--sm btn--soft" href="payment.php?order=<?= (int) $o['id'] ?>"><?= icon('truck', 'ico--sm') ?> Lacak pesanan</a>
<?php else: ?>
                        <a class="btn btn--sm btn--ghost" href="payment.php?order=<?= (int) $o['id'] ?>">Lihat detail</a>
<?php endif; ?>
                    </div>
                </li>
<?php endforeach; ?>
            </ul>
<?php if (count($orders) >= MY_ORDERS_LIMIT): ?>
            <p class="page-lead">Menampilkan <?= (int) MY_ORDERS_LIMIT ?> pesanan terbaru.</p>
<?php endif; ?>
<?php endif; ?>
        </div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
