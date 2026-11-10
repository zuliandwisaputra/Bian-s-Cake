<?php
/**
 * Fungsi halaman admin Histori Pemesanan (admin/history/*). Hanya MEMBACA data.
 *
 * Riwayat = pesanan yang sudah mencapai status akhir:
 *   - Selesai            : orders.status = 'paid' DAN orders.fulfillment_status = 'completed'
 *   - Dibatalkan         : orders.status = 'cancelled'
 *   - Pembayaran Ditolak : orders.status = 'payment_rejected'
 * Pesanan yang masih berjalan tetap dikelola di Kelola Pesanan. Status ini sama dengan yang
 * dibuat oleh tindakan admin di Kelola Pesanan, dan tidak mengubah hitungan Dashboard.
 *
 * Bila kolom fulfillment_status belum ada (migration belum dijalankan), riwayat hanya
 * memuat pesanan Dibatalkan dan Pembayaran Ditolak.
 */

require_once __DIR__ . '/orders_admin.php';

/** Kondisi SQL "status akhir" (tanpa input pengguna). */
function history_final_clause(bool $hasFulfillment): string
{
    $parts = ["o.status IN ('payment_rejected', 'cancelled')"];
    if ($hasFulfillment) {
        $parts[] = "(o.status = 'paid' AND o.fulfillment_status = 'completed')";
    }

    return '(' . implode(' OR ', $parts) . ')';
}

/** Tanggal 'YYYY-MM-DD' yang valid, atau '' bila tidak valid. */
function history_clean_date($value): string
{
    if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
        return '';
    }
    [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];

    return ($year >= 2000 && $year <= 2100 && checkdate($month, $day, $year)) ? $value : '';
}

/** @return array{0: string, 1: bool} [label status akhir, tampil sebagai badge gelap] */
function history_status(array $order): array
{
    if ($order['status'] === 'paid') {
        return [FULFILLMENT_LABELS['completed'], false];
    }

    return [ORDER_STATUS_LABELS[$order['status']] ?? (string) $order['status'], true];
}

function history_url(string $q = '', string $from = '', string $to = '', int $page = 1): string
{
    $params = [];
    if ($q !== '') {
        $params['q'] = $q;
    }
    if ($from !== '') {
        $params['dari'] = $from;
    }
    if ($to !== '') {
        $params['sampai'] = $to;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }

    return 'index.php' . ($params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');
}

/**
 * Daftar riwayat dengan pencarian (kode pesanan / nama pelanggan) dan filter tanggal pesanan
 * (inklusif, dari 00:00 tanggal awal sampai akhir tanggal akhir).
 *
 * @return array{rows: array, total: int, pages: int, page: int}
 */
function history_list(PDO $pdo, string $q, string $from, string $to, int $page, bool $hasFulfillment): array
{
    $params     = [];
    $conditions = [history_final_clause($hasFulfillment)];

    $search = orders_search_clause($q, $params);          // ' WHERE (...)' atau ''
    if ($search !== '') {
        $conditions[] = substr($search, strlen(' WHERE '));
    }
    if ($from !== '') {
        $conditions[]         = 'o.date >= :date_from';
        $params['date_from'] = $from . ' 00:00:00';
    }
    if ($to !== '') {
        $conditions[]       = 'o.date < :date_to';
        $params['date_to'] = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    }
    $where = ' WHERE ' . implode(' AND ', $conditions);

    $count = $pdo->prepare('SELECT COUNT(*) FROM orders o LEFT JOIN users u ON u.id = o.user_id' . $where);
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages  = max(1, (int) ceil($total / ORDER_PER_PAGE));
    $page   = min($page, $pages);
    $offset = ($page - 1) * ORDER_PER_PAGE;

    $stmt = $pdo->prepare(
        'SELECT o.id, o.date, o.status, o.total, u.name AS customer'
        . ' FROM orders o LEFT JOIN users u ON u.id = o.user_id'
        . $where
        . ' ORDER BY o.date DESC, o.id DESC LIMIT ' . (int) ORDER_PER_PAGE . ' OFFSET ' . (int) $offset
    );
    $stmt->execute($params);

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
}
