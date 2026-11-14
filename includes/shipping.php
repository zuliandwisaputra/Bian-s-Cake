<?php
/**
 * Ongkos kirim per kecamatan (tabel shipping_rates, diatur di admin/shipping.php).
 *
 *   $rates = shipping_rates($pdo);                       // [kecamatan => ['fee' => int, 'active' => bool]]
 *   $fee   = shipping_fee($rates, 'delivery', 'Sindang'); // int rupiah, atau null bila belum melayani
 *
 * Ongkir SELALU dihitung ulang di server dari tabel ini (tidak pernah dari browser),
 * disimpan di orders.shipping_fee, dan sudah termasuk di orders.total.
 */

const SHIPPING_FEE_MAX = 1000000;   // batas wajar tarif per kecamatan (Rp)

if (!function_exists('shipping_rates')) {
    /** Semua tarif. Kosong bila tabel belum ada / gagal dibaca (pengantaran dianggap belum tersedia). */
    function shipping_rates(PDO $pdo): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [];
        try {
            foreach ($pdo->query('SELECT district, fee, is_active FROM shipping_rates') as $row) {
                $cache[(string) $row['district']] = ['fee' => (int) round((float) $row['fee']), 'active' => (int) $row['is_active'] === 1];
            }
        } catch (PDOException $e) {
            error_log('Gagal membaca tarif ongkir: ' . $e->getMessage());
        }

        return $cache;
    }
}

if (!function_exists('shipping_fee')) {
    /** Ongkir untuk satu pesanan: 0 bila ambil sendiri, null bila kecamatan belum dilayani. */
    function shipping_fee(array $rates, string $method, string $district): ?int
    {
        if ($method !== 'delivery') {
            return 0;
        }
        $rate = $rates[$district] ?? null;

        return ($rate && $rate['active']) ? $rate['fee'] : null;
    }
}

if (!function_exists('shipping_fee_text')) {
    /** "Rp. 15.000" atau "Gratis". */
    function shipping_fee_text(int $fee): string
    {
        return $fee > 0 ? rupiah($fee) : 'Gratis';
    }
}
