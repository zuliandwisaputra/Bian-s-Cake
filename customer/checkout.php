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
 * URL: customer/checkout.php?product_id=<id>&qty=<jumlah 1-99>   (Beli Sekarang)
 *      customer/checkout.php?from=cart                           (dari keranjang)
 *
 * Langkah pemesanan (tersimpan sementara di session, divalidasi di server):
 *   1. Atur Tanggal      hanya jika ada Birthday Cake (pilihan 3 atau 7 hari dari hari ini)
 *   2. Opsi Pengiriman   diantar (hanya Kab. Indramayu) atau ambil sendiri di toko
 *   3. Bayar Sekarang    membuat pesanan lalu membuka pembayaran Midtrans (customer/pay_create.php)
 * Form langkah 1-2 dikirim ke customer/checkout_save.php.
 *
 * File gambar yang dipakai (letakkan sendiri):
 *   assets/images/products/<foto produk>   foto produk
 *   assets/images/icons/arrow-back.svg     panah putih pada tombol Kembali
 */

require_once __DIR__ . '/../includes/public_session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/cart.php';
require_once __DIR__ . '/../includes/order_guard.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/checkout_panel.php';
require_once __DIR__ . '/../includes/midtrans.php';

$categoryLabels = [
    'birthday_cake' => 'Birthday Cake',
    'kue_basah'     => 'Kue Basah',
];

// ---------- 1. Validasi parameter + data dari database ----------
$mode      = (($_GET['from'] ?? '') === 'cart') ? 'cart' : 'product';
$productId = false;
$qty       = 1;
$state     = 'ok';   // ok | invalid | notfound | unavailable | error
$product   = null;
$cartData  = null;

if ($mode === 'product') {
    $rawId     = $_GET['product_id'] ?? null;
    $productId = is_string($rawId)
        ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;

    $rawQty    = $_GET['qty'] ?? null;
    $parsedQty = is_string($rawQty)
        ? filter_var($rawQty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => ORDER_MAX_QTY]])
        : false;
    $qty = $parsedQty !== false ? $parsedQty : 1;

    if ($productId === false) {
        $state = 'invalid';
        http_response_code(400);
    } else {
        try {
            $stmt = $pdo->prepare('SELECT id, name, category, price, description, image, status FROM products WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $productId]);
            $product = $stmt->fetch();

            if (!$product) {
                $state = 'notfound';
                http_response_code(404);
            } elseif ($product['status'] !== 'active') {
                $state = 'unavailable';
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
    if ($state === 'ok' && $cartData['has_unavailable']) {
        $_SESSION['flash'] = ['type' => 'error', 'message' => 'Ada produk yang tidak tersedia. Hapus produk tersebut dari keranjang sebelum melanjutkan.'];
        header('Location: cart.php');
        exit;
    }
}

// ---------- 2. Penjagaan akses (server-side): login wajib, admin ditolak ----------
if ($state === 'ok') {
    order_guard($mode === 'product'
        ? ['mode' => 'product', 'product_id' => (int) $productId, 'qty' => $qty]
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
    $dateOk     = !$needsDate || co_draft_date() !== null;
    $deliveryOk = co_delivery_ready();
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

    $coView = [
        'mode' => $mode, 'product_id' => (int) $productId, 'qty' => $qty,
        'needs_date' => $needsDate, 'date_ok' => $dateOk, 'delivery_ok' => $deliveryOk,
        'step' => $step, 'max_step' => $maxStep, 'schema_ready' => $schemaReady,
        'pay_ready' => midtrans_ready(),
        'draft' => array_merge(co_draft(), $coOld), 'errors' => $coErrors,
        'lines' => $co['lines'], 'total' => $co['total'], 'store' => co_store_location(),
    ];
}

// ---------- 3. Data tampilan ----------
$backUrl = ($mode === 'product' && $productId !== false) ? 'product_detail.php?id=' . (int) $productId : 'cart.php';
$backImg = asset_image('icons/arrow-back.svg');
$title   = $mode === 'product' ? 'Beli Sekarang' : 'Pemesanan';

$photo = '';
$desc  = '';
$unitCents = $totalCents = 0;
if ($state === 'ok' && $mode === 'product') {
    $photo = !empty($product['image']) ? asset_image('products/' . basename($product['image'])) : '';

    $parts = preg_split('/Detail Spesifikasi Produk:/i', str_replace(["\r\n", "\r"], "\n", (string) $product['description']), 2);
    $desc  = mb_strimwidth(trim(preg_replace('/\s+/u', ' ', (string) $parts[0])), 0, 260, '…');

    $unitCents  = (int) round(((float) $product['price']) * 100);
    $totalCents = $unitCents * $qty;
}

$pageTitle = ($state === 'ok' && $mode === 'product' ? $product['name'] . ' - ' : '') . "Pemesanan - Bian's Cake";
$pageCss   = ['customer.css', 'subpage.css', 'checkout.css', 'checkout-flow.css'];
$showSiteFooter = false;   // halaman pemesanan (wajib login): tanpa footer publik

require __DIR__ . '/../includes/header.php';
require __DIR__ . '/../includes/navbar_logo.php';
?>

    <div class="sub-topbar">
        <a class="sub-back" href="<?= e($backUrl) ?>">
            <span class="sub-back__pill">
                <span>Kembali</span>
                <span class="sub-back__icon" aria-hidden="true">
<?php if ($backImg !== ''): ?>
                    <img src="<?= $backImg ?>" alt="">
<?php else: ?>
                    &larr;
<?php endif; ?>
                </span>
            </span>
        </a>
        <h1 class="sub-title"><?= e($title) ?></h1>
    </div>

    <section class="sub-panel" aria-label="Pemesanan">
<?php if ($state !== 'ok'): ?>
        <div class="sub-card sub-card--message">
            <p class="sub-message">
<?php if ($state === 'invalid'): ?>
                Alamat produk tidak valid.
<?php elseif ($state === 'notfound'): ?>
                Produk tidak ditemukan.
<?php elseif ($state === 'unavailable'): ?>
                Maaf, <?= e($product['name']) ?> sedang tidak tersedia dan tidak dapat dipesan.
<?php else: ?>
                Halaman pemesanan belum dapat dimuat. Silakan coba lagi nanti.
<?php endif; ?>
            </p>
            <a class="sub-link-btn" href="index.php">Lihat Katalog</a>
        </div>

<?php elseif ($mode === 'product'): ?>
        <article class="sub-card co-card">
            <div class="co-grid">
                <div class="co-photo">
<?php if ($photo !== ''): ?>
                    <img src="<?= $photo ?>" alt="<?= e($product['name']) ?>">
<?php endif; ?>
                </div>

                <div class="co-info">
                    <span class="co-category"><?= e($categoryLabels[$product['category']] ?? '') ?></span>
                    <h2 class="co-name"><?= e($product['name']) ?></h2>
                    <p class="co-price"><?= e(rupiah($product['price'])) ?></p>
<?php if ($desc !== ''): ?>
                    <p class="co-desc"><?= e($desc) ?></p>
<?php endif; ?>

                    <div class="co-qty-row">
                        <div class="co-qty" role="group" aria-label="Jumlah">
<?php if ($qty > 1): ?>
                            <a class="co-qty__btn" href="checkout.php?product_id=<?= (int) $product['id'] ?>&amp;qty=<?= $qty - 1 ?>" aria-label="Kurangi jumlah">&minus;</a>
<?php else: ?>
                            <span class="co-qty__btn is-off" aria-hidden="true">&minus;</span>
<?php endif; ?>
                            <span class="co-qty__num" aria-label="Jumlah"><?= $qty ?></span>
<?php if ($qty < ORDER_MAX_QTY): ?>
                            <a class="co-qty__btn" href="checkout.php?product_id=<?= (int) $product['id'] ?>&amp;qty=<?= $qty + 1 ?>" aria-label="Tambah jumlah">+</a>
<?php else: ?>
                            <span class="co-qty__btn is-off" aria-hidden="true">+</span>
<?php endif; ?>
                        </div>
                        <p class="co-total">Total <strong><?= e(rupiah($totalCents / 100)) ?></strong></p>
                    </div>

                    <?php co_render_steps($coView); ?>
                </div>
            </div>
        </article>

<?php else: ?>
        <article class="sub-card co-card co-card--cart">
            <h2 class="co-heading">Ringkasan Pesanan</h2>

            <ul class="co-lines">
<?php foreach ($cartData['lines'] as $line): ?>
<?php $linePhoto = $line['image'] !== '' ? asset_image('products/' . basename($line['image'])) : ''; ?>
                <li class="co-line">
                    <div class="co-line__thumb">
<?php if ($linePhoto !== ''): ?>
                        <img src="<?= $linePhoto ?>" alt="<?= e($line['name']) ?>" loading="lazy">
<?php endif; ?>
                    </div>
                    <div class="co-line__name"><?= e($line['name']) ?></div>
                    <div class="co-line__qty"><?= (int) $line['qty'] ?> &times; <?= e(cart_money($line['unit_cents'])) ?></div>
                    <div class="co-line__sub"><?= e(cart_money($line['subtotal_cents'])) ?></div>
                </li>
<?php endforeach; ?>
            </ul>

            <p class="co-total co-total--cart">Total <strong><?= e(cart_money($cartData['total_cents'])) ?></strong></p>

            <?php co_render_steps($coView); ?>
        </article>
<?php endif; ?>
<?php if ($state === 'ok'): ?>
<?php co_render_panel($coView); ?>
<?php endif; ?>
    </section>

<?php if ($state === 'ok'): ?>
    <script src="<?= e($baseUrl) ?>/assets/js/checkout-flow.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/js/checkout-flow.js') ?>"></script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
