<?php
/**
 * Timeline "lacak pesanan" (seperti di marketplace) untuk satu pesanan.
 * Dipakai halaman pembeli (customer/payment.php) dan detail pesanan admin.
 *
 *   $steps = order_timeline($order);   // $order = baris tabel orders
 *   order_timeline_render($steps);     // cetak <ol class="track">
 *
 * Waktu tiap langkah diambil dari kolom paid_at, processing_at, ready_at, completed_at
 * (database/update_database.sql). Pesanan lama tanpa waktu tetap tampil, hanya tanpa jam.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/icons.php';

if (!function_exists('order_time_text')) {
    /** "17 Nov 2026, 14:05" dari DATETIME, atau '' bila kosong. */
    function order_time_text($value): string
    {
        $ts = $value ? strtotime((string) $value) : false;
        if ($ts === false) {
            return '';
        }
        $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return (int) date('j', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y, H:i', $ts);
    }
}

if (!function_exists('order_timeline')) {
    /**
     * Langkah-langkah pesanan: [ ['label', 'note', 'time', 'state' => done|current|todo|bad, 'icon'], ... ]
     * 'current' = status yang sedang berlaku sekarang; 'todo' = belum terjadi.
     */
    function order_timeline(array $order): array
    {
        $status   = (string) ($order['status'] ?? '');
        $ful      = (string) ($order['fulfillment_status'] ?? 'not_started');
        $delivery = ($order['delivery_method'] ?? '') === 'delivery';
        $pickup   = ($order['delivery_method'] ?? '') === 'pickup';
        $rank     = ['not_started' => 0, 'processing' => 1, 'ready' => 2, 'completed' => 3][$ful] ?? 0;

        $steps   = [];
        $steps[] = ['label' => 'Pesanan dibuat', 'note' => '', 'time' => $order['date'] ?? null, 'state' => 'done', 'icon' => 'receipt'];

        // Pesanan tidak berlanjut
        if ($status === 'cancelled' || $status === 'payment_rejected') {
            $steps[] = [
                'label' => $status === 'cancelled' ? 'Pesanan dibatalkan' : 'Pembayaran gagal',
                'note'  => $status === 'cancelled' ? 'Dibatalkan atau melewati batas waktu pembayaran.' : 'Pembayaran tidak berhasil.',
                'time'  => null, 'state' => 'bad', 'icon' => 'x',
            ];
            return $steps;
        }

        $paid = $status === 'paid';
        $steps[] = [
            'label' => $paid ? 'Pembayaran diterima' : ($status === 'waiting_verification' ? 'Pembayaran sedang diperiksa' : 'Menunggu pembayaran'),
            'note'  => $paid ? ($rank === 0 ? 'Pesananmu sudah masuk antrean pembuatan.' : '') : 'Selesaikan pembayaran agar pesanan diproses.',
            'time'  => $paid ? ($order['paid_at'] ?? null) : null,
            'state' => $paid ? ($rank === 0 ? 'current' : 'done') : 'current',
            'icon'  => 'wallet',
        ];

        $readyLabel = $delivery ? 'Sedang diantar' : ($pickup ? 'Siap diambil di toko' : 'Siap diambil/dikirim');
        $readyNote  = $delivery ? 'Kue sedang dalam perjalanan ke alamatmu.' : ($pickup ? 'Kuemu sudah siap, silakan ambil di toko.' : 'Kuemu sudah siap.');
        $later = [
            1 => ['label' => 'Kue sedang dibuat', 'note' => 'Kuemu sedang kami siapkan.', 'col' => 'processing_at', 'icon' => 'cake'],
            2 => ['label' => $readyLabel, 'note' => $readyNote, 'col' => 'ready_at', 'icon' => $delivery ? 'truck' : 'store'],
            3 => ['label' => 'Selesai', 'note' => 'Terima kasih sudah memesan di Bian’s Cake.', 'col' => 'completed_at', 'icon' => 'check-circle'],
        ];
        foreach ($later as $n => $s) {
            // Langkah terakhir yang sudah dicapai = status saat ini (disorot); Selesai langsung hijau.
            if (!$paid || $rank < $n) {
                $state = 'todo';
            } elseif ($rank === $n && $n < 3) {
                $state = 'current';
            } else {
                $state = 'done';
            }
            $steps[] = [
                'label' => $s['label'],
                'note'  => $rank === $n && $paid ? $s['note'] : '',
                'time'  => $state === 'todo' ? null : ($order[$s['col']] ?? null),
                'state' => $state,
                'icon'  => $s['icon'],
            ];
        }

        return $steps;
    }
}

if (!function_exists('order_timeline_render')) {
    function order_timeline_render(array $steps, string $class = ''): void
    {
        ?>
        <ol class="track<?= $class !== '' ? ' ' . e($class) : '' ?>">
<?php foreach ($steps as $s): ?>
            <li class="track__step is-<?= e($s['state']) ?>"<?= $s['state'] === 'current' ? ' aria-current="step"' : '' ?>>
                <span class="track__dot"><?= icon($s['state'] === 'done' ? 'check' : $s['icon'], 'ico--sm') ?></span>
                <div class="track__body">
                    <p class="track__label"><?= e($s['label']) ?></p>
<?php $time = order_time_text($s['time']); if ($time !== ''): ?>
                    <p class="track__time"><?= e($time) ?></p>
<?php endif; ?>
<?php if ($s['note'] !== ''): ?>
                    <p class="track__note"><?= e($s['note']) ?></p>
<?php endif; ?>
                </div>
            </li>
<?php endforeach; ?>
        </ol>
<?php
    }
}
