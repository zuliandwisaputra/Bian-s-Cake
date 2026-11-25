<?php
/**
 * KODE ACAK PRODUK untuk alamat (URL) halaman pembeli.
 *
 * Masalah alamat lama:  product_detail.php?id=2
 *   ID produk adalah angka URUT (1, 2, 3, ...). Siapa pun bisa mengganti angkanya
 *   lalu membuka produk lain satu per satu, termasuk produk yang sudah disembunyikan
 *   dari katalog. Celah ini disebut IDOR / enumerasi ID (ID mudah ditebak).
 *
 * Solusinya: setiap produk punya KODE ACAK 8 karakter (kolom products.code).
 *   product_detail.php?kue=hello-kitty-pinky-k7q2xm9a
 *                          \______ nama ______/ \kode /
 *   - Kode adalah kuncinya. Nama di depannya hanya agar alamat mudah dibaca.
 *   - Kode dibuat dengan random_int() (acak yang aman untuk keamanan), dari 31 huruf/angka.
 *     Ada 31^8 = ±852 miliar kemungkinan, jadi menebak kode produk lain praktis mustahil.
 *   - Kode salah atau angka ID lama  -> "Produk tidak ditemukan".
 *   - Kode benar tetapi nama diubah   -> diarahkan ke alamat yang benar (nama boleh berubah,
 *     misalnya setelah admin mengganti nama produk, link lama tetap jalan).
 *   - ID angka tetap dipakai DI DALAM server dan database (relasi tabel, keranjang),
 *     tetapi tidak lagi ditampilkan di alamat.
 *
 * Kode diisi otomatis: produk baru (Admin -> Tambah Produk) dan produk lama yang belum
 * punya kode diberi kode saat halaman toko dibuka.
 *
 * Bila database belum diperbarui (kolom code belum ada), website tetap berjalan dengan
 * cara lama (ID angka) sampai database/update_database.sql dijalankan.
 */

require_once __DIR__ . '/helpers.php';

const PRODUCT_CODE_LENGTH = 8;
// Tanpa 0/o, 1/l/i agar kode tidak tertukar saat dibaca atau diketik.
const PRODUCT_CODE_CHARS  = 'abcdefghjkmnpqrstuvwxyz23456789';

if (!function_exists('product_code_ready')) {
    /**
     * Kolom products.code sudah ada? Sekali per request; produk yang belum punya kode
     * langsung diberi kode.
     */
    function product_code_ready(PDO $pdo): bool
    {
        static $ready = null;
        if ($ready === null) {
            try {
                $ready = db_columns_exist($pdo, ['products' => ['code']]);
                if ($ready) {
                    product_codes_fill($pdo);
                }
            } catch (PDOException $e) {
                error_log('Gagal memeriksa kode produk: ' . $e->getMessage());
                $ready = false;
            }
        }

        return $ready;
    }
}

if (!function_exists('product_code_select')) {
    /** Potongan SELECT: ", code" atau ", NULL AS code" bila kolom belum ada. */
    function product_code_select(PDO $pdo, string $alias = ''): string
    {
        $col = ($alias !== '' ? $alias . '.' : '') . 'code';
        return product_code_ready($pdo) ? ', ' . $col . ' AS code' : ', NULL AS code';
    }
}

if (!function_exists('product_code_new')) {
    /** Kode acak baru, mis. "k7q2xm9a". */
    function product_code_new(): string
    {
        $chars = PRODUCT_CODE_CHARS;
        $max   = strlen($chars) - 1;
        $code  = '';
        for ($i = 0; $i < PRODUCT_CODE_LENGTH; $i++) {
            $code .= $chars[random_int(0, $max)];
        }
        return $code;
    }
}

if (!function_exists('product_code_assign')) {
    /** Beri kode acak untuk satu produk yang belum punya kode. Kode kembar dicoba ulang. */
    function product_code_assign(PDO $pdo, int $productId): void
    {
        $stmt = $pdo->prepare('UPDATE products SET code = :c WHERE id = :id AND (code IS NULL OR code = \'\')');
        for ($try = 0; $try < 5; $try++) {
            try {
                $stmt->execute(['c' => product_code_new(), 'id' => $productId]);
                return;
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {   // 23000 = kode sudah dipakai produk lain
                    throw $e;
                }
            }
        }
    }
}

if (!function_exists('product_codes_fill')) {
    /** Produk yang belum punya kode (produk lama / ditambah langsung lewat database) diberi kode. */
    function product_codes_fill(PDO $pdo): void
    {
        $ids = $pdo->query("SELECT id FROM products WHERE code IS NULL OR code = '' LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            product_code_assign($pdo, (int) $id);
        }
    }
}

if (!function_exists('product_slug')) {
    /** Nama produk untuk alamat: "Hello Kitty Pinky" -> "hello-kitty-pinky". */
    function product_slug(string $name): string
    {
        $slug = strtolower($name);
        $slug = preg_replace("/['\x{2019}`]+/u", '', $slug);   // "bian's" -> "bians"
        $slug = preg_replace('/[^a-z0-9]+/', '-', (string) $slug);
        $slug = trim(substr(trim((string) $slug, '-'), 0, 60), '-');
        return $slug;
    }
}

if (!function_exists('product_key')) {
    /**
     * Penanda produk di alamat: "hello-kitty-pinky-k7q2xm9a".
     * Database lama (belum ada kolom code): ID angka seperti sebelumnya.
     */
    function product_key(array $product): string
    {
        $code = (string) ($product['code'] ?? '');
        if ($code === '') {
            return (string) (int) ($product['id'] ?? 0);
        }
        $slug = product_slug((string) ($product['name'] ?? ''));
        return $slug !== '' ? $slug . '-' . $code : $code;
    }
}

if (!function_exists('product_url')) {
    /**
     * Alamat halaman produk (relatif terhadap folder customer/), belum di-escape HTML.
     *   product_url($p)                                  -> product_detail.php?kue=...
     *   product_url($p, 'checkout.php', ['qty' => 2])    -> checkout.php?kue=...&qty=2
     */
    function product_url(array $product, string $page = 'product_detail.php', array $extra = []): string
    {
        return $page . '?' . http_build_query(['kue' => product_key($product)] + $extra);
    }
}

if (!function_exists('product_code_from_key')) {
    /** Ambil kode dari penanda alamat ("hello-kitty-pinky-k7q2xm9a" -> "k7q2xm9a"), atau null. */
    function product_code_from_key(string $key): ?string
    {
        return preg_match('/(?:^|-)([a-z0-9]{' . PRODUCT_CODE_LENGTH . '})$/', $key, $m) === 1 ? $m[1] : null;
    }
}

if (!function_exists('product_find')) {
    /**
     * Cari produk dari penanda di alamat (?kue=...). Mengembalikan baris produk atau null.
     *   $columns: kolom yang diambil, mis. 'id, name, price'. Kolom code ditambahkan otomatis.
     * Hanya KODE yang dicocokkan; ID angka tidak diterima (kecuali database lama).
     */
    function product_find(PDO $pdo, $key, string $columns): ?array
    {
        if (!is_string($key) || $key === '' || strlen($key) > 100) {
            return null;
        }

        if (product_code_ready($pdo)) {
            $code = product_code_from_key(strtolower($key));
            if ($code === null) {
                return null;
            }
            $stmt = $pdo->prepare('SELECT ' . $columns . product_code_select($pdo) . ' FROM products WHERE code = :code LIMIT 1');
            $stmt->execute(['code' => $code]);
        } else {
            // Database lama: tetap memakai ID angka sampai update_database.sql dijalankan
            if (!ctype_digit($key) || (int) $key < 1) {
                return null;
            }
            $stmt = $pdo->prepare('SELECT ' . $columns . ', NULL AS code FROM products WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => (int) $key]);
        }

        $row = $stmt->fetch();
        return $row ?: null;
    }
}
