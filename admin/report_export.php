<?php
/**
 * Admin - Unduh Laporan Penjualan sebagai file Excel (.xlsx).
 * Sheet: Ringkasan, Pesanan (satu baris per pesanan), Per Produk, Per Hari.
 * Bila ekstensi PHP zip tidak aktif, laporan pesanan diunduh sebagai CSV (tetap bisa dibuka di Excel).
 * Hanya admin, hanya membaca data. Rentang tanggal sama dengan halaman Laporan (?dari=&sampai=).
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/report_data.php';
require_once __DIR__ . '/../includes/xlsx.php';

$range = report_range($_GET);
$from  = $range['from'];
$to    = $range['to'];

try {
    $data = report_load($pdo, $from, $to);
} catch (PDOException $e) {
    error_log('Gagal membuat ekspor laporan: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Laporan belum dapat dibuat. Kembali lalu coba lagi.';
    exit;
}

$s        = $data['summary'];
$period   = report_range_text($from, $to);
$fileBase = 'Laporan-Penjualan-BiansCake_' . $from . '_sd_' . $to;

// ----- Baris pesanan (dipakai Excel maupun CSV) -----
$orderCols = [
    ['label' => 'No. Pesanan',       'type' => 'int',      'width' => 12],
    ['label' => 'Tanggal Pesan',     'type' => 'datetime', 'width' => 17],
    ['label' => 'Tanggal Bayar',     'type' => 'datetime', 'width' => 17],
    ['label' => 'Pelanggan',         'type' => 'text',     'width' => 22],
    ['label' => 'Email',             'type' => 'text',     'width' => 26],
    ['label' => 'No. HP',            'type' => 'text',     'width' => 15],
    ['label' => 'Produk',            'type' => 'text',     'width' => 42],
    ['label' => 'Jumlah Kue',        'type' => 'int',      'width' => 11],
    ['label' => 'Cara Kirim',        'type' => 'text',     'width' => 14],
    ['label' => 'Kecamatan',         'type' => 'text',     'width' => 15],
    ['label' => 'Tanggal Ambil/Antar', 'type' => 'date',   'width' => 18],
    ['label' => 'Subtotal Produk',   'type' => 'money',    'width' => 16],
    ['label' => 'Ongkir',            'type' => 'money',    'width' => 12],
    ['label' => 'Total',             'type' => 'money',    'width' => 16],
    ['label' => 'Status Pengerjaan', 'type' => 'text',     'width' => 20],
];
$orderRows = [];
foreach ($data['orders'] as $o) {
    $orderRows[] = [
        (int) $o['id'],
        (string) $o['date'],
        (string) $o['sold_at'],
        (string) ($o['customer'] ?? ''),
        (string) ($o['customer_email'] ?? ''),
        (string) ($o['contact_phone'] ?? ''),
        implode(', ', $o['items']),
        (int) $o['qty'],
        report_method_text($o['delivery_method'] ?? null),
        (string) ($o['delivery_district'] ?? ''),
        !empty($o['scheduled_date']) ? substr((string) $o['scheduled_date'], 0, 10) : '',
        (float) $o['total'] - $o['ship'],
        $o['ship'],
        (float) $o['total'],
        FULFILLMENT_LABELS[$o['fulfillment_status'] ?? ''] ?? '',
    ];
}

// ----- CSV cadangan bila ZipArchive tidak tersedia -----
if (!xlsx_available()) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF" . "sep=;\n");   // BOM agar huruf terbaca benar; "sep=;" untuk Excel berbahasa Indonesia
    fputcsv($out, array_column($orderCols, 'label'), ';');
    foreach ($orderRows as $row) {
        foreach ($orderCols as $i => $c) {
            if ($c['type'] === 'money') {
                $row[$i] = (int) round((float) $row[$i]);
            } elseif ($c['label'] === 'No. HP' && $row[$i] !== '') {
                $row[$i] = implode('-', str_split((string) $row[$i], 4));   // 0812-3456-7890: angka 0 di depan tidak hilang
            } elseif ($c['type'] === 'text' && preg_match('/^[=+\-@\t\r]/', (string) $row[$i]) === 1) {
                $row[$i] = "'" . $row[$i];   // cegah teks (mis. nama pelanggan) dibaca Excel sebagai rumus
            }
        }
        fputcsv($out, $row, ';');
    }
    fclose($out);
    exit;
}

// ----- Excel -----
$info = ['Periode: ' . $period . ' (berdasarkan tanggal pembayaran diterima)', 'Dibuat: ' . date('d/m/Y H:i')];

$productRows = [];
foreach ($data['products'] as $p) {
    $productRows[] = [$p['name'], $p['category'], $p['qty'], $p['orders'], $p['revenue'],
                      $s['products'] > 0 ? $p['revenue'] / $s['products'] * 100 : 0];
}
$dayRows = [];
foreach ($data['days'] as $day => $d) {
    $dayRows[] = [$day, $d['orders'], $d['revenue']];
}

try {
    $bytes = xlsx_build([
        [
            'name' => 'Ringkasan', 'title' => "Laporan Penjualan Bian's Cake", 'info' => $info, 'plain' => true,
            'columns' => [['label' => 'Keterangan', 'type' => 'text', 'width' => 30], ['label' => 'Nilai', 'type' => 'money', 'width' => 20]],
            'rows' => [
                ['Pendapatan (termasuk ongkir)', $s['revenue']],
                ['Pendapatan produk', $s['products']],
                ['Ongkos kirim', $s['shipping']],
                ['Rata-rata per pesanan', round($s['average'])],
                ['Pesanan terjual', ['v' => $s['orders'], 't' => 'int']],
                ['Kue terjual', ['v' => $s['qty'], 't' => 'int']],
                ['Jenis produk terjual', ['v' => count($data['products']), 't' => 'int']],
            ],
        ],
        [
            'name' => 'Pesanan', 'title' => 'Pesanan terjual', 'info' => [$info[0]],
            'columns' => $orderCols, 'rows' => $orderRows,
            'total_row' => ['TOTAL', null, null, null, null, null, null, $s['qty'], null, null, null, $s['products'], $s['shipping'], $s['revenue'], null],
        ],
        [
            'name' => 'Per Produk', 'title' => 'Penjualan per produk', 'info' => [$info[0]],
            'columns' => [
                ['label' => 'Produk', 'type' => 'text', 'width' => 30],
                ['label' => 'Kategori', 'type' => 'text', 'width' => 16],
                ['label' => 'Terjual', 'type' => 'int', 'width' => 10],
                ['label' => 'Jumlah Pesanan', 'type' => 'int', 'width' => 15],
                ['label' => 'Pendapatan', 'type' => 'money', 'width' => 18],
                ['label' => 'Porsi', 'type' => 'percent', 'width' => 10],
            ],
            'rows' => $productRows,
            'total_row' => ['TOTAL', null, $s['qty'], null, $s['products'], null],
        ],
        [
            'name' => 'Per Hari', 'title' => 'Penjualan per hari', 'info' => [$info[0]],
            'columns' => [
                ['label' => 'Tanggal', 'type' => 'date', 'width' => 14],
                ['label' => 'Pesanan', 'type' => 'int', 'width' => 10],
                ['label' => 'Pendapatan', 'type' => 'money', 'width' => 18],
            ],
            'rows' => $dayRows,
            'total_row' => ['TOTAL', $s['orders'], $s['revenue']],
        ],
    ]);
} catch (RuntimeException $e) {
    error_log('Gagal membuat file Excel: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'File Excel belum dapat dibuat. Kembali lalu coba lagi.';
    exit;
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $fileBase . '.xlsx"');
header('Content-Length: ' . strlen($bytes));
header('Cache-Control: no-store');
echo $bytes;
