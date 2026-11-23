<?php
/**
 * Lokasi toko Bian's Cake dari config/contact.php (address, maps_query, maps_url, hours).
 * Dipakai halaman Kontak (bagian "Lokasi toko"), beranda ("Mampir ke toko kami"), footer,
 * dan lokasi ambil di toko saat pemesanan (co_store_location di includes/checkout_data.php).
 *
 *   store_location() -> [
 *     address         alamat toko (teks)
 *     phone           telepon toko
 *     maps_url        tautan "Buka di Google Maps"
 *     directions_url  tautan "Petunjuk arah" (rute dari lokasi pembeli)
 *     embed_url       alamat peta untuk <iframe> (Google Maps tanpa API key)
 *     hours           [['days' => ..., 'time' => ...], ...] (kosong = tidak ditampilkan)
 *   ]
 */

if (!function_exists('store_location')) {
    function store_location(): array
    {
        static $loc = null;
        if ($loc !== null) {
            return $loc;
        }

        $file    = __DIR__ . '/../config/contact.php';
        $contact = is_file($file) ? include $file : [];
        $contact = is_array($contact) ? $contact : [];

        $address = trim((string) ($contact['address'] ?? ''));
        $query   = trim((string) ($contact['maps_query'] ?? ''));
        $query   = $query !== '' ? $query : $address;
        $q       = rawurlencode($query);

        $mapsUrl = trim((string) ($contact['maps_url'] ?? ''));
        if (preg_match('#^https://#i', $mapsUrl) !== 1) {
            $mapsUrl = $query !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . $q : '';
        }

        $hours = [];
        foreach ((array) ($contact['hours'] ?? []) as $row) {
            $days = is_array($row) ? trim((string) ($row['days'] ?? '')) : '';
            $time = is_array($row) ? trim((string) ($row['time'] ?? '')) : '';
            if ($days !== '' && $time !== '') {
                $hours[] = ['days' => $days, 'time' => $time];
            }
        }

        return $loc = [
            'address'        => $address,
            'phone'          => trim((string) ($contact['phone'] ?? '')),
            'maps_url'       => $mapsUrl,
            'directions_url' => $query !== '' ? 'https://www.google.com/maps/dir/?api=1&destination=' . $q : '',
            'embed_url'      => $query !== '' ? 'https://www.google.com/maps?q=' . $q . '&z=16&hl=id&output=embed' : '',
            'hours'          => $hours,
        ];
    }
}
