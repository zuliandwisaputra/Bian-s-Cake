<?php
/**
 * Fungsi bersama halaman admin Kelola Pesanan (admin/orders/*).
 *
 * Dua status yang SENGAJA dipisah:
 *   orders.status              status pesanan/pembayaran (dipakai juga oleh Dashboard)
 *   orders.fulfillment_status  status pengerjaan (lihat database/update_database.sql)
 * Perubahan fulfillment_status tidak pernah mengubah orders.status, sehingga angka
 * pendapatan Dashboard tidak berubah saat pesanan diproses atau selesai.
 *
 * Semua query memakai prepared statement. Perubahan status hanya lewat orders_apply_action()
 * (transaksi + penguncian baris + pemeriksaan ulang aturan di server).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/stock.php';

const ORDER_PER_PAGE = 20;

// Nilai harus sama dengan ENUM di database/bians_cake.sql
const ORDER_STATUS_LABELS = [
    'pending_payment'      => 'Menunggu Pembayaran',
    'waiting_verification' => 'Menunggu Verifikasi',
    'paid'                 => 'Dibayar',
    'payment_rejected'     => 'Pembayaran Ditolak',
    'cancelled'            => 'Dibatalkan',
];
const ORDER_STATUS_CLOSED = ['payment_rejected', 'cancelled'];   // badge gelap

const PAYMENT_STATUS_LABELS = [
    'pending'              => 'Belum Dibayar',
    'waiting_verification' => 'Menunggu Verifikasi',
    'accepted'             => 'Diterima',
    'rejected'             => 'Ditolak',
];

const FULFILLMENT_LABELS = [
    'not_started' => 'Belum Diproses',
    'processing'  => 'Sedang Diproses',
    'ready'       => 'Siap Diambil/Dikirim',
    'completed'   => 'Selesai',
];
// Maju satu langkah saja, tanpa mundur dan tanpa melompat
const FULFILLMENT_NEXT = [
    'not_started' => 'processing',
    'processing'  => 'ready',
    'ready'       => 'completed',
];
const FULFILLMENT_ACTION_LABELS = [
    'processing' => 'Mulai Proses Pesanan',
    'ready'      => 'Tandai Siap Diambil/Dikirim',
    'completed'  => 'Tandai Selesai',
];

function orders_code(int $id): string
{
    return '#' . $id;
}

function orders_format_date($value): string
{
    $time = $value !== null ? strtotime((string) $value) : false;
    return $time !== false ? date('d-m-Y H:i', $time) : '-';
}

/** Apakah kolom orders.fulfillment_status sudah ada (migration sudah dijalankan)? */
function orders_has_fulfillment(PDO $pdo): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'fulfillment_status'"
        );
        $stmt->execute();
        $cached = ((int) $stmt->fetchColumn()) === 1;
    } catch (PDOException $e) {
        error_log('Gagal memeriksa kolom fulfillment_status: ' . $e->getMessage());
        $cached = false;
    }
    return $cached;
}

function orders_clean_page($value): int
{
    $page = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) : false;
    return $page === false ? 1 : $page;
}

function orders_list_url(string $q = '', int $page = 1): string
{
    $params = [];
    if ($q !== '') {
        $params['q'] = $q;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    return 'index.php' . ($params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');
}

function orders_detail_url(int $id, string $q = '', int $page = 1): string
{
    $params = ['id' => $id];
    if ($q !== '') {
        $params['q'] = $q;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    return 'detail.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/** Klausa WHERE pencarian: kode pesanan (#25 atau 25) atau nama pelanggan. */
function orders_search_clause(string $q, array &$params): string
{
    if ($q === '') {
        return '';
    }
    $clauses = [];
    $code    = ltrim($q, '#');
    if ($code !== '' && ctype_digit($code) && strlen($code) <= 10) {
        $clauses[]      = 'o.id = :code';
        $params['code'] = (int) $code;
    }
    $clauses[]      = "u.name LIKE :like ESCAPE '!'";
    $params['like'] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';

    return ' WHERE (' . implode(' OR ', $clauses) . ')';
}

/** @return array{rows: array, total: int, pages: int, page: int} */
function orders_list(PDO $pdo, string $q, int $page, bool $hasFulfillment): array
{
    $params = [];
    $where  = orders_search_clause($q, $params);

    $count = $pdo->prepare('SELECT COUNT(*) FROM orders o LEFT JOIN users u ON u.id = o.user_id' . $where);
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages  = max(1, (int) ceil($total / ORDER_PER_PAGE));
    $page   = min($page, $pages);
    $offset = ($page - 1) * ORDER_PER_PAGE;

    $stmt = $pdo->prepare(
        'SELECT o.id, o.date, o.status, o.total, u.name AS customer'
        . ($hasFulfillment ? ', o.fulfillment_status' : '')
        . ' FROM orders o LEFT JOIN users u ON u.id = o.user_id'
        . $where
        . ' ORDER BY o.date DESC, o.id DESC LIMIT ' . (int) ORDER_PER_PAGE . ' OFFSET ' . (int) $offset
    );
    $stmt->execute($params);

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
}

/** Apakah kolom pengiriman/Midtrans sudah ada (database/update_database.sql sudah dijalankan)? */
function orders_has_checkout(PDO $pdo): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $cached = db_columns_exist($pdo, [
            'orders'        => ['delivery_method', 'scheduled_date', 'recipient_name', 'contact_phone', 'delivery_district',
                                'delivery_village', 'delivery_rt', 'delivery_rw', 'delivery_address', 'order_note'],
            'order_details' => ['cake_message'],
            'payments'      => ['payment_type', 'gateway_status'],
        ]);
    } catch (PDOException $e) {
        error_log('Gagal memeriksa kolom checkout: ' . $e->getMessage());
        $cached = false;
    }

    return $cached;
}

/** Kolom orders.shipping_fee (ongkos kirim) sudah ada? */
function orders_has_shipping(PDO $pdo): bool
{
    static $cached = null;
    if ($cached === null) {
        try {
            $cached = db_columns_exist($pdo, ['orders' => ['shipping_fee']]);
        } catch (PDOException $e) {
            error_log('Gagal memeriksa kolom ongkir: ' . $e->getMessage());
            $cached = false;
        }
    }

    return $cached;
}

function orders_find(PDO $pdo, int $id, bool $hasFulfillment): ?array
{
    $stmt = $pdo->prepare(
        'SELECT o.id, o.user_id, o.date, o.status, o.total, u.name AS customer, u.email AS customer_email'
        . ($hasFulfillment ? ', o.fulfillment_status' : '')
        . (orders_has_tracking($pdo) ? ', o.paid_at, o.processing_at, o.ready_at, o.completed_at' : '')
        . (orders_has_shipping($pdo) ? ', o.shipping_fee' : '')
        . (orders_has_checkout($pdo) ? ', o.delivery_method, o.scheduled_date, o.recipient_name, o.contact_phone, o.delivery_district, o.delivery_village, o.delivery_rt, o.delivery_rw, o.delivery_address, o.order_note' : '')
        . ' FROM orders o LEFT JOIN users u ON u.id = o.user_id WHERE o.id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $id]);
    $order = $stmt->fetch();

    return $order ?: null;
}

function orders_items(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare(
        'SELECT od.id, od.quantity, od.price, p.name, p.category'
        . (orders_has_checkout($pdo) ? ', od.cake_message' : '') . '
           FROM order_details od
           LEFT JOIN products p ON p.id = od.product_id
          WHERE od.order_id = :id
          ORDER BY od.id'
    );
    $stmt->execute(['id' => $id]);

    return $stmt->fetchAll();
}

function orders_payments(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT id, method, status, date' . (orders_has_checkout($pdo) ? ', payment_type, gateway_status' : '') . ' FROM payments WHERE order_id = :id ORDER BY date DESC, id DESC');
    $stmt->execute(['id' => $id]);

    return $stmt->fetchAll();
}

/**
 * Tindakan yang BOLEH dilakukan pada pesanan saat ini (sumber aturan tunggal:
 * dipakai untuk menampilkan tombol dan untuk memvalidasi ulang di server).
 *
 *   accept_payment / reject_payment : pesanan 'waiting_verification' dan ada pembayaran 'waiting_verification'
 *   cancel_order                    : pesanan 'pending_payment' atau 'waiting_verification'
 *   advance_fulfillment             : pesanan 'paid' dengan pembayaran 'accepted' (pembelian terkonfirmasi,
 *                                     sama dengan definisi Dashboard), maju satu langkah
 *
 * @return array<string, array{label: string, style: string, confirm: string}>
 */
function orders_available_actions(array $order, array $payments, bool $hasFulfillment): array
{
    $status          = (string) ($order['status'] ?? '');
    $paymentStatuses = array_map(static fn($p): string => (string) $p['status'], $payments);
    $actions         = [];

    if ($status === 'waiting_verification' && in_array('waiting_verification', $paymentStatuses, true)) {
        $actions['accept_payment'] = [
            'label'   => 'Terima Pembayaran',
            'style'   => 'light',
            'confirm' => 'Terima pembayaran pesanan ini? Pastikan dana QRIS sudah benar-benar masuk. Pesanan akan berstatus Dibayar dan dihitung sebagai pendapatan.',
        ];
        $actions['reject_payment'] = [
            'label'   => 'Tolak Pembayaran',
            'style'   => 'dark',
            'confirm' => 'Tolak pembayaran pesanan ini? Pesanan akan berstatus Pembayaran Ditolak.',
        ];
    }

    if (in_array($status, ['pending_payment', 'waiting_verification'], true)) {
        $actions['cancel_order'] = [
            'label'   => 'Batalkan Pesanan',
            'style'   => 'danger',
            'confirm' => 'Batalkan pesanan ini? Pesanan yang dibatalkan tidak dapat dibuka kembali.',
        ];
    }

    if ($hasFulfillment && $status === 'paid' && in_array('accepted', $paymentStatuses, true)) {
        $current = (string) ($order['fulfillment_status'] ?? 'not_started');
        $next    = FULFILLMENT_NEXT[$current] ?? null;
        if ($next !== null) {
            $label = FULFILLMENT_ACTION_LABELS[$next];
            $state = FULFILLMENT_LABELS[$next];
            if ($next === 'ready' && ($order['delivery_method'] ?? '') === 'delivery') {
                [$label, $state] = ['Tandai Sedang Diantar', 'Sedang Diantar'];
            } elseif ($next === 'ready' && ($order['delivery_method'] ?? '') === 'pickup') {
                [$label, $state] = ['Tandai Siap Diambil', 'Siap Diambil'];
            }
            $actions['advance_fulfillment'] = [
                'label'   => $label,
                'style'   => 'light',
                'confirm' => 'Ubah status pengerjaan menjadi "' . $state . '"? Pembeli akan melihat perubahan ini di halaman pesanannya.',
            ];
        }
    }

    return $actions;
}

/**
 * Jalankan satu tindakan admin pada pesanan, atomik. Aturan diperiksa ulang di dalam transaksi.
 *
 * @return array{ok: bool, message: string}
 */
function orders_apply_action(PDO $pdo, int $orderId, string $action, bool $hasFulfillment): array
{
    $fail = static fn(string $message): array => ['ok' => false, 'message' => $message];

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id, status' . ($hasFulfillment ? ', fulfillment_status' : '') . ' FROM orders WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $orderId]);
        $order = $stmt->fetch();
        if (!$order) {
            $pdo->rollBack();
            return $fail('Pesanan tidak ditemukan.');
        }

        $stmt = $pdo->prepare('SELECT id, status FROM payments WHERE order_id = :id FOR UPDATE');
        $stmt->execute(['id' => $orderId]);
        $payments = $stmt->fetchAll();

        $actions = orders_available_actions($order, $payments, $hasFulfillment);
        if (!isset($actions[$action])) {
            $pdo->rollBack();
            return $fail('Tindakan tidak dapat dilakukan karena status pesanan tidak sesuai atau sudah berubah. Muat ulang halaman.');
        }

        $code = orders_code($orderId);

        if ($action === 'accept_payment' || $action === 'reject_payment') {
            $accept   = $action === 'accept_payment';
            $payment  = $pdo->prepare("UPDATE payments SET status = :new WHERE order_id = :id AND status = 'waiting_verification'");
            $payment->execute(['new' => $accept ? 'accepted' : 'rejected', 'id' => $orderId]);
            $paidAt   = ($accept && orders_has_tracking($pdo)) ? ', paid_at = COALESCE(paid_at, NOW())' : '';
            $orderUpd = $pdo->prepare("UPDATE orders SET status = :new" . $paidAt . " WHERE id = :id AND status = 'waiting_verification'");
            $orderUpd->execute(['new' => $accept ? 'paid' : 'payment_rejected', 'id' => $orderId]);
            if ($payment->rowCount() < 1 || $orderUpd->rowCount() !== 1) {
                throw new RuntimeException('conflict');
            }
            if ($accept) {
                stock_deduct_for_order($pdo, $orderId);   // stok berkurang saat pesanan menjadi Dibayar
            }
            $message = $accept
                ? "Pembayaran pesanan $code diterima. Pesanan kini berstatus Dibayar."
                : "Pembayaran pesanan $code ditolak. Pesanan kini berstatus Pembayaran Ditolak.";
        } elseif ($action === 'cancel_order') {
            $upd = $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = :id AND status IN ('pending_payment', 'waiting_verification')");
            $upd->execute(['id' => $orderId]);
            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('conflict');
            }
            $message = "Pesanan $code dibatalkan.";
        } else { // advance_fulfillment
            $current = (string) ($order['fulfillment_status'] ?? 'not_started');
            $next    = FULFILLMENT_NEXT[$current];
            // Waktu tiap langkah untuk lacak pesanan (nama kolom dari daftar tetap, bukan input)
            $timeCol = ['processing' => 'processing_at', 'ready' => 'ready_at', 'completed' => 'completed_at'][$next];
            $setTime = orders_has_tracking($pdo) ? ', ' . $timeCol . ' = NOW()' : '';
            $upd     = $pdo->prepare("UPDATE orders SET fulfillment_status = :next" . $setTime . " WHERE id = :id AND status = 'paid' AND fulfillment_status = :current");
            $upd->execute(['next' => $next, 'id' => $orderId, 'current' => $current]);
            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('conflict');
            }
            $message = "Status pengerjaan pesanan $code diubah menjadi " . FULFILLMENT_LABELS[$next] . '.';
        }

        $pdo->commit();
        return ['ok' => true, 'message' => $message];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getMessage() === 'conflict') {
            return $fail('Status pesanan baru saja berubah. Muat ulang halaman lalu coba lagi.');
        }
        error_log('Gagal mengubah status pesanan: ' . $e->getMessage());
        return $fail('Perubahan status gagal disimpan. Silakan coba lagi.');
    }
}
