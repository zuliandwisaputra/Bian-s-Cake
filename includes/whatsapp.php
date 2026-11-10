<?php
/**
 * Fungsi bantu WhatsApp (khusus PERTANYAAN tentang produk/website).
 * Nomor diatur di config/whatsapp.php.
 */

if (!function_exists('whatsapp_number')) {
    /**
     * Nomor WhatsApp format internasional tanpa "+", mis. "6281211841382".
     * Mengembalikan string kosong jika belum diatur atau tidak valid.
     */
    function whatsapp_number(): string
    {
        static $number = null;
        if ($number !== null) {
            return $number;
        }
        $number = '';

        $file   = __DIR__ . '/../config/whatsapp.php';
        $config = is_file($file) ? include $file : [];
        $raw    = is_array($config) ? (string) ($config['number'] ?? '') : '';
        $digits = (string) preg_replace('/\D+/', '', $raw);

        if ($digits === '') {
            return $number;
        }
        if (strpos($digits, '0') === 0) {
            $digits = '62' . substr($digits, 1);        // 0812... -> 62812...
        } elseif (strpos($digits, '62') !== 0) {
            $digits = '62' . $digits;                   // 812... -> 62812...
        }
        if (preg_match('/^62[0-9]{8,13}$/', $digits) === 1) {
            $number = $digits;
        }

        return $number;
    }
}

if (!function_exists('whatsapp_url')) {
    /** Tautan wa.me dengan pesan awal (sudah di-encode). Kosong jika nomor belum valid. */
    function whatsapp_url(string $message = ''): string
    {
        $number = whatsapp_number();
        if ($number === '') {
            return '';
        }

        return 'https://wa.me/' . $number . ($message !== '' ? '?text=' . rawurlencode($message) : '');
    }
}

if (!function_exists('whatsapp_display')) {
    /** Nomor untuk ditampilkan, mis. "0812-1184-1382". */
    function whatsapp_display(): string
    {
        $number = whatsapp_number();
        if ($number === '') {
            return '';
        }

        return implode('-', str_split('0' . substr($number, 2), 4));
    }
}