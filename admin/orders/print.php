<?php
/**
 * Slip dapur (admin): satu halaman siap cetak untuk tim dapur / pengemasan.
 * Berisi tanggal ambil/antar, daftar kue + tulisan di kue, catatan pembeli, penerima, dan status bayar.
 * Dibuka dari tombol "Cetak slip dapur" di detail pesanan. Hanya membaca data.
 * Ukuran kertas mengikuti printer (A5/A4); bagian tombol tidak ikut tercetak.
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/products_admin.php';   // PRODUCT_CATEGORIES
require_once __DIR__ . '/../../includes/orders_admin.php';
require_once __DIR__ . '/../../includes/checkout_data.php';    // co_format_date()

$rawId = $_GET['id'] ?? null;
$id    = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
$order = null;
$items = [];

if ($id !== false) {
    try {
        $order = orders_find($pdo, $id, orders_has_fulfillment($pdo));
        $items = $order ? orders_items($pdo, $id) : [];
    } catch (PDOException $e) {
        error_log('Gagal memuat slip dapur: ' . $e->getMessage());
    }
}
if (!$order) {
    http_response_code(404);
}

$cssHref = static function (string $file): string {
    $path = __DIR__ . '/../../assets/css/' . $file;
    return '../../assets/css/' . $file . '?v=' . (is_file($path) ? filemtime($path) : 0);
};

$paid     = $order && $order['status'] === 'paid';
$method   = (string) ($order['delivery_method'] ?? '');
$schedule = !empty($order['scheduled_date']) ? co_format_date(substr((string) $order['scheduled_date'], 0, 10)) : '';
$count    = 0;
foreach ($items as $it) {
    $count += (int) $it['quantity'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $order ? 'Slip Dapur #' . (int) $order['id'] : 'Slip Dapur' ?> - Bian's Cake</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Yeseva+One&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $cssHref('style.css') ?>">
    <link rel="stylesheet" href="<?= $cssHref('print-slip.css') ?>">
</head>
<body class="slip-page">
<?php if (!$order): ?>
    <main class="slip">
        <p class="slip__empty">Pesanan tidak ditemukan.</p>
    </main>
<?php else: ?>
    <div class="slip-tools">
        <button class="btn" type="button" data-print><?= icon('printer') ?> Cetak</button>
        <a class="btn btn--ghost" href="detail.php?id=<?= (int) $order['id'] ?>">Kembali ke detail</a>
    </div>

    <main class="slip">
        <header class="slip__head">
            <div>
                <p class="slip__brand">Bian’s Cake</p>
                <p class="slip__kind">Slip dapur</p>
            </div>
            <div class="slip__id">
                <p class="slip__no">#<?= (int) $order['id'] ?></p>
                <p class="slip__date">Dipesan <?= e(orders_format_date($order['date'])) ?></p>
            </div>
        </header>

<?php if (!$paid): ?>
        <p class="slip__warn"><?= icon('alert') ?> BELUM LUNAS (<?= e(ORDER_STATUS_LABELS[$order['status']] ?? (string) $order['status']) ?>). Jangan dibuat dulu.</p>
<?php endif; ?>

        <section class="slip__when">
            <p class="slip__method"><?= icon($method === 'delivery' ? 'truck' : 'store') ?> <?= $method === 'delivery' ? 'DIANTAR' : ($method === 'pickup' ? 'AMBIL DI TOKO' : 'CARA KIRIM BELUM DIISI') ?></p>
<?php if ($schedule !== ''): ?>
            <p class="slip__day"><?= e($schedule) ?></p>
<?php endif; ?>
        </section>

        <table class="slip__items">
            <thead>
                <tr><th scope="col">Jml</th><th scope="col">Kue</th><th scope="col" class="slip__check">Selesai</th></tr>
            </thead>
            <tbody>
<?php foreach ($items as $it): ?>
                <tr>
                    <td class="slip__qty"><?= (int) $it['quantity'] ?>&times;</td>
                    <td>
                        <p class="slip__name"><?= e($it['name'] ?? 'Produk dihapus') ?></p>
                        <p class="slip__cat"><?= e(PRODUCT_CATEGORIES[$it['category'] ?? ''] ?? '') ?></p>
<?php if (!empty($it['cake_message'])): ?>
                        <p class="slip__msg"><span>Tulisan di kue</span>“<?= e((string) $it['cake_message']) ?>”</p>
<?php endif; ?>
                    </td>
                    <td class="slip__check"><span class="slip__box" aria-hidden="true"></span></td>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
        <p class="slip__count"><?= $count ?> barang</p>

<?php if (!empty($order['order_note'])): ?>
        <section class="slip__note">
            <h2>Catatan pembeli</h2>
            <p><?= e((string) $order['order_note']) ?></p>
        </section>
<?php endif; ?>

        <section class="slip__to">
            <h2><?= $method === 'delivery' ? 'Penerima' : 'Pengambil' ?></h2>
            <dl>
                <div><dt>Nama</dt><dd><?= e(trim((string) ($order['recipient_name'] ?? '')) ?: (string) ($order['customer'] ?? '-')) ?></dd></div>
<?php if (!empty($order['contact_phone'])): ?>
                <div><dt>No. HP</dt><dd><?= e((string) $order['contact_phone']) ?></dd></div>
<?php endif; ?>
<?php if ($method === 'delivery'): ?>
                <div><dt>Alamat</dt><dd><?= e(delivery_address_text($order['delivery_address'] ?? '', $order['delivery_rt'] ?? '', $order['delivery_rw'] ?? '', $order['delivery_village'] ?? '', $order['delivery_district'] ?? '')) ?></dd></div>
<?php endif; ?>
                <div><dt>Total</dt><dd><?= e(rupiah($order['total'])) ?> <?= $paid ? '(lunas)' : '' ?></dd></div>
            </dl>
        </section>

        <footer class="slip__steps">
            <span><span class="slip__box" aria-hidden="true"></span> Dibuat</span>
            <span><span class="slip__box" aria-hidden="true"></span> Dicek</span>
            <span><span class="slip__box" aria-hidden="true"></span> Dikemas</span>
            <span><span class="slip__box" aria-hidden="true"></span> <?= $method === 'delivery' ? 'Diantar' : 'Diambil' ?></span>
        </footer>
    </main>
    <script>
        document.querySelector('[data-print]').addEventListener('click', function () { window.print(); });
    </script>
<?php endif; ?>
</body>
</html>
