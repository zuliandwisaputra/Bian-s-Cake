<?php
/**
 * Tampilan langkah checkout (dipakai customer/checkout.php).
 *   co_render_steps($v)  tiga tombol langkah di kartu pesanan
 *   co_render_panel($v)  panel isi langkah yang sedang dibuka (tanggal / pengiriman / bayar)
 *
 * $v (disiapkan checkout.php): mode, product_id, qty, needs_date, date_ok, delivery_ok, step,
 *   max_step, schema_ready, pay_ready, draft, errors, lines, total, store
 */

require_once __DIR__ . '/checkout_data.php';

/** URL checkout untuk langkah tertentu (relatif terhadap folder customer/). */
function co_url(array $v, ?int $step = null): string
{
    $q = $v['mode'] === 'product'
        ? 'product_id=' . (int) $v['product_id'] . '&qty=' . (int) $v['qty']
        : 'from=cart';
    return 'checkout.php?' . $q . ($step !== null ? '&step=' . $step : '');
}

/** Kolom tersembunyi penanda konteks (produk/keranjang) untuk setiap form langkah. */
function co_context_fields(array $v): string
{
    $html = csrf_field();
    if ($v['mode'] === 'product') {
        $html .= '<input type="hidden" name="product_id" value="' . (int) $v['product_id'] . '">'
               . '<input type="hidden" name="qty" value="' . (int) $v['qty'] . '">';
    } else {
        $html .= '<input type="hidden" name="from" value="cart">';
    }
    return $html;
}

function co_render_steps(array $v): void
{
    $items = [
        1 => ['Atur Tanggal', $v['needs_date']],
        2 => ['Opsi Pengiriman', true],
        3 => ['Bayar Sekarang', true],
    ];
    ?>
<div class="co-steps">
<?php foreach ($items as $n => [$label, $applies]): ?>
<?php
        $classes = 'co-step' . ($n === 3 ? ' co-step--wide' : '');
        $done    = ($n === 1 && $v['needs_date'] && $v['date_ok']) || ($n === 2 && $v['delivery_ok']);
        $open    = $applies && $n <= $v['max_step'] && $v['schema_ready'];
        if ($n === $v['step'] && $applies) { $classes .= ' is-current'; }
        if ($done) { $classes .= ' is-done'; }
        if (!$applies) { $classes .= ' is-na'; }
?>
<?php if ($open): ?>
    <a class="<?= $classes ?>" href="<?= e(co_url($v, $n)) ?>"<?= $n === $v['step'] ? ' aria-current="step"' : '' ?>><b><?= $n ?>.</b> <?= e($label) ?><?= $done ? ' <span class="co-step__ok" aria-hidden="true">&#10003;</span>' : '' ?></a>
<?php else: ?>
    <span class="<?= $classes ?> is-locked" aria-disabled="true"><b><?= $n ?>.</b> <?= e($label) ?></span>
<?php endif; ?>
<?php endforeach; ?>
</div>
<?php if (!$v['needs_date']): ?>
<p class="co-note">Kue Basah tidak perlu mengatur tanggal. Langsung pilih opsi pengiriman.</p>
<?php endif; ?>
<?php
}

function co_render_panel(array $v): void
{
    $d   = $v['draft'];
    $err = $v['errors'];
    $step = $v['step'];
    ?>
    <section class="sub-card co-panel" id="langkah" aria-label="Langkah pemesanan">
<?php if (!$v['schema_ready']): ?>
        <h2 class="co-panel__title">Pemesanan belum siap</h2>
        <p class="co-panel__lead">Pemesanan sedang tidak dapat diproses karena pengaturan toko belum lengkap. Silakan coba lagi nanti atau hubungi toko.</p>

<?php elseif ($step === 1): ?>
        <h2 class="co-panel__title">1. Atur Tanggal</h2>
        <p class="co-panel__lead">Birthday Cake dibuat sesuai pesanan, jadi perlu dijadwalkan. Pilih tanggal pengambilan atau pengantaran (dihitung dari hari ini, <?= e(co_format_date(co_today()->format('Y-m-d'))) ?>).</p>
<?php if (!empty($err['date'])): ?>
        <p class="co-error" role="alert"><?= e($err['date']) ?></p>
<?php endif; ?>
        <form method="post" action="checkout_save.php" class="co-form">
            <?= co_context_fields($v) ?>
            <input type="hidden" name="step" value="date">
            <div class="co-choices">
<?php $selected = co_draft_date(); foreach (co_date_choices() as $ymd => $days): ?>
                <label class="co-choice">
                    <input type="radio" name="date" value="<?= e($ymd) ?>" required<?= $selected === $ymd ? ' checked' : '' ?>>
                    <span class="co-choice__box">
                        <b><?= (int) $days ?> hari lagi</b>
                        <em><?= e(co_format_date($ymd)) ?></em>
                    </span>
                </label>
<?php endforeach; ?>
            </div>
            <button class="co-btn" type="submit">Simpan &amp; Lanjut</button>
        </form>

<?php elseif ($step === 2): ?>
<?php
        $method = $d['method'] ?? '';
        $val = static fn(string $k, string $default = ''): string => e((string) ($d[$k] ?? $default));
?>
        <h2 class="co-panel__title">2. Opsi Pengiriman</h2>
        <p class="co-panel__lead">Kami hanya melayani pengantaran di dalam Kabupaten Indramayu.</p>
<?php if ($v['needs_date'] && $v['date_ok']): ?>
        <p class="co-panel__info">Tanggal: <strong><?= e(co_format_date(co_draft_date())) ?></strong> &middot; <a href="<?= e(co_url($v, 1)) ?>">Ubah</a></p>
<?php endif; ?>
<?php if (!empty($err['method'])): ?>
        <p class="co-error" role="alert"><?= e($err['method']) ?></p>
<?php endif; ?>
        <form method="post" action="checkout_save.php" class="co-form" id="co-delivery-form" novalidate>
            <?= co_context_fields($v) ?>
            <input type="hidden" name="step" value="delivery">

            <div class="co-choices">
                <label class="co-choice">
                    <input type="radio" name="method" value="delivery" required<?= $method === 'delivery' ? ' checked' : '' ?>>
                    <span class="co-choice__box"><b>Diantar</b><em>Diantar ke alamatmu di Kab. Indramayu</em></span>
                </label>
                <label class="co-choice">
                    <input type="radio" name="method" value="pickup" required<?= $method === 'pickup' ? ' checked' : '' ?>>
                    <span class="co-choice__box"><b>Ambil Sendiri</b><em>Ambil langsung di toko</em></span>
                </label>
            </div>

            <div class="co-store" data-show-for="pickup">
                <h3>Lokasi Pengambilan</h3>
                <p class="co-store__name">Bian&rsquo;s Cake</p>
                <p><?= e($v['store']['address'] !== '' ? $v['store']['address'] : 'Alamat toko belum diisi.') ?></p>
<?php if ($v['store']['map_url'] !== ''): ?>
                <p><a class="co-link" href="<?= e($v['store']['map_url']) ?>" target="_blank" rel="noopener noreferrer">Buka di Google Maps</a></p>
<?php endif; ?>
            </div>

            <div class="co-fields">
                <div class="co-field">
                    <label for="co-name"><span data-show-for="delivery">Nama Penerima</span><span data-show-for="pickup">Nama Pengambil</span></label>
                    <input type="text" id="co-name" name="name" maxlength="100" autocomplete="name" value="<?= $val('name', (string) ($_SESSION['name'] ?? '')) ?>"<?= !empty($err['name']) ? ' aria-invalid="true"' : '' ?>>
<?php if (!empty($err['name'])): ?><p class="co-error"><?= e($err['name']) ?></p><?php endif; ?>
                </div>
                <div class="co-field">
                    <label for="co-phone">Nomor HP</label>
                    <input type="tel" id="co-phone" name="phone" maxlength="20" inputmode="tel" autocomplete="tel" placeholder="081234567890" value="<?= $val('phone') ?>"<?= !empty($err['phone']) ? ' aria-invalid="true"' : '' ?>>
<?php if (!empty($err['phone'])): ?><p class="co-error"><?= e($err['phone']) ?></p><?php endif; ?>
                </div>
            </div>

            <div class="co-fields" data-show-for="delivery">
                <div class="co-field">
                    <label for="co-city">Kota / Kabupaten</label>
                    <input type="text" id="co-city" value="Kabupaten Indramayu" readonly tabindex="-1">
                </div>
                <div class="co-field">
                    <label for="co-district">Kecamatan</label>
                    <select id="co-district" name="district"<?= !empty($err['district']) ? ' aria-invalid="true"' : '' ?>>
                        <option value="">-- Pilih kecamatan --</option>
<?php foreach (CO_DISTRICTS as $district): ?>
                        <option value="<?= e($district) ?>"<?= ($d['district'] ?? '') === $district ? ' selected' : '' ?>><?= e($district) ?></option>
<?php endforeach; ?>
                    </select>
<?php if (!empty($err['district'])): ?><p class="co-error"><?= e($err['district']) ?></p><?php endif; ?>
                </div>
                <div class="co-field">
                    <label for="co-village">Desa</label>
                    <input type="text" id="co-village" name="village" maxlength="100" value="<?= $val('village') ?>"<?= !empty($err['village']) ? ' aria-invalid="true"' : '' ?>>
<?php if (!empty($err['village'])): ?><p class="co-error"><?= e($err['village']) ?></p><?php endif; ?>
                </div>
                <div class="co-field">
                    <label for="co-rt">RT</label>
                    <input type="text" id="co-rt" name="rt" maxlength="3" inputmode="numeric" placeholder="03" value="<?= $val('rt') ?>"<?= !empty($err['rt']) ? ' aria-invalid="true"' : '' ?>>
<?php if (!empty($err['rt'])): ?><p class="co-error"><?= e($err['rt']) ?></p><?php endif; ?>
                </div>
                <div class="co-field co-field--full">
                    <label for="co-address">Alamat Lengkap / Patokan</label>
                    <textarea id="co-address" name="address" rows="3" maxlength="255" placeholder="Nama jalan, nomor rumah, patokan"<?= !empty($err['address']) ? ' aria-invalid="true"' : '' ?>><?= $val('address') ?></textarea>
<?php if (!empty($err['address'])): ?><p class="co-error"><?= e($err['address']) ?></p><?php endif; ?>
                </div>
            </div>

            <button class="co-btn" type="submit">Simpan &amp; Lanjut</button>
        </form>

<?php else: ?>
<?php
        $isDelivery = ($d['method'] ?? '') === 'delivery';
?>
        <h2 class="co-panel__title">3. Bayar Sekarang</h2>
        <p class="co-panel__lead">Periksa kembali pesananmu sebelum membayar.</p>

        <dl class="co-summary">
<?php if ($v['needs_date']): ?>
            <div><dt>Tanggal</dt><dd><?= e(co_format_date(co_draft_date())) ?> <a href="<?= e(co_url($v, 1)) ?>">Ubah</a></dd></div>
<?php endif; ?>
            <div><dt>Pengiriman</dt><dd><?= $isDelivery ? 'Diantar' : 'Ambil sendiri di toko' ?> <a href="<?= e(co_url($v, 2)) ?>">Ubah</a></dd></div>
            <div><dt><?= $isDelivery ? 'Penerima' : 'Pengambil' ?></dt><dd><?= e((string) ($d['name'] ?? '')) ?> &middot; <?= e((string) ($d['phone'] ?? '')) ?></dd></div>
<?php if ($isDelivery): ?>
            <div><dt>Alamat</dt><dd><?= e(trim(($d['address'] ?? '') . ', RT ' . ($d['rt'] ?? '') . ', Desa ' . ($d['village'] ?? '') . ', Kec. ' . ($d['district'] ?? '') . ', Kab. Indramayu')) ?></dd></div>
<?php else: ?>
            <div><dt>Lokasi</dt><dd><?= e($v['store']['address']) ?></dd></div>
<?php endif; ?>
        </dl>

        <ul class="co-lines co-lines--summary">
<?php foreach ($v['lines'] as $line): ?>
            <li><span><?= e($line['name']) ?> <small>&times; <?= (int) $line['qty'] ?></small></span><span><?= e(rupiah($line['subtotal'])) ?></span></li>
<?php endforeach; ?>
        </ul>
        <p class="co-grand">Total Pembayaran <strong><?= e(rupiah($v['total'])) ?></strong></p>

<?php if (!empty($err['pay'])): ?>
        <p class="co-error" role="alert"><?= e($err['pay']) ?></p>
<?php endif; ?>
<?php if (!$v['pay_ready']): ?>
        <p class="co-error" role="alert">Pembayaran online belum dapat digunakan saat ini. Silakan hubungi toko.</p>
        <button class="co-btn" type="button" disabled>Bayar Sekarang</button>
<?php else: ?>
        <form method="post" action="pay_create.php" class="co-form" data-once>
            <?= co_context_fields($v) ?>
            <button class="co-btn" type="submit">Bayar Sekarang</button>
        </form>
        <p class="co-panel__hint">Pembayaran diproses aman oleh Midtrans (QRIS, e-wallet, transfer bank, dan lainnya).</p>
<?php endif; ?>
<?php endif; ?>
    </section>
<?php
}
