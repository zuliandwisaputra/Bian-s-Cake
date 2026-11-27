<?php
/**
 * Halaman Pemesanan "Beli Sekarang" (desain Figma "Beli Sekarang") dan checkout dari keranjang.
 *
 * DILINDUNGI di sisi server oleh order_guard():
 *   - tamu (belum login)  -> niat pesan disimpan di session, lalu diarahkan ke login
 *                            dengan pesan "masuk atau buat akun"; setelah login kembali ke sini
 *   - admin               -> ditolak
 *   - customer login      -> halaman tampil
 * Harga dan status produk selalu dibaca dari database; parameter URL divalidasi ulang.
 *
 * URL: customer/checkout.php?kue=<nama-produk>-<kode acak>&qty=<jumlah 1-99>   (Beli Sekarang)
 *      customer/checkout.php?from=cart                           (dari keranjang)
 *
 * Langkah pemesanan (tersimpan sementara di session, divalidasi di server):
 *   1. Atur Tanggal      hanya jika ada Birthday Cake (pilihan 3 atau 7 hari dari hari ini)
 *   2. Opsi Pengiriman   diantar (hanya Kab. Indramayu) atau ambil sendiri di toko
 *   3. Bayar Sekarang    membuat pesanan lalu membuka pembayaran Midtrans (customer/pay_create.php)
 * Form langkah 1-2 dikirim ke customer/checkout_save.php.
 *
 * File gambar: assets/images/products/<foto produk>.
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/stock.php';
require_once __DIR__ . '/../includes/product_code.php';
require_once __DIR__ . '/../includes/cart.php';
require_once __DIR__ . '/../includes/order_guard.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/checkout_panel.php';
require_once __DIR__ . '/../includes/midtrans.php';
require_once __DIR__ . '/../includes/quota.php';

$categoryLabels = [
    'birthday_cake' => 'Birthday Cake',
    'kue_basah'     => 'Kue Basah',
];

// ---------- 1. Validasi parameter + data dari database ----------
$mode      = (($_GET['from'] ?? '') === 'cart') ? 'cart' : 'product';
$productId = false;
$productKey = '';   // penanda produk di alamat (kode acak), lihat includes/product_code.php
$qty       = 1;
$state     = 'ok';   // ok | invalid | notfound | unavailable | error
$product   = null;
$cartData  = null;

if ($mode === 'product') {
    $rawKey = $_GET['kue'] ?? null;

    $rawQty    = $_GET['qty'] ?? null;
    $parsedQty = is_string($rawQty)
        ? filter_var($rawQty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => ORDER_MAX_QTY]])
        : false;
    $qty = $parsedQty !== false ? $parsedQty : 1;

    if (!is_string($rawKey) || $rawKey === '') {
        $state = 'invalid';
        http_response_code(400);
    } else {
        try {
            $product = product_find($pdo, $rawKey, 'id, name, category, price, description, image, status' . stock_select($pdo));

            if ($product) {
                $productId  = (int) $product['id'];   // ID hanya dipakai di dalam server
                $productKey = product_key($product);  // yang tampil di alamat: kode acak
            }

            if (!$product) {
                $state = 'notfound';
                http_response_code(404);
            } elseif (!stock_can_buy($product)) {
                $state = 'unavailable';
            } else {
                // Jumlah dibatasi stok tersisa
                $maxQty = stock_max_qty($product, ORDER_MAX_QTY);
                $qty    = min($qty, $maxQty);
            }
        } catch (PDOException $e) {
            error_log('Gagal memuat produk untuk pemesanan: ' . $e->getMessage());
            $state = 'error';
            http_response_code(500);
        }
    }
} else {
    try {
        $cartData = cart_lines($pdo);
    } catch (PDOException $e) {
        error_log('Gagal memuat keranjang untuk pemesanan: ' . $e->getMessage());
        $state = 'error';
        http_response_code(500);
    }

    if ($state === 'ok' && empty($cartData['lines'])) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Keranjang masih kosong.'];
        header('Location: cart.php');
        exit;
    }
    if ($state === 'ok' && $cartData['selected_count'] === 0) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Centang minimal satu produk yang ingin dipesan.'];
        header('Location: cart.php');
        exit;
    }
    if ($state === 'ok' && $cartData['has_unavailable']) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Jumlah produk yang dicentang melebihi stok. Kurangi jumlahnya atau hapus centangnya.'];
        header('Location: cart.php');
        exit;
    }
}

// ---------- 2. Penjagaan akses (server-side): login wajib, admin ditolak ----------
if ($state === 'ok') {
    order_guard($mode === 'product'
        ? ['mode' => 'product', 'product_id' => (int) $productId, 'key' => $productKey, 'qty' => $qty]
        : ['mode' => 'cart']);
}

// ---------- 2b. Langkah pemesanan (tanggal, pengiriman, bayar) ----------
$coView = null;
if ($state === 'ok') {
    try {
        $co = co_order_lines($pdo, $mode === 'product'
            ? ['mode' => 'product', 'product_id' => (int) $productId, 'qty' => $qty]
            : ['mode' => 'cart']);
        $schemaReady = co_schema_ready($pdo);
    } catch (PDOException $e) {
        error_log('Gagal menyiapkan langkah pemesanan: ' . $e->getMessage());
        $state = 'error';
        http_response_code(500);
    }
}

if ($state === 'ok') {
    $needsDate  = $co['needs_date'];
    // Kuota birthday cake tiap pilihan tanggal (tanggal penuh/tutup tidak bisa dipilih)
    $quota      = [];
    $quotaError = '';
    if ($needsDate) {
        try {
            $quota = quota_status($pdo, array_keys(co_date_choices()), quota_need($co['lines']));
        } catch (PDOException $e) {
            error_log('Gagal memeriksa kuota tanggal: ' . $e->getMessage());
        }
        $picked = co_draft_date();
        if ($picked !== null && isset($quota[$picked]) && !$quota[$picked]['fits']) {
            // Tanggal yang dipilih sebelumnya sudah penuh: minta pilih ulang
            co_draft_set(['date' => null]);
            $quotaError = 'Kuota tanggal ' . co_format_date($picked) . ' sudah penuh. Pilih tanggal lain.';
        }
    }
    $dateOk     = !$needsDate || co_draft_date() !== null;
    $rates      = shipping_rates($pdo);
    $deliveryOk = co_delivery_ready($rates);
    $draftNow   = co_draft();
    // Ongkir pesanan ini (dihitung dari tabel tarif; null = belum ada pilihan pengiriman yang valid)
    $shipFee    = $deliveryOk ? shipping_fee($rates, (string) $draftNow['method'], (string) ($draftNow['district'] ?? '')) : null;
    $maxStep    = !$dateOk ? 1 : (!$deliveryOk ? 2 : 3);

    $reqStep = (isset($_GET['step']) && is_string($_GET['step'])) ? filter_var($_GET['step'], FILTER_VALIDATE_INT) : false;
    $step    = ($reqStep !== false && $reqStep >= 1 && $reqStep <= $maxStep) ? $reqStep : $maxStep;
    if (!$needsDate && $step === 1) {
        $step = 2;
    }

    // Galat/isian form dari checkout_save.php (sekali tampil)
    $coErrors = is_array($_SESSION['co_errors'] ?? null) ? $_SESSION['co_errors'] : [];
    $coOld    = is_array($_SESSION['co_old'] ?? null) ? $_SESSION['co_old'] : [];
    unset($_SESSION['co_errors'], $_SESSION['co_old']);
    if ($quotaError !== '' && empty($coErrors['date'])) {
        $coErrors['date'] = $quotaError;
    }

    $coView = [
        'mode' => $mode, 'product_id' => (int) $productId, 'key' => $productKey, 'qty' => $qty,
        'needs_date' => $needsDate, 'date_ok' => $dateOk, 'delivery_ok' => $deliveryOk,
        'step' => $step, 'max_step' => $maxStep, 'schema_ready' => $schemaReady,
        'pay_ready' => midtrans_ready(),
        'draft' => array_merge(co_draft(), $coOld), 'errors' => $coErrors,
        'lines' => $co['lines'], 'total' => $co['total'], 'store' => co_store_location(),
        'rates' => $rates, 'shipping' => $shipFee, 'quota' => $quota,
    ];
}

/** Total di ringkasan samping: bila ongkir sudah diketahui, tampilkan subtotal + ongkir + total. */
function co_summary_totals(int $itemsCents, ?array $coView): void
{
    $ship = $coView['shipping'] ?? null;
    if ($ship === null || ($coView['draft']['method'] ?? '') !== 'delivery') {
        echo '                    <p class="co-total"><span>Total</span><strong>' . e(rupiah($itemsCents / 100)) . "</strong></p>\n";
        return;
    }
    echo '                    <p class="co-total co-total--sub"><span>Subtotal</span><span>' . e(rupiah($itemsCents / 100)) . "</span></p>\n";
    echo '                    <p class="co-total co-total--sub"><span>Ongkos kirim</span><span>' . e(shipping_fee_text((int) $ship)) . "</span></p>\n";
    echo '                    <p class="co-total"><span>Total</span><strong>' . e(rupiah($itemsCents / 100 + (int) $ship)) . "</strong></p>\n";
}

// ---------- 3. Data tampilan ----------
$backUrl = ($mode === 'product' && $product) ? product_url($product) : 'cart.php';
$title   = $mode === 'product' ? 'Beli Sekarang' : 'Pemesanan';

$photo = '';
$desc  = '';
$unitCents = $totalCents = 0;
if ($state === 'ok' && $mode === 'product') {
    $photo = !empty($product['image']) ? asset_image('products/' . basename($product['image'])) : '';

    $parts = preg_split('/Detail Spesifikasi Produk:/i', str_replace(["\r\n", "\r"], "\n", (string) $product['description']), 2);
    $desc  = mb_strimwidth(trim(preg_replace('/\s+/u', ' ', (string) $parts[0])), 0, 160, '…');

    $unitCents  = (int) round(((float) $product['price']) * 100);
    $totalCents = $unitCents * $qty;
}

$pageTitle = ($state === 'ok' && $mode === 'product' ? $product['name'] . ' - ' : '') . "Pemesanan - Bian's Cake";
$pageCss   = [];
$showSiteFooter = false;   // halaman pemesanan (wajib login): footer ringkas

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar_logo.php';
?>

        <div class="container page-head">
            <a class="back-link" href="<?= e($backUrl) ?>"><?= icon('arrow-left', 'ico--sm') ?> <?= $mode === 'product' ? 'Kembali ke detail kue' : 'Kembali ke keranjang' ?></a>
            <h1 class="page-title"><?= e($title) ?></h1>
        </div>

        <div class="container">
<?php if ($state !== 'ok'): ?>
            <div class="card message-card">
                <?= icon('cake', 'ico--lg') ?>
<?php if ($state === 'invalid'): ?>
                <h2 class="message-card__title">Alamat produk tidak valid</h2>
                <p>Pilih kue dari menu untuk mulai memesan.</p>
<?php elseif ($state === 'notfound'): ?>
                <h2 class="message-card__title">Produk tidak ditemukan</h2>
                <p>Kue ini mungkin sudah tidak dijual. Lihat pilihan lainnya di menu.</p>
<?php elseif ($state === 'unavailable'): ?>
                <h2 class="message-card__title"><?= e($product['name']) ?> sedang <?= $product['status'] === 'active' ? 'habis' : 'tidak tersedia' ?></h2>
                <p>Kue ini belum bisa dipesan. Pilih kue lain atau tanyakan jadwalnya lewat WhatsApp.</p>
<?php else: ?>
                <h2 class="message-card__title">Halaman pemesanan belum dapat dimuat</h2>
                <p>Muat ulang halaman ini sebentar lagi.</p>
<?php endif; ?>
                <a class="btn" href="index.php#menu">Lihat menu</a>
            </div>
<?php else: ?>
            <div class="co-layout">
                <aside class="card co-summary" aria-labelledby="co-summary-title">
                    <h2 class="co-summary__title" id="co-summary-title">Pesananmu</h2>
<?php if ($mode === 'product'): ?>
                    <div class="co-item">
                        <span class="co-item__photo">
<?php if ($photo !== ''): ?>
                            <img src="<?= $photo ?>" alt="<?= e($product['name']) ?>">
<?php else: ?>
                            <?= icon('cake', 'ico--lg') ?>
<?php endif; ?>
                        </span>
                        <div class="co-item__info">
                            <span class="badge badge--plain"><?= e($categoryLabels[$product['category']] ?? '') ?></span>
                            <p class="co-item__name"><?= e($product['name']) ?></p>
                            <p class="co-item__price"><?= e(rupiah($product['price'])) ?> / pcs</p>
                        </div>
                    </div>
<?php if ($desc !== ''): ?>
                    <p class="co-item__desc"><?= e($desc) ?></p>
<?php endif; ?>
                    <div class="co-qty-row">
                        <span class="co-qty-row__label">Jumlah</span>
                        <div class="qty" role="group" aria-label="Jumlah">
<?php if ($qty > 1): ?>
                            <a href="<?= e(product_url($product, 'checkout.php', ['qty' => $qty - 1])) ?>" aria-label="Kurangi jumlah"><?= icon('minus', 'ico--sm') ?></a>
<?php else: ?>
                            <span class="is-off" aria-hidden="true"><?= icon('minus', 'ico--sm') ?></span>
<?php endif; ?>
                            <span class="qty__num" aria-label="Jumlah"><?= $qty ?></span>
<?php if ($qty < ($maxQty ?? ORDER_MAX_QTY)): ?>
                            <a href="<?= e(product_url($product, 'checkout.php', ['qty' => $qty + 1])) ?>" aria-label="Tambah jumlah"><?= icon('plus', 'ico--sm') ?></a>
<?php else: ?>
                            <span class="is-off" aria-hidden="true"><?= icon('plus', 'ico--sm') ?></span>
<?php endif; ?>
                        </div>
                    </div>
<?php $stockTag = stock_label($product); ?>
<?php if ($stockTag): ?>
                    <p class="co-stock <?= $stockTag['class'] ?>"><?= icon('package', 'ico--sm') ?> <?= $qty >= ($maxQty ?? ORDER_MAX_QTY) && stock_of($product) !== null ? 'Jumlah sudah sesuai stok tersisa (' . (int) stock_of($product) . ')' : e($stockTag['text']) ?></p>
<?php endif; ?>
<?php co_summary_totals($totalCents, $coView); ?>
<?php else: ?>
                    <ul class="co-lines">
<?php foreach ($cartData['lines'] as $line): ?>
<?php if (!$line['selected']) { continue; } ?>
<?php $linePhoto = $line['image'] !== '' ? asset_image('products/' . basename($line['image'])) : ''; ?>
                        <li class="co-line">
                            <span class="co-line__thumb">
<?php if ($linePhoto !== ''): ?>
                                <img src="<?= $linePhoto ?>" alt="" loading="lazy">
<?php else: ?>
                                <?= icon('cake') ?>
<?php endif; ?>
                            </span>
                            <span class="co-line__name"><?= e($line['name']) ?><small><?= (int) $line['qty'] ?> &times; <?= e(cart_money($line['unit_cents'])) ?></small></span>
                            <span class="co-line__sub"><?= e(cart_money($line['subtotal_cents'])) ?></span>
                        </li>
<?php endforeach; ?>
                    </ul>
<?php $leftInCart = count($cartData['lines']) - (int) $cartData['selected_count']; ?>
<?php if ($leftInCart > 0): ?>
                    <p class="co-left"><?= icon('bag', 'ico--sm') ?><span><?= $leftInCart ?> produk lain tidak dicentang dan tetap di keranjang. <a href="cart.php">Ubah pilihan</a></span></p>
<?php endif; ?>
<?php co_summary_totals((int) $cartData['total_cents'], $coView); ?>
<?php endif; ?>
                </aside>

                <div class="co-main">
                    <?php co_render_steps($coView); ?>
                    <?php co_render_panel($coView); ?>
                </div>
            </div>
<?php endif; ?>
        </div>

<?php if ($state === 'ok'): ?>
    <script src="<?= e($baseUrl) ?>/assets/js/checkout-flow.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/checkout-flow.js') ?>"></script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
