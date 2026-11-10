<?php
/**
 * Dashboard Admin (desain Figma "Dashboard"). Hanya admin (includes/admin_check.php).
 * Menggantikan pengalih sementara ke Kelola Produk.
 *
 * Semua angka berasal dari database (tidak ada angka dummy):
 *   Total Pesanan    = jumlah baris tabel orders (semua status)
 *   Total Produk     = jumlah baris tabel products (aktif + nonaktif)
 *   Total Pelanggan  = jumlah customer UNIK yang memiliki pembelian terkonfirmasi
 *   Total Pendapatan = jumlah orders.total untuk pembelian terkonfirmasi
 * "Pembelian terkonfirmasi" = pesanan berstatus 'paid' DAN memiliki pembayaran QRIS
 * berstatus 'accepted'. Pesanan belum dibayar, pembayaran ditolak/menunggu verifikasi,
 * dan pesanan dibatalkan tidak dihitung. Definisinya ada di konstanta di bawah.
 *
 * File ikon kartu (opsional, SVG satu warna di assets/images/icons/):
 *   admin-stat-orders.svg, admin-stat-products.svg, admin-stat-customers.svg,
 *   admin-stat-revenue.svg  (bila belum ada, dipakai ikon admin yang sudah tersedia)
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

// Definisi "pembelian terkonfirmasi" (satu sumber untuk kartu Pelanggan dan Pendapatan)
const DASH_ORDER_STATUS_PAID    = 'paid';
const DASH_PAYMENT_STATUS_OK    = 'accepted';
const DASH_PAYMENT_METHODS      = "'QRIS','MIDTRANS'";   // metode yang dihitung (tetap, bukan input pengguna)
const DASH_RECENT_LIMIT         = 5;

$confirmedWhere = "o.status = :order_status
    AND EXISTS (SELECT 1 FROM payments p
                 WHERE p.order_id = o.id AND p.method IN (" . DASH_PAYMENT_METHODS . ") AND p.status = :payment_status)";
$confirmedParams = [
    'order_status'   => DASH_ORDER_STATUS_PAID,
    'payment_status' => DASH_PAYMENT_STATUS_OK,
];

/** Jalankan query angka tunggal; null jika gagal (kartu tampil "-", halaman tetap jalan). */
$scalar = static function (PDO $pdo, string $sql, array $params = []) {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Dashboard admin, query gagal: ' . $e->getMessage());
        return null;
    }
};

$totalOrders   = $scalar($pdo, 'SELECT COUNT(*) FROM orders');
$totalProducts = $scalar($pdo, 'SELECT COUNT(*) FROM products');
$totalCustomers = $scalar(
    $pdo,
    "SELECT COUNT(DISTINCT o.user_id)
       FROM orders o
       JOIN users u ON u.id = o.user_id AND u.role = 'customer'
      WHERE $confirmedWhere",
    $confirmedParams
);
$totalRevenue = $scalar(
    $pdo,
    "SELECT COALESCE(SUM(o.total), 0) FROM orders o WHERE $confirmedWhere",
    $confirmedParams
);

// Pesanan terbaru (urut tanggal pesanan, lalu id)
$recentOrders = [];
$recentError  = false;
try {
    $stmt = $pdo->prepare(
        'SELECT o.id, o.date, o.status, u.name AS customer
           FROM orders o
           LEFT JOIN users u ON u.id = o.user_id
          ORDER BY o.date DESC, o.id DESC
          LIMIT ' . (int) DASH_RECENT_LIMIT
    );
    $stmt->execute();
    $recentOrders = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Dashboard admin, pesanan terbaru gagal: ' . $e->getMessage());
    $recentError = true;
}

$statusLabels = [
    'pending_payment'      => ['Menunggu Pembayaran', false],
    'waiting_verification' => ['Menunggu Verifikasi', false],
    'paid'                 => ['Dibayar', false],
    'payment_rejected'     => ['Pembayaran Ditolak', true],
    'cancelled'            => ['Dibatalkan', true],
];

$number = static fn($v): string => $v === null || $v === false ? '-' : number_format((int) $v, 0, ',', '.');
$moneyText = ($totalRevenue === null || $totalRevenue === false) ? '-' : rupiah($totalRevenue);
$moneyClass = strlen($moneyText) > 14 ? ' dash-card__value--long' : ' dash-card__value--money';

$pageTitle     = "Dashboard - Admin Bian's Cake";
$adminActive   = 'dashboard';
$adminVariant  = 'dashboard';
$adminExtraCss = ['admin-dashboard.css'];

require __DIR__ . '/../includes/admin_header.php';

/** Ikon kartu: file khusus bila ada, kalau tidak ikon admin yang sudah tersedia. */
$statIcon = static function (array $files) use ($icon): string {
    foreach ($files as $file) {
        $html = $icon($file);
        if ($html !== '') {
            return $html;
        }
    }
    return '';
};

$cards = [
    ['label' => 'Total Pesanan',    'value' => $number($totalOrders),    'class' => '',          'icons' => ['admin-stat-orders.svg', 'admin-orders.svg']],
    ['label' => 'Total Produk',     'value' => $number($totalProducts),  'class' => '',          'icons' => ['admin-stat-products.svg', 'admin-products.svg']],
    ['label' => 'Total Pelanggan',  'value' => $number($totalCustomers), 'class' => '',          'icons' => ['admin-stat-customers.svg', 'admin-user.svg']],
    ['label' => 'Total Pendapatan', 'value' => $moneyText,               'class' => $moneyClass, 'icons' => ['admin-stat-revenue.svg']],
];
?>
                <header class="dash-head">
                    <h1 class="dash-title">Selamat Datang, Admin!</h1>
                    <p class="dash-subtitle">Kelola pesanan, produk, dan pelanggan dengan mudah.</p>
                </header>

                <div class="dash-stats">
<?php foreach ($cards as $card): ?>
                    <article class="dash-card">
                        <span class="dash-card__icon"><?= $statIcon($card['icons']) ?></span>
                        <h2 class="dash-card__label"><?= e($card['label']) ?></h2>
                        <p class="dash-card__value<?= $card['class'] ?>"><?= e($card['value']) ?></p>
                    </article>
<?php endforeach; ?>
                </div>

                <h2 class="dash-section">Pesanan Terbaru</h2>

                <div class="adm-table-wrap dash-table-wrap">
                    <table class="adm-table">
                        <colgroup>
                            <col style="width:12%"><col style="width:22%"><col style="width:26%"><col style="width:24%"><col style="width:16%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">Kode Pesanan</th>
                                <th scope="col">Nama Pelanggan</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
<?php if ($recentError): ?>
                            <tr><td colspan="5" class="adm-empty">Data pesanan belum dapat dimuat.</td></tr>
<?php elseif (empty($recentOrders)): ?>
                            <tr><td colspan="5" class="adm-empty">Belum ada pesanan.</td></tr>
<?php else: ?>
<?php foreach ($recentOrders as $i => $order): ?>
<?php
    [$statusText, $statusOff] = $statusLabels[$order['status']] ?? [(string) $order['status'], false];
    $timestamp = $order['date'] !== null ? strtotime((string) $order['date']) : false;
?>
                            <tr>
                                <td data-label="No"><?= $i + 1 ?></td>
                                <td data-label="Kode Pesanan">#<?= (int) $order['id'] ?></td>
                                <td data-label="Nama Pelanggan" class="adm-name"><?= e($order['customer'] ?? '-') ?></td>
                                <td data-label="Tanggal"><?= $timestamp !== false ? e(date('d-m-Y H:i', $timestamp)) : '-' ?></td>
                                <td data-label="Status"><span class="adm-badge<?= $statusOff ? ' is-off' : '' ?>"><?= e($statusText) ?></span></td>
                            </tr>
<?php endforeach; ?>
<?php endif; ?>
                        </tbody>
                    </table>
                </div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
