<?php
/**
 * Admin - Kuota Pesanan: batas birthday cake per tanggal ambil/antar (includes/quota.php).
 *  - Kuota harian    : berlaku untuk semua tanggal (0 = tidak dibatasi)
 *  - Tanggal khusus  : kuota berbeda untuk tanggal tertentu (0 = toko tutup / libur)
 *  - Jadwal 14 hari  : berapa birthday cake yang sudah dipesan per tanggal dan sisa kuotanya
 * Tanggal yang penuh otomatis tidak bisa dipilih pembeli di langkah pemesanan.
 * Aksi POST dilindungi token CSRF.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/products_admin.php';   // admin_flash(), admin_flash_pull()
require_once __DIR__ . '/../includes/checkout_data.php';    // co_today(), co_format_date(), co_date_choices()
require_once __DIR__ . '/../includes/midtrans.php';         // batas bayar (expiry_hours) untuk hitungan kuota
require_once __DIR__ . '/../includes/quota.php';

const QUOTA_PLAN_DAYS = 14;    // jadwal yang ditampilkan
const QUOTA_AHEAD_MAX = 366;   // tanggal khusus paling jauh (hari dari sekarang)

$ready  = quota_ready($pdo);
$errors = [];
$old    = [];
$today  = co_today();

/** Angka kuota 0..QUOTA_MAX dari isian, atau null jika tidak valid. */
$parseMax = static function ($raw): ?int {
    $raw = is_string($raw) ? trim($raw) : '';
    return preg_match('/^\d{1,3}$/', $raw) === 1 && (int) $raw <= QUOTA_MAX ? (int) $raw : null;
};

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($action === 'default') {
        $max = $parseMax($_POST['max'] ?? null);
        if ($max === null) {
            $errors['default'] = 'Isi angka 0 sampai ' . QUOTA_MAX . '.';
            $old['default'] = (string) ($_POST['max'] ?? '');
        } else {
            try {
                quota_set_default($pdo, $max);
                admin_flash('success', $max === 0
                    ? 'Kuota harian dimatikan: birthday cake tidak dibatasi per tanggal.'
                    : 'Kuota harian disimpan: maksimal ' . $max . ' birthday cake per tanggal.');
                header('Location: quota.php');
                exit;
            } catch (PDOException $e) {
                error_log('Gagal menyimpan kuota harian: ' . $e->getMessage());
                $errors['general'] = 'Kuota belum dapat disimpan. Coba lagi sebentar lagi.';
            }
        }
    } elseif ($action === 'date_save') {
        $date = (string) ($_POST['date'] ?? '');
        $d    = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone(CO_TIMEZONE));
        $max  = $parseMax($_POST['max'] ?? null);
        $note = co_clean_text($_POST['note'] ?? '', QUOTA_NOTE_MAX);
        $old  = ['date' => $date, 'max' => (string) ($_POST['max'] ?? ''), 'note' => $note];
        if (!$d || $d->format('Y-m-d') !== $date) {
            $errors['date'] = 'Pilih tanggal yang valid.';
        } elseif ($d < $today) {
            $errors['date'] = 'Tanggal sudah lewat.';
        } elseif ($d > $today->modify('+' . QUOTA_AHEAD_MAX . ' days')) {
            $errors['date'] = 'Paling jauh satu tahun dari hari ini.';
        }
        if ($max === null) {
            $errors['max'] = 'Isi angka 0 sampai ' . QUOTA_MAX . ' (0 = tutup).';
        }
        if (!$errors) {
            try {
                $pdo->prepare(
                    'INSERT INTO cake_quota_dates (quota_date, max_cakes, note) VALUES (:d, :m, :n)
                     ON DUPLICATE KEY UPDATE max_cakes = :m2, note = :n2'
                )->execute(['d' => $date, 'm' => $max, 'n' => $note !== '' ? $note : null, 'm2' => $max, 'n2' => $note !== '' ? $note : null]);
                admin_flash('success', co_format_date($date) . ': ' . ($max === 0 ? 'toko tutup (tidak menerima birthday cake).' : 'kuota ' . $max . ' birthday cake.'));
                header('Location: quota.php');
                exit;
            } catch (PDOException $e) {
                error_log('Gagal menyimpan kuota tanggal: ' . $e->getMessage());
                $errors['general'] = 'Tanggal khusus belum dapat disimpan. Coba lagi sebentar lagi.';
            }
        }
    } elseif ($action === 'date_delete') {
        $date = (string) ($_POST['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            try {
                $pdo->prepare('DELETE FROM cake_quota_dates WHERE quota_date = :d')->execute(['d' => $date]);
                admin_flash('success', co_format_date($date) . ' kembali memakai kuota harian.');
                header('Location: quota.php');
                exit;
            } catch (PDOException $e) {
                error_log('Gagal menghapus kuota tanggal: ' . $e->getMessage());
                $errors['general'] = 'Tanggal khusus belum dapat dihapus. Coba lagi sebentar lagi.';
            }
        }
    }
}

// ---------- Data tampilan ----------
$default   = 0;
$overrides = [];
$plan      = [];
$loadError = false;
$choices   = co_date_choices();   // tanggal yang bisa dipilih pembeli hari ini
if ($ready) {
    try {
        $default   = quota_default($pdo);
        $overrides = quota_overrides($pdo, $today->format('Y-m-d'), $today->modify('+' . QUOTA_AHEAD_MAX . ' days')->format('Y-m-d'));
        $dates     = [];
        for ($i = 0; $i < QUOTA_PLAN_DAYS; $i++) {
            $dates[] = $today->modify('+' . $i . ' days')->format('Y-m-d');
        }
        foreach (array_keys($choices) as $c) {
            if (!in_array($c, $dates, true)) {
                $dates[] = $c;
            }
        }
        $plan = quota_status($pdo, $dates, 1);
    } catch (PDOException $e) {
        error_log('Gagal memuat kuota: ' . $e->getMessage());
        $loadError = true;
    }
}

$flash = admin_flash_pull();
$fieldError = static fn(string $k): string => !empty($errors[$k])
    ? '<p class="field-error" id="err-' . $k . '">' . icon('alert', 'ico--sm') . e($errors[$k]) . '</p>' : '';
$inv = static fn(string $k): string => !empty($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . $k . '"' : '';

$pageTitle   = "Kuota Pesanan - Admin Bian's Cake";
$adminActive = 'quota';

require __DIR__ . '/../includes/admin_header.php';
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Kuota pesanan</h1>
                    <p class="adm-subtitle">Batas birthday cake per tanggal ambil/antar. Tanggal yang penuh otomatis tidak bisa dipilih pembeli.</p>
                </div>
            </header>

<?php if ($flash): ?>
            <p class="alert <?= $flash['type'] === 'success' ? 'alert--ok' : 'alert--error' ?> adm-flash" role="status"><?= icon($flash['type'] === 'success' ? 'check-circle' : 'alert') ?><span><?= e($flash['message']) ?></span></p>
<?php endif; ?>
<?php if (!empty($errors['general'])): ?>
            <p class="alert alert--error adm-flash" role="alert"><?= icon('alert') ?><span><?= e($errors['general']) ?></span></p>
<?php endif; ?>

<?php if (!$ready): ?>
            <div class="adm-card adm-message-card">
                <p class="adm-message">Tabel kuota belum ada. Jalankan <strong>database/update_database.sql</strong> di HeidiSQL, lalu muat ulang halaman ini. Sampai saat itu, birthday cake tidak dibatasi per tanggal.</p>
            </div>
<?php elseif ($loadError): ?>
            <div class="adm-card adm-message-card">
                <p class="adm-message">Data kuota belum dapat dimuat. Muat ulang halaman ini sebentar lagi.</p>
            </div>
<?php else: ?>
            <div class="acc-grid">
                <section class="adm-card" aria-labelledby="quota-default-title">
                    <h2 class="adm-card__title" id="quota-default-title"><?= icon('cake') ?> Kuota harian</h2>
                    <p class="adm-note"><?= $default > 0
                        ? 'Sekarang: maksimal <strong>' . $default . ' birthday cake</strong> per tanggal.'
                        : 'Sekarang: <strong>tidak dibatasi</strong>. Isi angka agar tanggal yang penuh otomatis ditutup.' ?></p>
                    <form class="acc-form" method="post" action="quota.php" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="default">
                        <div class="field">
                            <label for="quota-default">Maksimal birthday cake per tanggal</label>
                            <input class="input quota-num" type="number" id="quota-default" name="max" min="0" max="<?= QUOTA_MAX ?>" inputmode="numeric" value="<?= e($old['default'] ?? (string) $default) ?>"<?= $inv('default') ?>>
                            <?= $fieldError('default') ?>
                            <p class="field-hint">Dihitung per kue (pcs). Isi 0 jika tidak ingin dibatasi. Kue basah tidak dihitung.</p>
                        </div>
                        <div class="adm-form__buttons">
                            <button class="btn" type="submit">Simpan kuota</button>
                        </div>
                    </form>
                </section>

                <section class="adm-card" aria-labelledby="quota-date-title">
                    <h2 class="adm-card__title" id="quota-date-title"><?= icon('calendar') ?> Tanggal khusus</h2>
                    <p class="adm-note">Untuk hari ramai, libur, atau toko tutup. Isi kuota <strong>0</strong> agar tanggal itu tidak menerima birthday cake.</p>
                    <form class="acc-form" method="post" action="quota.php" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="date_save">
                        <div class="quota-date-row">
                            <div class="field">
                                <label for="quota-date">Tanggal</label>
                                <input class="input" type="date" id="quota-date" name="date" min="<?= e($today->format('Y-m-d')) ?>" value="<?= e($old['date'] ?? '') ?>"<?= $inv('date') ?>>
                                <?= $fieldError('date') ?>
                            </div>
                            <div class="field">
                                <label for="quota-date-max">Kuota</label>
                                <input class="input quota-num" type="number" id="quota-date-max" name="max" min="0" max="<?= QUOTA_MAX ?>" inputmode="numeric" value="<?= e($old['max'] ?? '') ?>" placeholder="0 = tutup"<?= $inv('max') ?>>
                                <?= $fieldError('max') ?>
                            </div>
                        </div>
                        <div class="field">
                            <label for="quota-note">Catatan <span class="acc-optional">(opsional, tampil untuk pembeli)</span></label>
                            <input class="input" type="text" id="quota-note" name="note" maxlength="<?= QUOTA_NOTE_MAX ?>" value="<?= e($old['note'] ?? '') ?>" placeholder="Contoh: Libur Lebaran">
                        </div>
                        <div class="adm-form__buttons">
                            <button class="btn" type="submit">Simpan tanggal</button>
                        </div>
                    </form>
<?php if ($overrides): ?>
                    <ul class="quota-overrides">
<?php foreach ($overrides as $date => $row): ?>
                        <li>
                            <span class="quota-overrides__date"><?= e(co_format_date($date)) ?><?= $row['note'] !== '' ? '<small>' . e($row['note']) . '</small>' : '' ?></span>
                            <span class="badge <?= $row['max'] === 0 ? 'badge--off' : 'badge--info' ?>"><?= $row['max'] === 0 ? 'Tutup' : 'Kuota ' . $row['max'] ?></span>
                            <form method="post" action="quota.php">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="date_delete">
                                <input type="hidden" name="date" value="<?= e($date) ?>">
                                <button class="icon-btn" type="submit" aria-label="Hapus kuota khusus <?= e(co_format_date($date)) ?>" title="Hapus"><?= icon('trash') ?></button>
                            </form>
                        </li>
<?php endforeach; ?>
                    </ul>
<?php endif; ?>
                </section>
            </div>

            <section class="adm-card quota-plan" aria-labelledby="quota-plan-title">
                <div class="adm-card__head">
                    <h2 class="adm-card__title" id="quota-plan-title"><?= icon('clipboard') ?> Jadwal birthday cake</h2>
                    <p class="adm-note">Pesanan lunas dan yang masih menunggu pembayaran ikut dihitung.</p>
                </div>
                <div class="adm-table-wrap">
                    <table class="adm-table quota-table">
                        <thead>
                            <tr><th scope="col">Tanggal</th><th scope="col">Terisi</th><th scope="col">Kuota</th><th scope="col">Status</th></tr>
                        </thead>
                        <tbody>
<?php foreach ($plan as $date => $q): ?>
<?php
    $isChoice = isset($choices[$date]);
    if ($q['closed']) {
        [$badge, $text] = ['badge--off', 'Tutup'];
    } elseif ($q['full']) {
        [$badge, $text] = ['badge--danger', 'Penuh'];
    } elseif ($q['limit'] !== null && $q['booked'] * 100 >= $q['limit'] * QUOTA_ALMOST_PERCENT) {
        [$badge, $text] = ['badge--wait', 'Hampir penuh'];
    } else {
        [$badge, $text] = ['badge--ok', 'Tersedia'];
    }
    $pct = $q['limit'] ? min(100, (int) round($q['booked'] * 100 / $q['limit'])) : 0;
?>
                            <tr class="<?= $isChoice ? 'is-choice' : '' ?>">
                                <th scope="row">
                                    <?= e(co_format_date($date)) ?>
<?php if ($isChoice): ?>
                                    <span class="quota-choice"><?= (int) $choices[$date] ?> hari lagi · bisa dipilih pembeli</span>
<?php endif; ?>
<?php if ($q['note'] !== ''): ?>
                                    <span class="quota-choice"><?= e($q['note']) ?></span>
<?php endif; ?>
                                </th>
                                <td data-label="Terisi">
                                    <span class="quota-fill"><strong><?= (int) $q['booked'] ?></strong> kue</span>
<?php if ($q['limit']): ?>
                                    <span class="quota-bar" aria-hidden="true"><span class="quota-bar__in <?= $badge ?>" style="width: <?= $pct ?>%"></span></span>
<?php endif; ?>
                                </td>
                                <td data-label="Kuota"><?= $q['limit'] === null ? 'Tidak dibatasi' : ($q['limit'] === 0 ? '-' : (int) $q['limit'] . ' kue') ?></td>
                                <td data-label="Status"><span class="badge <?= $badge ?>"><?= e($text) ?></span></td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
