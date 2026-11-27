<?php
/**
 * Fungsi bantu umum untuk halaman customer.
 * Di-include oleh includes/header.php dan includes/navbar.php.
 */

/**
 * FOTO BANNER (assets/images/<nama ini>). Ganti fotonya cukup di sini saja: dipakai di
 * beranda (customer/index.php) dan halaman Masuk/Daftar/Lupa password (includes/auth_layout.php).
 */
if (!defined('HERO_IMAGE')) {
    define('HERO_IMAGE', 'banner/hero-baru-home.png');
}

if (!function_exists('e')) {
    /** Escape teks sebelum dicetak ke HTML. */
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('rupiah')) {
    /** Format angka menjadi "Rp. 300.000". */
    function rupiah($amount): string
    {
        return 'Rp. ' . number_format((float) $amount, 0, ',', '.');
    }
}

if (!function_exists('asset_image')) {
    /**
     * URL file gambar di assets/images/<relatif>, atau string kosong jika
     * file-nya belum ada. Dengan begini halaman tidak menampilkan gambar rusak
     * sebelum foto asli diletakkan di folder yang benar.
     *
     * Contoh: asset_image('products/pink-cutie.jpg')
     *
     * Di belakang alamat ditambah ?v=<waktu file diubah>. Jadi bila foto diganti dengan
     * nama file yang SAMA, browser langsung memuat foto baru (tidak memakai simpanan lama).
     */
    function asset_image(string $relative): string
    {
        global $baseUrl;

        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if ($relative === '' || strpos($relative, '..') !== false) {
            return '';
        }

        if (!is_file(dirname(__DIR__) . '/assets/images/' . $relative)) {
            return '';
        }

        $encoded = implode('/', array_map('rawurlencode', explode('/', $relative)));

        $version = (int) @filemtime(dirname(__DIR__) . '/assets/images/' . $relative);

        return e(($baseUrl ?? '') . '/assets/images/' . $encoded . '?v=' . $version);
    }
}

if (!function_exists('delivery_address_text')) {
    /**
     * Alamat pengiriman satu baris, mis.
     * "Jl. Raya No. 1, RT 03/RW 05, Desa Balongan, Kec. Balongan, Kab. Indramayu".
     * RW boleh kosong (pesanan lama sebelum kolom RW ada).
     */
    function delivery_address_text($address, $rt, $rw, $village, $district): string
    {
        $rt = trim((string) $rt);
        $rw = trim((string) $rw);
        $rtRw = $rt !== '' ? 'RT ' . $rt . ($rw !== '' ? '/RW ' . $rw : '') : ($rw !== '' ? 'RW ' . $rw : '');

        $parts = array_filter([
            trim((string) $address),
            $rtRw,
            trim((string) $village) !== '' ? 'Desa ' . trim((string) $village) : '',
            trim((string) $district) !== '' ? 'Kec. ' . trim((string) $district) : '',
            'Kab. Indramayu',
        ], static fn($v): bool => $v !== '');

        return implode(', ', $parts);
    }
}

if (!function_exists('db_columns_exist')) {
    /**
     * Apakah SEMUA kolom ini ada di database aktif?  $columns = ['tabel' => ['kolom', ...], ...]
     * Nama tabel/kolom berasal dari konstanta di kode (bukan input pengguna).
     */
    function db_columns_exist(PDO $pdo, array $columns): bool
    {
        $total  = 0;
        $params = [];
        $parts  = [];
        foreach ($columns as $table => $cols) {
            $parts[]  = '(TABLE_NAME = ? AND COLUMN_NAME IN (' . implode(',', array_fill(0, count($cols), '?')) . '))';
            $params[] = $table;
            foreach ($cols as $col) {
                $params[] = $col;
            }
            $total += count($cols);
        }
        if ($total === 0) {
            return true;
        }
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND (' . implode(' OR ', $parts) . ')'
        );
        $stmt->execute($params);

        return (int) $stmt->fetchColumn() === $total;
    }
}

if (!function_exists('orders_has_tracking')) {
    /** Kolom waktu status (paid_at, processing_at, ready_at, completed_at) sudah ada? */
    function orders_has_tracking(PDO $pdo): bool
    {
        static $cached = null;
        if ($cached === null) {
            try {
                $cached = db_columns_exist($pdo, ['orders' => ['paid_at', 'processing_at', 'ready_at', 'completed_at']]);
            } catch (PDOException $e) {
                error_log('Gagal memeriksa kolom waktu status: ' . $e->getMessage());
                $cached = false;
            }
        }
        return $cached;
    }
}

