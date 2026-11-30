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
 * Ikon memakai includes/icons.php (SVG inline).
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/midtrans.php';
require_once __DIR__ . '/../includes/stock.php';

// Definisi "pembelian terkonfirmasi" (satu sumber untuk kartu Pelanggan dan Pendapatan)
const DASH_ORDER_STATUS_PAID    = 'paid';
const DASH_PAYMENT_STATUS_OK    = 'accepted';
const DASH_PAYMENT_METHODS      = "'QRIS','MIDTRANS'";   // metode yang dihitung (tetap, bukan input pengguna)
const DASH_RECENT_LIMIT         = 5;

// Perbarui pesanan Midtrans yang masih menunggu (notifikasi Midtrans tidak sampai di hosting gratis)
midtrans_sync_pending($pdo, null, 10, 60);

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

// [teks, kelas badge] untuk status pesanan
$statusLabels = [
    'pending_payment'      => ['Menunggu Pembayaran', 'badge--wait'],
    'waiting_verification' => ['Menunggu Verifikasi', 'badge--info'],
    'paid'                 => ['Dibayar', 'badge--ok'],
    'payment_rejected'     => ['Pembayaran Ditolak', 'badge--danger'],
    'cancelled'            => ['Dibatalkan', 'badge--off'],
];

$number    = static fn($v): string => $v === null || $v === false ? '-' : number_format((int) $v, 0, ',', '.');
$moneyText = ($totalRevenue === null || $totalRevenue === false) ? '-' : rupiah($totalRevenue);

$pageTitle   = "Dashboard - Admin Bian's Cake";
$adminActive = 'dashboard';

// Produk aktif yang stoknya habis / tinggal sedikit (peringatan untuk admin)
$lowStock = [];
if (stock_ready($pdo)) {
    try {
        $lowStock = $pdo->query("SELECT id, name, stock FROM products WHERE status = 'active' AND stock <= " . (int) STOCK_LOW . ' ORDER BY stock, name LIMIT 6')->fetchAll();
    } catch (PDOException $e) {
        error_log('Gagal memuat stok menipis: ' . $e->getMessage());
    }
}

require __DIR__ . '/../includes/admin_header.php';

$cards = [
    ['label' => 'Total pendapatan', 'value' => $moneyText,               'icon' => 'wallet',    'note' => 'Dari pesanan yang sudah dibayar', 'main' => true],
    ['label' => 'Total pesanan',    'value' => $number($totalOrders),    'icon' => 'clipboard', 'note' => 'Semua status',                     'main' => false],
    ['label' => 'Pelanggan',        'value' => $number($totalCustomers), 'icon' => 'users',     'note' => 'Yang sudah membeli',                'main' => false],
    ['label' => 'Produk',           'value' => $number($totalProducts),  'icon' => 'package',   'note' => 'Tersedia dan nonaktif',             'main' => false],
];
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Dashboard</h1>
                    <p class="adm-subtitle">Ringkasan seluruh pesanan, pelanggan, dan produk Bian’s Cake.</p>
                </div>
                <div class="adm-head__actions">
                    <a class="btn btn--soft" href="orders/index.php"><?= icon('clipboard') ?> Kelola pesanan</a>
                    <a class="btn" href="products/create.php"><?= icon('plus') ?> Tambah produk</a>
                </div>
            </header>

<?php if (!midtrans_ready()): ?>
            <p class="alert alert--info adm-flash" role="status"><?= icon('alert') ?><span>Pembayaran online belum aktif karena kunci Midtrans belum diisi. Pelanggan belum bisa membayar di website. Isi <code>MIDTRANS_SERVER_KEY</code> dan <code>MIDTRANS_CLIENT_KEY</code> di file <code>.env</code>.</span></p>
<?php endif; ?>
<?php if (!stock_ready($pdo)): ?>
            <p class="alert alert--info adm-flash" role="status"><?= icon('alert') ?><span>Database belum diperbarui: fitur <strong>stok</strong> dan beberapa fitur baru belum aktif. Jalankan <strong>database/update_database.sql</strong> di HeidiSQL, lalu muat ulang halaman.</span></p>
<?php endif; ?>
<?php if ($lowStock): ?>
            <p class="alert alert--info adm-flash" role="status"><?= icon('package') ?><span><strong>Stok menipis:</strong>
                <?= implode(', ', array_map(static fn($p): string => '<a href="products/edit.php?id=' . (int) $p['id'] . '">' . e($p['name']) . '</a> (' . ((int) $p['stock'] <= 0 ? 'habis' : 'sisa ' . (int) $p['stock']) . ')', $lowStock)) ?>.
                Tambah stoknya di Kelola Produk.</span></p>
<?php endif; ?>

            <div class="stats">
<?php foreach ($cards as $card): ?>
                <article class="stat<?= $card['main'] ? ' stat--main' : '' ?>">
                    <span class="stat__icon"><?= icon($card['icon']) ?></span>
                    <h2 class="stat__label"><?= e($card['label']) ?></h2>
                    <p class="stat__value"><?= e($card['value']) ?></p>
                    <p class="stat__note"><?= e($card['note']) ?></p>
                </article>
<?php endforeach; ?>
            </div>

            <section class="adm-card" aria-labelledby="recent-title">
                <div class="adm-card__head">
                    <h2 class="adm-card__title" id="recent-title">Pesanan terbaru</h2>
                    <a class="adm-link" href="orders/index.php">Lihat semua</a>
                </div>
                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th scope="col">Kode</th>
                                <th scope="col">Pelanggan</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Status</th>
                                <th scope="col"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody>
<?php if ($recentError): ?>
                            <tr><td colspan="5" class="adm-empty">Data pesanan belum dapat dimuat.</td></tr>
<?php elseif (empty($recentOrders)): ?>
                            <tr><td colspan="5" class="adm-empty">Belum ada pesanan. Pesanan dari website akan muncul di sini.</td></tr>
<?php else: ?>
<?php foreach ($recentOrders as $order): ?>
<?php
    [$statusText, $statusClass] = $statusLabels[$order['status']] ?? [(string) $order['status'], 'badge--off'];
    $timestamp = $order['date'] !== null ? strtotime((string) $order['date']) : false;
?>
                            <tr>
                                <td data-label="Kode" class="adm-code">#<?= (int) $order['id'] ?></td>
                                <td data-label="Pelanggan" class="adm-name"><?= e($order['customer'] ?? '-') ?></td>
                                <td data-label="Tanggal"><?= $timestamp !== false ? e(date('d-m-Y H:i', $timestamp)) : '-' ?></td>
                                <td data-label="Status"><span class="badge <?= $statusClass ?>"><?= e($statusText) ?></span></td>
                                <td data-label="Aksi" class="adm-cell-action"><a class="btn btn--sm btn--ghost" href="orders/detail.php?id=<?= (int) $order['id'] ?>">Detail</a></td>
                            </tr>
<?php endforeach; ?>
<?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
