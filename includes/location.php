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
 *
 *   store_mascot_svg() -> maskot cupcake tersenyum (SVG dekoratif) untuk tampilan "toko kue"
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

if (!function_exists('store_mascot_svg')) {
    /** Maskot cupcake tersenyum (dekoratif, aria-hidden). Bergoyang pelan lewat CSS .mascot. */
    function store_mascot_svg(string $class = ''): string
    {
        return '<svg class="mascot' . ($class !== '' ? ' ' . $class : '') . '" viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
            // krim: bayangan pink tua lalu krim terang di atasnya
            . '<g fill="#F3B8CA"><circle cx="19" cy="36" r="8.5"/><circle cx="45" cy="36" r="8.5"/><circle cx="32" cy="29" r="12.5"/><rect x="10.5" y="33" width="43" height="8" rx="4"/></g>'
            . '<g fill="#FFF3F6"><circle cx="19" cy="34" r="8"/><circle cx="45" cy="34" r="8"/><circle cx="32" cy="27" r="12"/><rect x="11" y="31" width="42" height="7.5" rx="3.75"/></g>'
            // taburan sprinkles
            . '<g fill="none" stroke-width="2.2" stroke-linecap="round"><path d="M24 29l2-1.4" stroke="#B0275C"/><path d="M37 22.5l2 1" stroke="#5FB487"/><path d="M41.5 31l1.4 1.5" stroke="#EDBE45"/><path d="M30 32.5l-.9 1.8" stroke="#6F93D8"/><path d="M17.5 33l1.9.7" stroke="#EDBE45"/></g>'
            // ceri
            . '<path d="M32 9c.4-2.6 1.8-4.6 4.4-5.8" fill="none" stroke="#2F7A4F" stroke-width="2" stroke-linecap="round"/>'
            . '<circle cx="32" cy="12.5" r="5" fill="#B0275C"/><circle cx="30.4" cy="11" r="1.3" fill="#fff" opacity=".75"/>'
            // cup
            . '<path d="M12.5 39.5h39l-4.3 18.6a3 3 0 0 1-2.9 2.4H19.7a3 3 0 0 1-2.9-2.4Z" fill="#FFE8A3"/>'
            . '<path d="M19 42l1.6 15.5M45 42l-1.6 15.5" stroke="#F0CC6A" stroke-width="2" stroke-linecap="round"/>'
            // wajah
            . '<circle cx="26.5" cy="47" r="2.1" fill="#3A2224"/><circle cx="37.5" cy="47" r="2.1" fill="#3A2224"/>'
            . '<circle cx="27.2" cy="46.3" r=".7" fill="#fff"/><circle cx="38.2" cy="46.3" r=".7" fill="#fff"/>'
            . '<path d="M29.4 50.4q2.6 2.6 5.2 0" fill="none" stroke="#3A2224" stroke-width="1.8" stroke-linecap="round"/>'
            . '<ellipse cx="22.6" cy="51" rx="2.6" ry="1.6" fill="#F49AB5"/><ellipse cx="41.4" cy="51" rx="2.6" ry="1.6" fill="#F49AB5"/>'
            . '</svg>';
    }
}
