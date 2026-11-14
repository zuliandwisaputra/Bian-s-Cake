<?php
/**
 * Data Laporan Penjualan (admin/report.php dan ekspor Excel admin/report_export.php).
 *
 * "Terjual" = definisi yang sama dengan Dashboard: pesanan berstatus Dibayar yang memiliki
 * pembayaran Diterima (QRIS/Midtrans). Tanggal yang dipakai = tanggal pembayaran diterima
 * (paid_at); pesanan lama tanpa paid_at memakai tanggal pesan.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/orders_admin.php';   // orders_has_*(), FULFILLMENT_LABELS
require_once __DIR__ . '/products_admin.php'; // PRODUCT_CATEGORIES

const REPORT_TZ       = 'Asia/Jakarta';
const REPORT_MAX_DAYS = 366;

/**
 * Rentang tanggal dari query string (?dari=Y-m-d&sampai=Y-m-d). Bawaan: awal bulan ini s.d. hari ini.
 * @return array{from: string, to: string, error: string}
 */
function report_range(array $get): array
{
    $tz    = new DateTimeZone(REPORT_TZ);
    $today = new DateTimeImmutable('today', $tz);
    $parse = static function ($v) use ($tz): ?DateTimeImmutable {
        if (!is_string($v) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) !== 1) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v, $tz);
        return ($d && $d->format('Y-m-d') === $v) ? $d : null;
    };

    $from  = $parse($get['dari'] ?? null) ?? $today->modify('first day of this month');
    $to    = $parse($get['sampai'] ?? null) ?? $today;
    $error = '';
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    if ($from->diff($to)->days + 1 > REPORT_MAX_DAYS) {
        $from  = $to->modify('-' . (REPORT_MAX_DAYS - 1) . ' days');
        $error = 'Rentang laporan maksimal ' . REPORT_MAX_DAYS . ' hari; tanggal awal disesuaikan.';
    }

    return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'error' => $error];
}

/** Pilihan cepat rentang: label => [dari, sampai]. */
function report_presets(): array
{
    $t = new DateTimeImmutable('today', new DateTimeZone(REPORT_TZ));
    return [
        'Hari ini'   => [$t->format('Y-m-d'), $t->format('Y-m-d')],
        '7 hari'     => [$t->modify('-6 days')->format('Y-m-d'), $t->format('Y-m-d')],
        'Bulan ini'  => [$t->modify('first day of this month')->format('Y-m-d'), $t->format('Y-m-d')],
        'Bulan lalu' => [$t->modify('first day of last month')->format('Y-m-d'), $t->modify('last day of last month')->format('Y-m-d')],
        'Tahun ini'  => [$t->format('Y') . '-01-01', $t->format('Y-m-d')],
    ];
}

/** "1 Nov 2026 - 14 Nov 2026" */
function report_range_text(string $from, string $to): string
{
    $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $fmt = static function (string $ymd) use ($months): string {
        [$y, $m, $d] = array_map('intval', explode('-', $ymd));
        return $d . ' ' . $months[$m] . ' ' . $y;
    };
    return $from === $to ? $fmt($from) : $fmt($from) . ' - ' . $fmt($to);
}

/**
 * Semua data laporan untuk rentang [from, to] (inklusif).
 * @return array{orders: array, products: array, days: array, summary: array}
 */
function report_load(PDO $pdo, string $from, string $to): array
{
    $hasPaidAt = orders_has_tracking($pdo);
    $hasShip   = orders_has_shipping($pdo);
    $hasCo     = orders_has_checkout($pdo);
    $hasFul    = orders_has_fulfillment($pdo);
    $dateExpr  = $hasPaidAt ? 'COALESCE(o.paid_at, o.date)' : 'o.date';

    $where = "o.status = 'paid'
        AND EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.method IN ('QRIS','MIDTRANS') AND p.status = 'accepted')
        AND $dateExpr >= :from AND $dateExpr < :to_next";
    $params = [
        'from'    => $from . ' 00:00:00',
        'to_next' => (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
    ];

    $stmt = $pdo->prepare(
        "SELECT o.id, o.date, $dateExpr AS sold_at, o.total"
        . ($hasShip ? ', o.shipping_fee' : '')
        . ($hasFul ? ', o.fulfillment_status' : '')
        . ($hasCo ? ', o.delivery_method, o.delivery_district, o.scheduled_date, o.recipient_name, o.contact_phone' : '')
        . ", u.name AS customer, u.email AS customer_email
           FROM orders o LEFT JOIN users u ON u.id = o.user_id
          WHERE $where
          ORDER BY sold_at, o.id"
    );
    $stmt->execute($params);
    $orders = [];
    foreach ($stmt->fetchAll() as $o) {
        $o['items']     = [];
        $o['qty']       = 0;
        $o['ship']      = (float) ($o['shipping_fee'] ?? 0);
        $orders[(int) $o['id']] = $o;
    }

    $products = [];   // nama|kategori => [name, category, qty, revenue, orders]
    if ($orders) {
        $stmt = $pdo->prepare(
            "SELECT d.order_id, d.product_id, d.quantity, d.price, p.name, p.category
               FROM order_details d
               JOIN orders o ON o.id = d.order_id
               LEFT JOIN products p ON p.id = d.product_id
              WHERE $where
              ORDER BY d.order_id, d.id"
        );
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $d) {
            $oid = (int) $d['order_id'];
            if (!isset($orders[$oid])) {
                continue;
            }
            $name = (string) ($d['name'] ?? 'Produk dihapus');
            $qty  = (int) $d['quantity'];
            $sub  = (float) $d['price'] * $qty;
            $orders[$oid]['items'][] = $name . ' x' . $qty;
            $orders[$oid]['qty']    += $qty;

            $key = (int) ($d['product_id'] ?? 0) . '|' . $name;
            $products[$key] ??= ['name' => $name, 'category' => PRODUCT_CATEGORIES[$d['category'] ?? ''] ?? '-', 'qty' => 0, 'revenue' => 0.0, 'orders' => []];
            $products[$key]['qty']     += $qty;
            $products[$key]['revenue'] += $sub;
            $products[$key]['orders'][$oid] = true;
        }
    }
    $products = array_values($products);
    usort($products, static fn($a, $b): int => [$b['revenue'], $b['qty']] <=> [$a['revenue'], $a['qty']]);
    foreach ($products as &$p) {
        $p['orders'] = count($p['orders']);
    }
    unset($p);

    // Ringkasan + per hari
    $days    = [];
    $revenue = $ship = 0.0;
    $qty     = 0;
    foreach ($orders as $o) {
        $day = substr((string) $o['sold_at'], 0, 10);
        $days[$day] ??= ['orders' => 0, 'revenue' => 0.0];
        $days[$day]['orders']++;
        $days[$day]['revenue'] += (float) $o['total'];
        $revenue += (float) $o['total'];
        $ship    += $o['ship'];
        $qty     += $o['qty'];
    }
    ksort($days);
    $count = count($orders);

    return [
        'orders'   => array_values($orders),
        'products' => $products,
        'days'     => $days,
        'summary'  => [
            'revenue'  => $revenue,
            'orders'   => $count,
            'qty'      => $qty,
            'shipping' => $ship,
            'products' => $revenue - $ship,
            'average'  => $count > 0 ? $revenue / $count : 0,
        ],
    ];
}

/** Label cara kirim untuk laporan. */
function report_method_text(?string $method): string
{
    return ['delivery' => 'Diantar', 'pickup' => 'Ambil sendiri'][(string) $method] ?? '-';
}
