<?php
/**
 * Data dan aturan CHECKOUT (tanggal, pengiriman) dan pembuatan pesanan.
 * Semua aturan divalidasi di SERVER; nilai dari browser tidak pernah dipercaya
 * (harga dan produk selalu dibaca ulang dari database).
 *
 * Tersimpan sementara di session ($_SESSION['checkout_draft']) sampai pesanan dibuat:
 *   ['date' => 'YYYY-MM-DD'|null, 'method' => 'pickup'|'delivery', 'name', 'phone',
 *    'district', 'village', 'rt', 'rw', 'address', 'note',
 *    'messages' => [product_id => tulisan di kue]]
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/shipping.php';
require_once __DIR__ . '/stock.php';

const CO_TIMEZONE      = 'Asia/Jakarta';
const CO_DATE_OPTIONS  = [3, 7];          // pilihan: 3 atau 7 hari dari tanggal pesan
const CO_MAX_PENDING   = 5;               // batas pesanan "menunggu pembayaran" per pelanggan per jam
const CO_MESSAGE_MAX   = 60;              // tulisan di kue (karakter)
const CO_NOTE_MAX      = 255;             // catatan pesanan (karakter)

/** Kolom yang harus ada agar pemesanan bisa diproses (database/update_database.sql). */
const CO_REQUIRED_COLUMNS = [
    'orders'         => ['shipping_fee', 'delivery_method', 'scheduled_date', 'recipient_name', 'contact_phone', 'delivery_district',
                         'delivery_village', 'delivery_rt', 'delivery_rw', 'delivery_address', 'order_note'],
    'shipping_rates' => ['district', 'fee', 'is_active'],
    'order_details'  => ['cake_message'],
    'payments'       => ['gateway_order_id', 'snap_token', 'payment_type', 'gateway_status'],
];

/** Kecamatan di Kabupaten Indramayu (31). Pengantaran hanya ke kecamatan berikut. */
const CO_DISTRICTS = [
    'Anjatan', 'Arahan', 'Balongan', 'Bangodua', 'Bongas', 'Cantigi', 'Cikedung',
    'Gabuswetan', 'Gantar', 'Haurgeulis', 'Indramayu', 'Jatibarang', 'Juntinyuat',
    'Kandanghaur', 'Karangampel', 'Kedokan Bunder', 'Kertasemaya', 'Krangkeng', 'Kroya',
    'Lelea', 'Lohbener', 'Losarang', 'Pasekan', 'Patrol', 'Sindang', 'Sliyeg',
    'Sukagumiwang', 'Sukra', 'Terisi', 'Tukdana', 'Widasari',
];

const CO_DAY_NAMES   = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const CO_MONTH_NAMES = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
                        'Agustus', 'September', 'Oktober', 'November', 'Desember'];

function co_today(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone(CO_TIMEZONE));
}

/** "Sabtu, 14 November 2026" dari 'YYYY-MM-DD'. */
function co_format_date(?string $ymd): string
{
    $d = $ymd !== null ? DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone(CO_TIMEZONE)) : false;
    if (!$d) {
        return '-';
    }
    return CO_DAY_NAMES[(int) $d->format('w')] . ', ' . (int) $d->format('j') . ' '
         . CO_MONTH_NAMES[(int) $d->format('n')] . ' ' . $d->format('Y');
}

/** Pilihan tanggal yang berlaku HARI INI: [ 'YYYY-MM-DD' => jumlah hari ]. */
function co_date_choices(): array
{
    $today  = co_today();
    $choices = [];
    foreach (CO_DATE_OPTIONS as $days) {
        $choices[$today->modify('+' . $days . ' days')->format('Y-m-d')] = $days;
    }
    return $choices;
}

/** Penyimpanan draft di session. */
function co_draft(): array
{
    $d = $_SESSION['checkout_draft'] ?? [];
    return is_array($d) ? $d : [];
}

function co_draft_set(array $changes): void
{
    $_SESSION['checkout_draft'] = array_merge(co_draft(), $changes);
}

function co_draft_clear(): void
{
    unset($_SESSION['checkout_draft']);
}

/** Tanggal pada draft yang MASIH berlaku (salah satu pilihan hari ini), atau null. */
function co_draft_date(): ?string
{
    $date = co_draft()['date'] ?? null;
    return (is_string($date) && isset(co_date_choices()[$date])) ? $date : null;
}

/** Nomor HP Indonesia: buang spasi/strip/titik/+; hasil 08xxxxxxxxxx atau '' jika tidak valid. */
function co_clean_phone($raw): string
{
    $p = preg_replace('/[\s\-\.\(\)]/', '', (string) $raw);
    if (strpos($p, '+62') === 0) {
        $p = '0' . substr($p, 3);
    } elseif (strpos($p, '62') === 0) {
        $p = '0' . substr($p, 2);
    }
    return preg_match('/^08\d{8,12}$/', $p) === 1 ? $p : '';
}

/** Rapikan teks bebas: buang karakter kontrol, rapatkan spasi. */
function co_clean_text($raw, int $max): string
{
    $s = preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string) $raw);
    $s = trim(preg_replace('/\s+/u', ' ', (string) $s));
    return mb_substr($s, 0, $max);
}

/**
 * Validasi pilihan pengiriman dari form. Mengembalikan [data bersih, error per kolom].
 * $rates (shipping_rates()): bila diberikan, kecamatan yang belum dilayani ditolak.
 * @return array{0: array, 1: array<string,string>}
 */
function co_validate_delivery(array $post, ?array $rates = null): array
{
    $errors = [];
    $method = (string) ($post['method'] ?? '');
    if (!in_array($method, ['pickup', 'delivery'], true)) {
        $errors['method'] = 'Pilih salah satu: diantar atau ambil sendiri.';
    }

    $name = co_clean_text($post['name'] ?? '', 100);
    if (mb_strlen($name) < 2) {
        $errors['name'] = $method === 'pickup' ? 'Nama pengambil wajib diisi (minimal 2 huruf).' : 'Nama penerima wajib diisi (minimal 2 huruf).';
    }

    $phone = co_clean_phone($post['phone'] ?? '');
    if ($phone === '') {
        $errors['phone'] = 'Nomor HP tidak valid. Contoh: 081234567890.';
    }

    $clean = ['method' => $method, 'name' => $name, 'phone' => $phone,
              'district' => '', 'village' => '', 'rt' => '', 'rw' => '', 'address' => ''];

    if ($method === 'delivery') {
        $district = (string) ($post['district'] ?? '');
        if (!in_array($district, CO_DISTRICTS, true)) {
            $errors['district'] = 'Pilih kecamatan di Kabupaten Indramayu.';
        } elseif ($rates !== null && shipping_fee($rates, 'delivery', $district) === null) {
            $errors['district'] = 'Maaf, pengantaran ke Kec. ' . $district . ' belum tersedia. Pilih ambil sendiri di toko.';
        } else {
            $clean['district'] = $district;
        }

        $village = co_clean_text($post['village'] ?? '', 100);
        if (mb_strlen($village) < 2 || preg_match('/^[\p{L}\p{N} .,\'\-\/]+$/u', $village) !== 1) {
            $errors['village'] = 'Nama desa wajib diisi (huruf/angka, minimal 2 karakter).';
        } else {
            $clean['village'] = $village;
        }

        $rt = trim((string) ($post['rt'] ?? ''));
        if (preg_match('/^\d{1,3}$/', $rt) !== 1 || (int) $rt < 1) {
            $errors['rt'] = 'RT diisi angka, mis. 03.';
        } else {
            $clean['rt'] = $rt;
        }

        $rw = trim((string) ($post['rw'] ?? ''));
        if (preg_match('/^\d{1,3}$/', $rw) !== 1 || (int) $rw < 1) {
            $errors['rw'] = 'RW diisi angka, mis. 05.';
        } else {
            $clean['rw'] = $rw;
        }

        $address = co_clean_text($post['address'] ?? '', 255);
        if (mb_strlen($address) < 5) {
            $errors['address'] = 'Alamat lengkap / patokan wajib diisi (minimal 5 karakter).';
        } else {
            $clean['address'] = $address;
        }
    }

    // Catatan untuk toko (opsional), mis. "tolong antar sebelum jam 4 sore"
    $rawNote = (string) ($post['note'] ?? '');
    if (mb_strlen(trim($rawNote)) > CO_NOTE_MAX) {
        $errors['note'] = 'Catatan maksimal ' . CO_NOTE_MAX . ' karakter.';
    }
    $clean['note'] = co_clean_text($rawNote, CO_NOTE_MAX);

    return [$clean, $errors];
}

/**
 * Tulisan di kue dari form langkah 1: hanya untuk birthday cake yang ada di pesanan ini.
 * $raw = $_POST['messages'] ([product_id => teks]); $birthdayIds = id birthday cake di pesanan.
 * @return array{0: array<int,string>, 1: string} [tulisan bersih per produk, pesan galat atau '']
 */
function co_clean_messages($raw, array $birthdayIds): array
{
    $clean = [];
    if (!is_array($raw)) {
        return [$clean, ''];
    }
    foreach ($birthdayIds as $id) {
        $text = $raw[$id] ?? ($raw[(string) $id] ?? '');
        if (!is_string($text)) {
            continue;
        }
        if (mb_strlen(trim($text)) > CO_MESSAGE_MAX) {
            return [$clean, 'Tulisan di kue maksimal ' . CO_MESSAGE_MAX . ' karakter.'];
        }
        $text = co_clean_text($text, CO_MESSAGE_MAX);
        if ($text !== '') {
            $clean[(int) $id] = $text;
        }
    }
    return [$clean, ''];
}

/** Tulisan di kue yang tersimpan di draft: [product_id => teks]. */
function co_draft_messages(): array
{
    $m = co_draft()['messages'] ?? [];
    return is_array($m) ? $m : [];
}

/** ID produk birthday cake di baris pesanan (hasil co_order_lines). */
function co_birthday_ids(array $lines): array
{
    $ids = [];
    foreach ($lines as $line) {
        if (($line['category'] ?? '') === 'birthday_cake') {
            $ids[] = (int) $line['id'];
        }
    }
    return $ids;
}

/** Draft pengiriman sudah lengkap & valid? (dipakai untuk membuka langkah 3 dan saat membuat pesanan) */
function co_delivery_ready(?array $rates = null): bool
{
    $d = co_draft();
    if (!isset($d['method'])) {
        return false;
    }
    [, $errors] = co_validate_delivery($d, $rates);
    return $errors === [];
}

/**
 * Baris pesanan LENGKAP dari database (harga, kategori, status terbaru).
 *   $source: ['mode' => 'product', 'product_id' => int, 'qty' => int] atau ['mode' => 'cart']
 *   (mode cart: hanya produk yang dicentang di keranjang)
 * has_unavailable: ada produk nonaktif/stok habis/jumlah melebihi stok; short: daftar "Nama (stok tinggal N)".
 * @return array{lines: array, total: int, needs_date: bool, has_unavailable: bool, short: array, empty: bool}
 */
function co_order_lines(PDO $pdo, array $source): array
{
    $want = [];   // product_id => qty
    if (($source['mode'] ?? '') === 'product') {
        $id  = (int) ($source['product_id'] ?? 0);
        $qty = max(1, min(99, (int) ($source['qty'] ?? 1)));
        if ($id >= 1) {
            $want[$id] = $qty;
        }
    } else {
        require_once __DIR__ . '/cart.php';
        $want = cart_selected_items();
    }

    $result = ['lines' => [], 'total' => 0, 'needs_date' => false, 'has_unavailable' => false, 'short' => [], 'empty' => $want === []];
    if (!$want) {
        return $result;
    }

    $ids  = array_keys($want);
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare('SELECT id, name, category, price, image, status' . stock_select($pdo) . ' FROM products WHERE id IN (' . $in . ')');
    $stmt->execute($ids);
    $byId = [];
    foreach ($stmt->fetchAll() as $row) {
        $byId[(int) $row['id']] = $row;
    }

    foreach ($want as $id => $qty) {
        if (!isset($byId[$id])) {
            $result['has_unavailable'] = true;
            continue;
        }
        $p         = $byId[$id];
        $available = stock_can_buy($p);
        $stock     = stock_of($p);
        if (!$available) {
            $result['has_unavailable'] = true;
        } elseif ($stock !== null && (int) $qty > $stock) {
            $result['has_unavailable'] = true;   // jumlah melebihi stok tersisa
            $result['short'][] = $p['name'] . ' (stok tinggal ' . $stock . ')';
        }
        $unit = (int) round((float) $p['price']);       // harga produk berupa rupiah utuh
        $result['lines'][] = [
            'id' => $id, 'name' => (string) $p['name'], 'category' => (string) $p['category'],
            'image' => (string) $p['image'], 'qty' => (int) $qty, 'unit' => $unit,
            'subtotal' => $unit * (int) $qty, 'available' => $available, 'stock' => $stock,
        ];
        if ($available) {
            $result['total'] += $unit * (int) $qty;
            if ($p['category'] === 'birthday_cake') {
                $result['needs_date'] = true;
            }
        }
    }
    $result['empty'] = $result['lines'] === [];

    return $result;
}

/**
 * Apakah kolom-kolom checkout/Midtrans sudah ada di database?
 * Butuh database/update_database.sql (database lama) atau bians_cake.sql terbaru (instalasi baru).
 */
function co_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    try {
        $ready = db_columns_exist($pdo, CO_REQUIRED_COLUMNS);
    } catch (PDOException $e) {
        error_log('Cek skema checkout gagal: ' . $e->getMessage());
        $ready = false;
    }
    return $ready;
}

/** Lokasi toko (statis) dari config/contact.php + tautan Google Maps. */
function co_store_location(): array
{
    $file    = __DIR__ . '/../config/contact.php';
    $contact = is_file($file) ? (array) require $file : [];
    $address = trim((string) ($contact['address'] ?? ''));
    return [
        'address' => $address,
        'phone'   => trim((string) ($contact['phone'] ?? '')),
        'map_url' => $address !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address) : '',
    ];
}
