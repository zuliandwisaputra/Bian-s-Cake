<?php
/**
 * Kuota birthday cake per tanggal ambil/antar (masalah dari wawancara: "jika jadwal sudah penuh,
 * pesanan ditolak"). Diatur di Admin -> Kuota Pesanan (admin/quota.php).
 *
 * Tabel (database/update_database.sql):
 *   store_settings   name = 'cake_quota_default' -> kuota harian biasa (0 = tidak dibatasi)
 *   cake_quota_dates kuota khusus per tanggal (max_cakes 0 = toko tutup / libur)
 *
 * Terisi = jumlah birthday cake (pcs) pada pesanan bertanggal itu yang:
 *   - sudah dibayar / menunggu verifikasi, atau
 *   - menunggu pembayaran dan belum lewat batas bayar Midtrans (expiry_hours)
 * Pesanan dibatalkan/ditolak tidak dihitung, jadi slotnya kembali tersedia.
 *
 * Bila tabel belum ada (update_database.sql belum dijalankan), kuota dianggap tidak dibatasi.
 */

require_once __DIR__ . '/helpers.php';

const QUOTA_MAX            = 500;   // batas isian kuota per hari
const QUOTA_DEFAULT_KEY    = 'cake_quota_default';
const QUOTA_NOTE_MAX       = 100;
const QUOTA_ALMOST_PERCENT = 80;    // "Hampir penuh" mulai dari persentase ini

/** Tabel kuota sudah ada? (hasil disimpan per request) */
function quota_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready === null) {
        try {
            $ready = db_columns_exist($pdo, [
                'store_settings'   => ['name', 'value'],
                'cake_quota_dates' => ['quota_date', 'max_cakes', 'note'],
            ]);
        } catch (PDOException $e) {
            error_log('Cek tabel kuota gagal: ' . $e->getMessage());
            $ready = false;
        }
    }
    return $ready;
}

/** Kuota harian biasa (0 = tidak dibatasi). */
function quota_default(PDO $pdo): int
{
    if (!quota_ready($pdo)) {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT value FROM store_settings WHERE name = :n LIMIT 1');
    $stmt->execute(['n' => QUOTA_DEFAULT_KEY]);
    $value = $stmt->fetchColumn();
    return $value === false ? 0 : max(0, min(QUOTA_MAX, (int) $value));
}

function quota_set_default(PDO $pdo, int $max): void
{
    $pdo->prepare('INSERT INTO store_settings (name, value) VALUES (:n, :v) ON DUPLICATE KEY UPDATE value = :v2')
        ->execute(['n' => QUOTA_DEFAULT_KEY, 'v' => (string) $max, 'v2' => (string) $max]);
}

/** Kuota khusus antara dua tanggal: ['YYYY-MM-DD' => ['max' => int, 'note' => string]]. */
function quota_overrides(PDO $pdo, string $from, string $to): array
{
    if (!quota_ready($pdo)) {
        return [];
    }
    $stmt = $pdo->prepare('SELECT quota_date, max_cakes, note FROM cake_quota_dates WHERE quota_date BETWEEN :f AND :t ORDER BY quota_date');
    $stmt->execute(['f' => $from, 't' => $to]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(string) $row['quota_date']] = ['max' => (int) $row['max_cakes'], 'note' => (string) ($row['note'] ?? '')];
    }
    return $rows;
}

/** Jam batas bayar pesanan "menunggu pembayaran" (sama dengan Midtrans, bawaan 24 jam). */
function quota_pending_hours(): int
{
    return function_exists('midtrans_config') ? max(1, (int) (midtrans_config()['expiry_hours'] ?? 24)) : 24;
}

/** Birthday cake yang sudah dipesan per tanggal: ['YYYY-MM-DD' => pcs]. */
function quota_booked(PDO $pdo, array $dates): array
{
    $dates  = array_values(array_unique(array_filter($dates, 'is_string')));
    $booked = array_fill_keys($dates, 0);
    if (!$dates) {
        return $booked;
    }
    $in   = implode(',', array_fill(0, count($dates), '?'));
    $stmt = $pdo->prepare(
        "SELECT o.scheduled_date AS d, COALESCE(SUM(od.quantity), 0) AS n
           FROM orders o
           JOIN order_details od ON od.order_id = o.id
           JOIN products p ON p.id = od.product_id
          WHERE o.scheduled_date IN ($in)
            AND p.category = 'birthday_cake'
            AND (o.status IN ('paid', 'waiting_verification')
                 OR (o.status = 'pending_payment' AND o.date > (NOW() - INTERVAL " . quota_pending_hours() . " HOUR)))
          GROUP BY o.scheduled_date"
    );
    $stmt->execute($dates);
    foreach ($stmt->fetchAll() as $row) {
        $booked[(string) $row['d']] = (int) $row['n'];
    }
    return $booked;
}

/**
 * Status kuota untuk beberapa tanggal, untuk pesanan berisi $need birthday cake.
 * Hasil per tanggal: limit (null = tidak dibatasi, 0 = tutup), booked, left (null = tanpa batas),
 * closed, full (sudah penuh), fits (pesanan ini masih muat), note.
 */
function quota_status(PDO $pdo, array $dates, int $need = 1): array
{
    $result = [];
    if (!$dates) {
        return $result;
    }
    $ready     = quota_ready($pdo);
    $default   = $ready ? quota_default($pdo) : 0;
    $sorted    = $dates;
    sort($sorted);
    $overrides = $ready ? quota_overrides($pdo, $sorted[0], end($sorted)) : [];
    $booked    = $ready ? quota_booked($pdo, $dates) : [];

    foreach ($dates as $date) {
        if (isset($overrides[$date])) {
            $limit = $overrides[$date]['max'];
            $note  = $overrides[$date]['note'];
        } else {
            $limit = $default > 0 ? $default : null;
            $note  = '';
        }
        $n    = (int) ($booked[$date] ?? 0);
        $left = $limit === null ? null : max(0, $limit - $n);
        $result[$date] = [
            'limit'  => $limit,
            'booked' => $n,
            'left'   => $left,
            'closed' => $limit === 0,
            'full'   => $limit !== null && $left === 0,
            'fits'   => $limit === null || $left >= max(1, $need),
            'note'   => $note,
        ];
    }
    return $result;
}

/** Jumlah birthday cake (pcs) di baris pesanan (co_order_lines()['lines']). */
function quota_need(array $lines): int
{
    $need = 0;
    foreach ($lines as $line) {
        if (($line['category'] ?? '') === 'birthday_cake' && !empty($line['available'])) {
            $need += (int) $line['qty'];
        }
    }
    return $need;
}

/**
 * Kunci per tanggal selama cek kuota + simpan pesanan, agar dua pembeli tidak sama-sama
 * mengambil slot terakhir. Mengembalikan nama kunci (untuk quota_unlock) atau null.
 */
function quota_lock(PDO $pdo, string $date): ?string
{
    $name = 'bianscake_quota_' . $date;
    try {
        $stmt = $pdo->prepare('SELECT GET_LOCK(:n, 10)');
        $stmt->execute(['n' => $name]);
        return (int) $stmt->fetchColumn() === 1 ? $name : null;
    } catch (PDOException $e) {
        error_log('Kunci kuota gagal: ' . $e->getMessage());
        return null;
    }
}

function quota_unlock(PDO $pdo, ?string $name): void
{
    if ($name === null) {
        return;
    }
    try {
        $pdo->prepare('SELECT RELEASE_LOCK(:n)')->execute(['n' => $name]);
    } catch (PDOException $e) {
        error_log('Lepas kunci kuota gagal: ' . $e->getMessage());
    }
}

/** Label singkat untuk pembeli: "Penuh", "Tutup", "Sisa 2", atau '' (tanpa batas / masih lega). */
function quota_label(array $q): string
{
    if ($q['closed']) {
        return 'Tutup';
    }
    if ($q['full']) {
        return 'Penuh';
    }
    if ($q['left'] !== null && $q['limit'] > 0 && $q['left'] <= max(2, (int) floor($q['limit'] * (100 - QUOTA_ALMOST_PERCENT) / 100))) {
        return 'Sisa ' . $q['left'];
    }
    return '';
}
