<?php
/**
 * Kabari pembeli lewat WhatsApp dari detail pesanan admin.
 * Admin menekan tombol -> WhatsApp terbuka dengan pesan yang sudah terisi sesuai status pesanan;
 * admin masih bisa mengubah pesannya sebelum menekan kirim. Tidak ada pesan yang terkirim otomatis.
 *
 *   $url = order_whatsapp_url($order, $items, $baseUrl);   // '' bila nomor HP pembeli tidak valid
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/checkout_data.php';   // co_format_date()

if (!function_exists('order_public_url')) {
    /**
     * Alamat lengkap halaman lacak pesanan untuk pembeli, atau '' bila website masih di komputer sendiri
     * (localhost tidak bisa dibuka dari HP pembeli, jadi tautannya tidak disertakan).
     */
    function order_public_url(int $orderId, string $baseUrl): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || preg_match('/^(localhost|127\.|192\.168\.|10\.|\[::1\])/i', $host) === 1) {
            return '';
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $base  = implode('/', array_map('rawurlencode', explode('/', $baseUrl)));

        return ($https ? 'https://' : 'http://') . $host . $base . '/customer/payment.php?order=' . $orderId;
    }
}

if (!function_exists('order_whatsapp_message')) {
    /** Isi pesan WhatsApp sesuai status pesanan saat ini. */
    function order_whatsapp_message(array $order, array $items, string $trackUrl = ''): string
    {
        $name     = trim((string) ($order['recipient_name'] ?? '')) ?: trim((string) ($order['customer'] ?? ''));
        $method   = (string) ($order['delivery_method'] ?? '');
        $status   = (string) ($order['status'] ?? '');
        $ful      = (string) ($order['fulfillment_status'] ?? 'not_started');
        $contact  = is_file(__DIR__ . '/../config/contact.php') ? (array) include __DIR__ . '/../config/contact.php' : [];
        $shopAddr = trim((string) ($contact['address'] ?? ''));

        if ($status === 'paid') {
            switch ($ful) {
                case 'processing':
                    $news = 'Kuemu sedang kami buat.';
                    break;
                case 'ready':
                    if ($method === 'delivery') {
                        $addr = delivery_address_text($order['delivery_address'] ?? '', $order['delivery_rt'] ?? '', $order['delivery_rw'] ?? '',
                                                      $order['delivery_village'] ?? '', $order['delivery_district'] ?? '');
                        $news = 'Kuemu sudah jadi dan sedang dalam perjalanan ke alamatmu' . ($addr !== '' ? ': ' . $addr : '') . '.';
                    } elseif ($method === 'pickup') {
                        $news = 'Kuemu sudah siap. Silakan ambil di toko' . ($shopAddr !== '' ? ' (' . $shopAddr . ')' : '') . '.';
                    } else {
                        $news = 'Kuemu sudah siap.';
                    }
                    break;
                case 'completed':
                    $news = 'Pesananmu sudah selesai. Terima kasih sudah memesan, semoga suka dengan kuenya!';
                    break;
                default:
                    $news = 'Pembayaranmu sudah kami terima. Pesananmu masuk antrean pembuatan.';
            }
        } else {
            $news = [
                'pending_payment'      => 'Pesananmu sudah kami terima, tetapi pembayarannya belum selesai. Silakan selesaikan pembayaran lewat menu Pesanan Saya di website agar pesanan bisa kami proses.',
                'waiting_verification' => 'Pembayaranmu sedang kami periksa. Kami kabari lagi setelah selesai.',
                'payment_rejected'     => 'Pembayaran pesananmu tidak berhasil. Silakan buat pesanan baru lewat website jika masih ingin memesan.',
                'cancelled'            => 'Pesananmu dibatalkan karena pembayaran tidak diselesaikan atau melewati batas waktu. Silakan pesan ulang lewat website jika masih berminat.',
            ][$status] ?? 'Berikut kabar pesananmu.';
        }

        $lines = ['Halo' . ($name !== '' ? ' Kak ' . $name : '') . ', ini Bian’s Cake.', '', $news, '', 'Pesanan #' . (int) ($order['id'] ?? 0)];
        foreach ($items as $item) {
            $line = '- ' . ($item['name'] ?? 'Produk') . ' x' . (int) ($item['quantity'] ?? 0);
            if (!empty($item['cake_message'])) {
                $line .= ' (tulisan: "' . $item['cake_message'] . '")';
            }
            $lines[] = $line;
        }
        $ship = (int) round((float) ($order['shipping_fee'] ?? 0));
        if ($ship > 0) {
            $lines[] = 'Ongkir: ' . rupiah($ship);
        }
        $lines[] = 'Total: ' . rupiah($order['total'] ?? 0);
        if (!empty($order['scheduled_date']) && !in_array($status, ['cancelled', 'payment_rejected'], true)) {
            $lines[] = ($method === 'delivery' ? 'Diantar' : 'Diambil') . ': ' . co_format_date(substr((string) $order['scheduled_date'], 0, 10));
        }
        if ($trackUrl !== '') {
            $lines[] = '';
            $lines[] = 'Lacak pesanan: ' . $trackUrl;
        }
        $lines[] = '';
        $lines[] = 'Terima kasih.';

        return implode("\n", $lines);
    }
}

if (!function_exists('order_whatsapp_url')) {
    /** Tautan wa.me ke nomor HP pembeli dengan pesan status terisi; '' bila nomor tidak ada/tidak valid. */
    function order_whatsapp_url(array $order, array $items, string $baseUrl): string
    {
        $phone = (string) ($order['contact_phone'] ?? '');
        if ($phone === '') {
            return '';
        }

        return whatsapp_url_to($phone, order_whatsapp_message($order, $items, order_public_url((int) $order['id'], $baseUrl)));
    }
}
