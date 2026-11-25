<?php
/**
 * Tampilan langkah checkout (dipakai customer/checkout.php).
 *   co_render_steps($v)  penunjuk langkah 1-3 (tanggal, pengiriman, bayar)
 *   co_render_panel($v)  panel isi langkah yang sedang dibuka
 *
 * $v (disiapkan checkout.php): mode, product_id, key (kode acak produk di alamat), qty, needs_date, date_ok, delivery_ok, step,
 *   max_step, schema_ready, pay_ready, draft, errors, lines, total, store,
 *   rates (tarif ongkir per kecamatan), shipping (ongkir pesanan ini, null bila belum dipilih),
 *   quota (kuota birthday cake per pilihan tanggal, includes/quota.php)
 * Form dikirim ke customer/checkout_save.php (langkah 1-2) dan customer/pay_create.php (langkah 3).
 */

require_once __DIR__ . '/checkout_data.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/quota.php';
require_once __DIR__ . '/whatsapp.php';

/** URL checkout untuk langkah tertentu (relatif terhadap folder customer/). */
function co_url(array $v, ?int $step = null): string
{
    $q = $v['mode'] === 'product'
        ? http_build_query(['kue' => (string) $v['key'], 'qty' => (int) $v['qty']])
        : 'from=cart';
    return 'checkout.php?' . $q . ($step !== null ? '&step=' . $step : '');
}

/** Kolom tersembunyi penanda konteks (produk/keranjang) untuk setiap form langkah. */
function co_context_fields(array $v): string
{
    $html = csrf_field();
    if ($v['mode'] === 'product') {
        $html .= '<input type="hidden" name="kue" value="' . e((string) $v['key']) . '">'
               . '<input type="hidden" name="qty" value="' . (int) $v['qty'] . '">';
    } else {
        $html .= '<input type="hidden" name="from" value="cart">';
    }
    return $html;
}

/** Pesan galat satu kolom (atau string kosong). */
function co_field_error(array $err, string $key): string
{
    return !empty($err[$key]) ? '<p class="field-error" id="err-' . e($key) . '">' . icon('alert', 'ico--sm') . e($err[$key]) . '</p>' : '';
}

function co_render_steps(array $v): void
{
    $items = [
        1 => [$v['needs_date'] ? 'Tanggal' : 'Tanggal (tidak perlu)', $v['needs_date']],
        2 => ['Pengiriman', true],
        3 => ['Bayar', true],
    ];
    ?>
    <ol class="stepper" aria-label="Langkah pemesanan">
<?php foreach ($items as $n => [$label, $applies]): ?>
<?php
        $done    = ($n === 1 && $v['needs_date'] && $v['date_ok']) || ($n === 2 && $v['delivery_ok']);
        $open    = $applies && $n <= $v['max_step'] && $v['schema_ready'];
        $current = $n === $v['step'] && $applies;
        $classes = 'stepper__item' . ($current ? ' is-current' : '') . ($done ? ' is-done' : '') . (!$applies ? ' is-na' : '') . (!$open ? ' is-locked' : '');
        $mark    = $done && !$current ? icon('check', 'ico--sm') : (string) $n;
?>
        <li class="<?= $classes ?>">
<?php if ($open): ?>
            <a href="<?= e(co_url($v, $n)) ?>#langkah"<?= $current ? ' aria-current="step"' : '' ?>><span class="stepper__num"><?= $mark ?></span><span class="stepper__label"><?= e($label) ?></span></a>
<?php else: ?>
            <span aria-disabled="true"><span class="stepper__num"><?= $mark ?></span><span class="stepper__label"><?= e($label) ?></span></span>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ol>
<?php
}

function co_render_panel(array $v): void
{
    $d    = $v['draft'];
    $err  = $v['errors'];
    $step = $v['step'];
    ?>
    <section class="card co-panel" id="langkah" aria-label="Langkah pemesanan">
<?php if (!$v['schema_ready']): ?>
        <h2 class="co-panel__title">Pemesanan belum bisa diproses</h2>
        <p class="co-panel__lead">Pengaturan toko belum lengkap, jadi pesanan belum dapat dibuat. Hubungi toko lewat WhatsApp untuk memesan.</p>

<?php elseif ($step === 1): ?>
        <h2 class="co-panel__title">Kapan kuenya diambil atau diantar?</h2>
        <p class="co-panel__lead">Birthday cake dibuat sesuai pesanan. Pilih tanggal, dihitung dari hari ini (<?= e(co_format_date(co_today()->format('Y-m-d'))) ?>).</p>
<?php if (!empty($err['date'])): ?>
        <p class="alert alert--error" role="alert"><?= icon('alert') ?><span><?= e($err['date']) ?></span></p>
<?php endif; ?>
        <form method="post" action="checkout_save.php" class="co-form">
            <?= co_context_fields($v) ?>
            <input type="hidden" name="step" value="date">
<?php
            $quota   = $v['quota'] ?? [];
            $open    = 0;
            foreach (co_date_choices() as $ymd => $days) {
                $open += (int) (!isset($quota[$ymd]) || $quota[$ymd]['fits']);
            }
?>
            <fieldset class="choices">
                <legend class="sr-only">Pilih tanggal</legend>
<?php $selected = co_draft_date(); foreach (co_date_choices() as $ymd => $days): ?>
<?php
                $q     = $quota[$ymd] ?? null;
                $fits  = $q === null || $q['fits'];
                $label = $q !== null ? quota_label($q) : '';
                if ($q !== null && !$q['fits'] && $label === '') {
                    $label = 'Sisa ' . (int) $q['left'];   // masih ada slot, tetapi kurang untuk pesanan ini
                }
                $tagClass = !$fits ? 'choice__tag--full' : 'choice__tag--low';
?>
                <label class="choice<?= $fits ? '' : ' is-full' ?>">
                    <input type="radio" name="date" value="<?= e($ymd) ?>" required<?= $selected === $ymd && $fits ? ' checked' : '' ?><?= $fits ? '' : ' disabled' ?>>
                    <span class="choice__box">
                        <?= icon('calendar') ?>
                        <span><b><?= e(co_format_date($ymd)) ?></b><em><?= (int) $days ?> hari lagi<?= ($q !== null && $q['note'] !== '') ? ' · ' . e($q['note']) : '' ?></em></span>
<?php if ($label !== ''): ?>
                        <span class="choice__tag <?= $tagClass ?>"><?= e($label) ?></span>
<?php endif; ?>
                    </span>
                </label>
<?php endforeach; ?>
            </fieldset>
<?php if ($open === 0): ?>
            <p class="alert alert--info" role="status"><?= icon('calendar') ?><span>Semua tanggal yang bisa dipilih sudah penuh.<?= whatsapp_url() !== '' ? ' <a href="' . e(whatsapp_url("Halo Bian's Cake, saya ingin memesan birthday cake. Apakah ada jadwal lain yang masih tersedia?")) . '" target="_blank" rel="noopener noreferrer">Tanya jadwal lain lewat WhatsApp</a>.' : '' ?></span></p>
<?php endif; ?>

<?php $messages = co_draft_messages(); $cakes = array_values(array_filter($v['lines'], static fn($l) => ($l['category'] ?? '') === 'birthday_cake')); ?>
<?php if ($cakes): ?>
            <div class="co-messages">
                <p class="field-label">Tulisan di kue <span class="co-optional">(opsional)</span></p>
<?php if (!empty($err['messages'])): ?>
                <p class="field-error"><?= icon('alert', 'ico--sm') ?><?= e($err['messages']) ?></p>
<?php endif; ?>
<?php foreach ($cakes as $cake): ?>
                <div class="field">
                    <label for="co-msg-<?= (int) $cake['id'] ?>"><?= e($cake['name']) ?></label>
                    <input type="text" id="co-msg-<?= (int) $cake['id'] ?>" name="messages[<?= (int) $cake['id'] ?>]" maxlength="<?= CO_MESSAGE_MAX ?>" placeholder="Contoh: Happy Birthday Nadia ke-8" value="<?= e((string) ($messages[(int) $cake['id']] ?? '')) ?>">
                </div>
<?php endforeach; ?>
                <p class="field-hint">Ditulis di atas kue, maksimal <?= CO_MESSAGE_MAX ?> karakter. Kosongkan jika tanpa tulisan.</p>
            </div>
<?php endif; ?>
            <button class="btn btn--lg" type="submit">Simpan dan lanjut</button>
        </form>

<?php elseif ($step === 2): ?>
<?php
        $method = $d['method'] ?? '';
        $val = static fn(string $k, string $default = ''): string => e((string) ($d[$k] ?? $default));
        $inv = static fn(string $k): string => !empty($err[$k]) ? ' aria-invalid="true" aria-describedby="err-' . $k . '"' : '';
?>
        <h2 class="co-panel__title">Diantar atau ambil sendiri?</h2>
        <p class="co-panel__lead">Pengantaran hanya untuk wilayah Kabupaten Indramayu.</p>
<?php if ($v['needs_date'] && $v['date_ok']): ?>
        <p class="co-panel__info"><?= icon('calendar', 'ico--sm') ?> Tanggal: <strong><?= e(co_format_date(co_draft_date())) ?></strong> <a href="<?= e(co_url($v, 1)) ?>#langkah">Ubah</a></p>
<?php endif; ?>
        <form method="post" action="checkout_save.php" class="co-form" id="co-delivery-form" novalidate>
            <?= co_context_fields($v) ?>
            <input type="hidden" name="step" value="delivery">

            <fieldset class="choices">
                <legend class="sr-only">Cara pengiriman</legend>
                <label class="choice">
                    <input type="radio" name="method" value="delivery" required<?= $method === 'delivery' ? ' checked' : '' ?>>
                    <span class="choice__box"><?= icon('truck') ?><span><b>Diantar</b><em>Ke alamatmu di Kab. Indramayu</em></span></span>
                </label>
                <label class="choice">
                    <input type="radio" name="method" value="pickup" required<?= $method === 'pickup' ? ' checked' : '' ?>>
                    <span class="choice__box"><?= icon('store') ?><span><b>Ambil sendiri</b><em>Langsung di toko Bian’s Cake</em></span></span>
                </label>
            </fieldset>
            <?= co_field_error($err, 'method') ?>

            <div class="co-store" data-show-for="pickup">
                <?= icon('pin') ?>
                <div>
                    <p class="co-store__name">Ambil di Bian’s Cake</p>
                    <p><?= e($v['store']['address'] !== '' ? $v['store']['address'] : 'Alamat toko belum diisi.') ?></p>
<?php if ($v['store']['map_url'] !== ''): ?>
                    <a href="<?= e($v['store']['map_url']) ?>" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a>
<?php endif; ?>
                </div>
            </div>

            <div class="form-grid">
                <div class="field">
                    <label for="co-name"><span data-show-for="delivery">Nama penerima</span><span data-show-for="pickup">Nama pengambil</span><span class="co-nojs">Nama penerima / pengambil</span></label>
                    <input type="text" id="co-name" name="name" maxlength="100" autocomplete="name" value="<?= $val('name', (string) ($_SESSION['name'] ?? '')) ?>"<?= $inv('name') ?>>
                    <?= co_field_error($err, 'name') ?>
                </div>
                <div class="field">
                    <label for="co-phone">Nomor HP (WhatsApp)</label>
                    <input type="tel" id="co-phone" name="phone" maxlength="20" inputmode="tel" autocomplete="tel" placeholder="081234567890" value="<?= $val('phone') ?>"<?= $inv('phone') ?>>
                    <?= co_field_error($err, 'phone') ?>
                </div>
            </div>

            <div class="form-grid" data-show-for="delivery">
                <div class="field">
                    <label for="co-city">Kota / Kabupaten</label>
                    <input type="text" id="co-city" value="Kabupaten Indramayu" readonly tabindex="-1">
                </div>
                <div class="field">
                    <label for="co-district">Kecamatan</label>
                    <select id="co-district" name="district"<?= $inv('district') ?>>
                        <option value="">Pilih kecamatan</option>
<?php foreach (CO_DISTRICTS as $district): ?>
<?php $fee = shipping_fee($v['rates'] ?? [], 'delivery', $district); ?>
                        <option value="<?= e($district) ?>"<?= ($d['district'] ?? '') === $district ? ' selected' : '' ?><?= $fee === null ? ' disabled' : '' ?>><?= e($district) ?> &middot; <?= $fee === null ? 'belum melayani' : 'ongkir ' . e(shipping_fee_text($fee)) ?></option>
<?php endforeach; ?>
                    </select>
                    <?= co_field_error($err, 'district') ?>
<?php if (empty($err['district'])): ?>
                    <p class="field-hint">Ongkos kirim dihitung per kecamatan dan ditambahkan ke total.</p>
<?php endif; ?>
                </div>
                <div class="field">
                    <label for="co-village">Desa</label>
                    <input type="text" id="co-village" name="village" maxlength="100" value="<?= $val('village') ?>"<?= $inv('village') ?>>
                    <?= co_field_error($err, 'village') ?>
                </div>
                <div class="form-grid__pair">
                    <div class="field">
                        <label for="co-rt">RT</label>
                        <input type="text" id="co-rt" name="rt" maxlength="3" inputmode="numeric" placeholder="03" value="<?= $val('rt') ?>"<?= $inv('rt') ?>>
                        <?= co_field_error($err, 'rt') ?>
                    </div>
                    <div class="field">
                        <label for="co-rw">RW</label>
                        <input type="text" id="co-rw" name="rw" maxlength="3" inputmode="numeric" placeholder="05" value="<?= $val('rw') ?>"<?= $inv('rw') ?>>
                        <?= co_field_error($err, 'rw') ?>
                    </div>
                </div>
                <div class="field form-grid__full">
                    <label for="co-address">Alamat lengkap / patokan</label>
                    <textarea id="co-address" name="address" rows="3" maxlength="255" placeholder="Nama jalan, nomor rumah, patokan"<?= $inv('address') ?>><?= $val('address') ?></textarea>
                    <?= co_field_error($err, 'address') ?>
                </div>
            </div>

            <div class="field">
                <label for="co-note">Catatan untuk toko <span class="co-optional">(opsional)</span></label>
                <textarea id="co-note" name="note" rows="2" maxlength="<?= CO_NOTE_MAX ?>" placeholder="Contoh: tolong antar sebelum jam 4 sore, lilin angka 8"<?= $inv('note') ?>><?= $val('note') ?></textarea>
                <?= co_field_error($err, 'note') ?>
            </div>

            <button class="btn btn--lg" type="submit">Simpan dan lanjut</button>
        </form>

<?php else: ?>
<?php
        $isDelivery = ($d['method'] ?? '') === 'delivery';
?>
        <h2 class="co-panel__title">Periksa lalu bayar</h2>
        <p class="co-panel__lead">Pastikan data di bawah sudah benar sebelum membayar.</p>

        <dl class="review">
<?php if ($v['needs_date']): ?>
            <div><dt><?= icon('calendar', 'ico--sm') ?> Tanggal</dt><dd><?= e(co_format_date(co_draft_date())) ?> <a href="<?= e(co_url($v, 1)) ?>#langkah">Ubah</a></dd></div>
<?php endif; ?>
            <div><dt><?= icon($isDelivery ? 'truck' : 'store', 'ico--sm') ?> Pengiriman</dt><dd><?= $isDelivery ? 'Diantar' : 'Ambil sendiri di toko' ?> <a href="<?= e(co_url($v, 2)) ?>#langkah">Ubah</a></dd></div>
            <div><dt><?= icon('user', 'ico--sm') ?> <?= $isDelivery ? 'Penerima' : 'Pengambil' ?></dt><dd><?= e((string) ($d['name'] ?? '')) ?>, <?= e((string) ($d['phone'] ?? '')) ?></dd></div>
<?php if ($isDelivery): ?>
            <div><dt><?= icon('pin', 'ico--sm') ?> Alamat</dt><dd><?= e(delivery_address_text($d['address'] ?? '', $d['rt'] ?? '', $d['rw'] ?? '', $d['village'] ?? '', $d['district'] ?? '')) ?></dd></div>
<?php else: ?>
            <div><dt><?= icon('pin', 'ico--sm') ?> Lokasi</dt><dd><?= e($v['store']['address']) ?></dd></div>
<?php endif; ?>
<?php if (trim((string) ($d['note'] ?? '')) !== ''): ?>
            <div><dt><?= icon('pencil', 'ico--sm') ?> Catatan</dt><dd><?= e((string) $d['note']) ?> <a href="<?= e(co_url($v, 2)) ?>#langkah">Ubah</a></dd></div>
<?php endif; ?>
        </dl>

<?php $messages = co_draft_messages(); ?>
        <ul class="review-lines">
<?php foreach ($v['lines'] as $line): ?>
            <li>
                <span><?= e($line['name']) ?> <small>&times; <?= (int) $line['qty'] ?></small>
<?php if (($line['category'] ?? '') === 'birthday_cake' && !empty($messages[(int) $line['id']])): ?>
                    <small class="co-cake-msg">Tulisan: “<?= e((string) $messages[(int) $line['id']]) ?>” <a href="<?= e(co_url($v, 1)) ?>#langkah">Ubah</a></small>
<?php endif; ?>
                </span>
                <span><?= e(rupiah($line['subtotal'])) ?></span>
            </li>
<?php endforeach; ?>
        </ul>
<?php $ship = (int) ($v['shipping'] ?? 0); ?>
        <div class="co-sums">
            <p class="co-total co-total--sub"><span>Subtotal produk</span><span><?= e(rupiah($v['total'])) ?></span></p>
            <p class="co-total co-total--sub"><span>Ongkos kirim<?= $isDelivery && !empty($d['district']) ? ' (Kec. ' . e((string) $d['district']) . ')' : ' (ambil sendiri)' ?></span><span><?= e(shipping_fee_text($ship)) ?></span></p>
        </div>
        <p class="co-total co-total--grand"><span>Total pembayaran</span><strong><?= e(rupiah($v['total'] + $ship)) ?></strong></p>

<?php if (!empty($err['pay'])): ?>
        <p class="alert alert--error" role="alert"><?= icon('alert') ?><span><?= e($err['pay']) ?></span></p>
<?php endif; ?>
<?php if (!$v['pay_ready']): ?>
        <p class="alert alert--info" role="alert"><?= icon('alert') ?><span>Pembayaran online belum dapat digunakan saat ini. Hubungi toko lewat WhatsApp untuk memesan.</span></p>
        <button class="btn btn--lg btn--block" type="button" disabled>Bayar Sekarang</button>
<?php else: ?>
        <form method="post" action="pay_create.php" class="co-form" data-once>
            <?= co_context_fields($v) ?>
            <button class="btn btn--lg btn--block" type="submit"><?= icon('lock') ?> Bayar Sekarang</button>
        </form>
        <p class="co-panel__hint"><?= icon('shield', 'ico--sm') ?> Diproses aman oleh Midtrans: QRIS, e-wallet, transfer bank, dan lainnya.</p>
<?php endif; ?>
<?php endif; ?>
    </section>
<?php
}
