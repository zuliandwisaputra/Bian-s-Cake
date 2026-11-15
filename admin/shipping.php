<?php
/**
 * Admin - Ongkos Kirim: atur tarif antar per kecamatan (Kabupaten Indramayu).
 *  - Tarif 0 = gratis ongkir.
 *  - "Melayani" tidak dicentang = pembeli tidak bisa memilih diantar ke kecamatan itu.
 * Tarif dipakai saat checkout (includes/shipping.php) dan dihitung ulang di server saat pesanan dibuat;
 * pesanan yang sudah dibuat tidak ikut berubah. Aksi POST dilindungi token CSRF.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/products_admin.php';   // admin_flash(), admin_flash_pull()
require_once __DIR__ . '/../includes/checkout_data.php';    // CO_DISTRICTS, shipping.php

$ready  = false;
$rates  = [];
$errors = [];      // kecamatan => pesan
$posted = null;    // isian terakhir bila ada galat

try {
    $ready = db_columns_exist($pdo, ['shipping_rates' => ['district', 'fee', 'is_active']]);
    if ($ready) {
        $rates = shipping_rates($pdo);
    }
} catch (PDOException $e) {
    error_log('Gagal memuat tarif ongkir: ' . $e->getMessage());
}

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors['_'] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $fees   = is_array($_POST['fee'] ?? null) ? $_POST['fee'] : [];
        $active = is_array($_POST['active'] ?? null) ? $_POST['active'] : [];
        $clean  = [];
        foreach (CO_DISTRICTS as $district) {
            $raw    = is_string($fees[$district] ?? null) ? trim($fees[$district]) : '';
            $digits = (string) preg_replace('/[.\s]/', '', preg_replace('/^Rp\.?\s*/i', '', $raw));
            $on     = isset($active[$district]);
            if ($digits === '' && !$on) {
                $digits = '0';
            }
            if (preg_match('/^\d{1,7}$/', $digits) !== 1 || (int) $digits > SHIPPING_FEE_MAX) {
                $errors[$district] = 'Isi angka 0 sampai ' . number_format(SHIPPING_FEE_MAX, 0, ',', '.') . '.';
            }
            $clean[$district] = ['fee' => (int) $digits, 'active' => $on, 'raw' => $raw];
        }

        if (!$errors) {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO shipping_rates (district, fee, is_active) VALUES (:d, :f, :a)
                     ON DUPLICATE KEY UPDATE fee = :f2, is_active = :a2'
                );
                $pdo->beginTransaction();
                foreach ($clean as $district => $row) {
                    $active = $row['active'] ? 1 : 0;
                    $stmt->execute(['d' => $district, 'f' => $row['fee'], 'a' => $active, 'f2' => $row['fee'], 'a2' => $active]);
                }
                $pdo->commit();
                $served = count(array_filter($clean, static fn($r): bool => $r['active']));
                admin_flash('success', 'Tarif ongkos kirim disimpan. Melayani ' . $served . ' dari ' . count(CO_DISTRICTS) . ' kecamatan.');
                header('Location: shipping.php');
                exit;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Gagal menyimpan tarif ongkir: ' . $e->getMessage());
                $errors['_'] = 'Tarif belum dapat disimpan. Coba lagi sebentar lagi.';
            }
        }
        $posted = $clean;
    }
}

$flash = admin_flash_pull();
$served = 0;
foreach (CO_DISTRICTS as $district) {
    $served += (int) (!empty($rates[$district]['active']));
}

$pageTitle   = "Ongkos Kirim - Admin Bian's Cake";
$adminActive = 'shipping';

require __DIR__ . '/../includes/admin_header.php';
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Ongkos kirim</h1>
                    <p class="adm-subtitle">Tarif antar per kecamatan di Kabupaten Indramayu. Ditambahkan otomatis ke total pesanan yang diantar.</p>
                </div>
            </header>

<?php if ($flash): ?>
            <p class="alert <?= $flash['type'] === 'success' ? 'alert--ok' : 'alert--error' ?> adm-flash" role="status"><?= icon($flash['type'] === 'success' ? 'check-circle' : 'alert') ?><span><?= e($flash['message']) ?></span></p>
<?php endif; ?>
<?php if (!empty($errors['_'])): ?>
            <p class="alert alert--error adm-flash" role="alert"><?= icon('alert') ?><span><?= e($errors['_']) ?></span></p>
<?php elseif ($errors): ?>
            <p class="alert alert--error adm-flash" role="alert"><?= icon('alert') ?><span>Ada <?= count($errors) ?> tarif yang belum benar. Periksa kolom bertanda merah.</span></p>
<?php endif; ?>

<?php if (!$ready): ?>
            <div class="adm-card adm-message-card">
                <p class="adm-message">Tabel ongkos kirim belum ada. Jalankan <strong>database/update_database.sql</strong> di HeidiSQL, lalu muat ulang halaman ini.</p>
            </div>
<?php else: ?>
            <form class="adm-card ship-form" method="post" action="shipping.php" novalidate>
                <?= csrf_field() ?>
                <div class="ship-head">
                    <p class="adm-note">Melayani <strong><?= $served ?></strong> dari <?= count(CO_DISTRICTS) ?> kecamatan. Isi <strong>0</strong> untuk gratis ongkir; hapus centang <em>Melayani</em> jika belum bisa mengantar ke kecamatan itu. Pesanan yang sudah dibuat tidak ikut berubah.</p>
                    <div class="ship-fill">
                        <label class="ship-fill__label" for="ship-fill">Isi semua tarif</label>
                        <input class="input" type="text" id="ship-fill" inputmode="numeric" placeholder="15000" data-ship-fill>
                        <button class="btn btn--ghost btn--sm" type="button" data-ship-fill-apply>Terapkan</button>
                    </div>
                </div>

                <div class="adm-table-wrap">
                    <table class="adm-table ship-table">
                        <thead>
                            <tr><th scope="col">Kecamatan</th><th scope="col">Melayani</th><th scope="col">Ongkir (Rp)</th></tr>
                        </thead>
                        <tbody>
<?php foreach (CO_DISTRICTS as $i => $district): ?>
<?php
    $row    = $posted[$district] ?? null;
    $on     = $row ? $row['active'] : !empty($rates[$district]['active']);
    $value  = $row ? $row['raw'] : (isset($rates[$district]) ? (string) $rates[$district]['fee'] : '');
    $err    = $errors[$district] ?? '';
    $fid    = 'fee-' . $i;
?>
                            <tr class="<?= $on ? '' : 'is-off' ?>">
                                <th scope="row"><label for="<?= $fid ?>"><?= e($district) ?></label></th>
                                <td data-label="Melayani">
                                    <label class="ship-switch">
                                        <input type="checkbox" name="active[<?= e($district) ?>]" value="1"<?= $on ? ' checked' : '' ?> data-ship-active>
                                        <span>Melayani</span>
                                    </label>
                                </td>
                                <td data-label="Ongkir (Rp)">
                                    <input class="input ship-fee" type="text" id="<?= $fid ?>" name="fee[<?= e($district) ?>]" value="<?= e($value) ?>" inputmode="numeric" maxlength="12" autocomplete="off"<?= $err !== '' ? ' aria-invalid="true" aria-describedby="err-' . $fid . '"' : '' ?>>
<?php if ($err !== ''): ?>
                                    <p class="field-error" id="err-<?= $fid ?>"><?= icon('alert', 'ico--sm') ?><?= e($err) ?></p>
<?php endif; ?>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="adm-form__buttons">
                    <button class="btn" type="submit">Simpan tarif</button>
                </div>
            </form>
            <script>
                (function () {
                    var fill = document.querySelector('[data-ship-fill]');
                    document.querySelector('[data-ship-fill-apply]').addEventListener('click', function () {
                        var v = (fill.value || '').replace(/\D+/g, '');
                        if (v === '') { fill.focus(); return; }
                        document.querySelectorAll('.ship-fee').forEach(function (i) { i.value = v; });
                    });
                    document.querySelectorAll('[data-ship-active]').forEach(function (c) {
                        c.addEventListener('change', function () { c.closest('tr').classList.toggle('is-off', !c.checked); });
                    });
                })();
            </script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
