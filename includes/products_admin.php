<?php
/**
 * Fungsi bantu pengelolaan produk (khusus admin).
 * Dipakai oleh admin/products/*.php.
 *
 * Foto produk disimpan di assets/images/products/ dengan nama acak yang aman;
 * nama file itu disimpan di kolom products.image.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/icons.php';

require_once __DIR__ . '/stock.php';

const PRODUCT_MAX_STOCK = 99999;

const PRODUCT_CATEGORIES = [
    'birthday_cake' => 'Birthday Cake',
    'kue_basah'     => 'Kue Basah',
];

const PRODUCT_STATUSES = [
    'active'   => 'Tersedia',
    'inactive' => 'Tidak tersedia',
];

const PRODUCT_MAX_UPLOAD_MB    = 5;                                  // batas foto produk (MB)
const PRODUCT_MAX_UPLOAD_BYTES = PRODUCT_MAX_UPLOAD_MB * 1024 * 1024;
const PRODUCT_MAX_PRICE        = 1000000000;        // Rp 1.000.000.000
const PRODUCT_MAX_DESCRIPTION  = 5000;              // karakter

/** Folder penyimpanan foto produk. */
function product_image_dir(): string
{
    return dirname(__DIR__) . '/assets/images/products';
}

/** Hapus file foto yang baru saja diunggah (dipakai bila penyimpanan ke database gagal). */
function product_delete_uploaded(?string $filename): void
{
    if ($filename === null || $filename === '') {
        return;
    }
    $path = product_image_dir() . '/' . basename($filename);
    if (is_file($path)) {
        @unlink($path);
    }
}

/** "Pink Cutie!" -> "pink-cutie" (aman untuk nama file). */
function product_slug(string $name): string
{
    $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;
    $slug  = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
    $slug  = substr($slug, 0, 40);

    return $slug !== '' ? $slug : 'produk';
}

/**
 * Ubah isian harga menjadi angka bulat rupiah.
 * Diterima: 300000, 300.000, Rp 300.000. Ditolak: huruf, minus, koma, nol, terlalu besar.
 */
function product_parse_price(string $raw): ?int
{
    $raw = trim((string) preg_replace('/^Rp\.?\s*/i', '', trim($raw)));

    if (preg_match('/^\d+$/', $raw) !== 1 && preg_match('/^\d{1,3}(\.\d{3})+$/', $raw) !== 1) {
        return null;
    }

    $digits = str_replace('.', '', $raw);
    if (strlen($digits) > 10) {
        return null;
    }

    $value = (int) $digits;

    return ($value >= 1 && $value <= PRODUCT_MAX_PRICE) ? $value : null;
}

/**
 * Validasi isian form produk.
 * Mengembalikan nilai bersih; pesan kesalahan ditambahkan ke $errors[field].
 * $ignoreId = id produk yang sedang diedit (0 untuk produk baru).
 */
function product_validate(array $post, PDO $pdo, int $ignoreId, array &$errors): array
{
    $text = static fn(string $key): string => is_string($post[$key] ?? null) ? $post[$key] : '';

    // Nama
    $rawName = $text('name');
    $name    = '';
    if (!mb_check_encoding($rawName, 'UTF-8')) {
        $errors['name'] = 'Nama produk berisi karakter yang tidak valid.';
    } else {
        $name = trim((string) preg_replace('/\s+/u', ' ', $rawName));
        $len  = mb_strlen($name);
        if ($len < 2 || $len > 150) {
            $errors['name'] = 'Nama produk harus 2 sampai 150 karakter.';
        } elseif (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            $errors['name'] = 'Nama produk berisi karakter yang tidak valid.';
        }
    }

    // Kategori
    $category = $text('category');
    if (!isset(PRODUCT_CATEGORIES[$category])) {
        $errors['category'] = 'Pilih kategori yang tersedia.';
    }

    // Harga
    $priceRaw = $text('price');
    $price    = product_parse_price($priceRaw);
    if ($price === null) {
        $errors['price'] = 'Harga harus berupa angka bulat rupiah, antara 1 dan 1.000.000.000 (contoh: 300000 atau 300.000).';
    }

    // Stok (angka bulat 0..PRODUCT_MAX_STOCK; 0 = habis)
    $stockRaw = trim($text('stock'));
    $stockNum = str_replace(['.', ' '], '', $stockRaw);
    $stock    = null;
    if (preg_match('/^\d{1,6}$/', $stockNum) === 1 && (int) $stockNum <= PRODUCT_MAX_STOCK) {
        $stock = (int) $stockNum;
    } else {
        $errors['stock'] = 'Stok harus angka bulat 0 sampai ' . number_format(PRODUCT_MAX_STOCK, 0, ',', '.') . ' (0 = habis).';
    }

    // Deskripsi
    $description = str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $text('description'));
    $description = trim($description);
    if (!mb_check_encoding($description, 'UTF-8')) {
        $errors['description'] = 'Deskripsi berisi karakter yang tidak valid.';
    } elseif (mb_strlen($description) > PRODUCT_MAX_DESCRIPTION) {
        $errors['description'] = 'Deskripsi maksimal ' . PRODUCT_MAX_DESCRIPTION . ' karakter.';
    }

    // Status
    $status = $text('status');
    if (!isset(PRODUCT_STATUSES[$status])) {
        $errors['status'] = 'Pilih status yang tersedia.';
    }

    // Cegah produk ganda (nama + kategori sama)
    if (!isset($errors['name']) && !isset($errors['category'])) {
        try {
            $stmt = $pdo->prepare('SELECT id FROM products WHERE name = :name AND category = :category AND id <> :id LIMIT 1');
            $stmt->execute(['name' => $name, 'category' => $category, 'id' => $ignoreId]);
            if ($stmt->fetch()) {
                $errors['name'] = 'Produk dengan nama dan kategori yang sama sudah ada.';
            }
        } catch (PDOException $e) {
            error_log('Gagal memeriksa duplikat produk: ' . $e->getMessage());
            $errors['general'] = 'Terjadi kesalahan pada server. Silakan coba lagi.';
        }
    }

    return [
        'name'        => $name,
        'category'    => $category,
        'price_raw'   => $priceRaw,
        'price'       => $price,
        'stock_raw'   => $stockRaw,
        'stock'       => $stock,
        'description' => $description,
        'status'      => $status,
    ];
}

/**
 * Validasi dan simpan foto produk dari $_FILES['photo'].
 * Mengembalikan nama file baru, atau null jika tidak ada unggahan / tidak valid
 * (alasannya dicatat di $errors['photo']).
 * Yang diterima: JPG, PNG, WebP asli (dicek isi file, bukan nama atau tipe kiriman
 * browser), maksimal PRODUCT_MAX_UPLOAD_MB (5 MB), 50-6000 piksel. Nama file dibuat acak oleh server.
 */
function product_upload_image(array $file, string $productName, array &$errors): ?string
{
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    if ($code === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        $errors['photo'] = 'Ukuran foto melebihi batas. Maksimal ' . PRODUCT_MAX_UPLOAD_MB . ' MB.';
        return null;
    }
    if ($code !== UPLOAD_ERR_OK) {
        $errors['photo'] = 'Foto gagal diunggah. Silakan coba lagi.';
        return null;
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        $errors['photo'] = 'Berkas foto tidak valid.';
        return null;
    }

    $size = (int) @filesize($tmp);
    if ($size <= 0) {
        $errors['photo'] = 'Berkas foto kosong.';
        return null;
    }
    if ($size > PRODUCT_MAX_UPLOAD_BYTES) {
        $errors['photo'] = 'Ukuran foto melebihi batas. Maksimal ' . PRODUCT_MAX_UPLOAD_MB . ' MB.';
        return null;
    }

    $allowed = [
        IMAGETYPE_JPEG => ['image/jpeg', 'jpg'],
        IMAGETYPE_PNG  => ['image/png', 'png'],
    ];
    if (defined('IMAGETYPE_WEBP')) {
        $allowed[IMAGETYPE_WEBP] = ['image/webp', 'webp'];
    }

    $info = @getimagesize($tmp);
    if ($info === false || !isset($allowed[$info[2]])) {
        $errors['photo'] = 'File harus berupa gambar JPG, PNG, atau WebP yang valid.';
        return null;
    }

    [$mime, $ext] = $allowed[$info[2]];

    if (function_exists('finfo_open')) {
        $finfo    = finfo_open(FILEINFO_MIME_TYPE);
        $detected = $finfo ? finfo_file($finfo, $tmp) : false;
        if ($finfo) {
            finfo_close($finfo);
        }
        if ($detected !== false && $detected !== $mime) {
            $errors['photo'] = 'File harus berupa gambar JPG, PNG, atau WebP yang valid.';
            return null;
        }
    }

    if ($info[0] < 50 || $info[1] < 50 || $info[0] > 6000 || $info[1] > 6000) {
        $errors['photo'] = 'Dimensi foto harus antara 50 dan 6000 piksel.';
        return null;
    }

    $dir = product_image_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $errors['photo'] = 'Folder foto produk tidak dapat dibuat di server.';
        return null;
    }
    if (!is_writable($dir)) {
        $errors['photo'] = 'Folder foto produk tidak dapat ditulis oleh server.';
        return null;
    }

    $filename = product_slug($productName) . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($tmp, $dir . '/' . $filename)) {
        $errors['photo'] = 'Foto tidak dapat disimpan di server.';
        return null;
    }
    @chmod($dir . '/' . $filename, 0644);

    return $filename;
}

/** Pesan sekali tampil untuk halaman admin. */
function admin_flash(string $type, string $message): void
{
    $_SESSION['admin_flash'] = ['type' => $type === 'success' ? 'success' : 'error', 'message' => $message];
}

function admin_flash_pull(): ?array
{
    $flash = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);

    return is_array($flash) ? $flash : null;
}

/** Ambil kata pencarian dari input (maks 100 karakter). */
function admin_clean_query($value): string
{
    return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
}

/** Alamat daftar produk, mempertahankan kata pencarian. */
function admin_list_url(string $q = '', string $category = ''): string
{
    $parts = [];
    if ($q !== '') {
        $parts[] = 'q=' . rawurlencode($q);
    }
    if (isset(PRODUCT_CATEGORIES[$category])) {
        $parts[] = 'kategori=' . rawurlencode($category);
    }
    return 'index.php' . ($parts ? '?' . implode('&', $parts) : '');
}

/** Kategori dari parameter (kosong jika bukan salah satu kategori yang dikenal). */
function admin_clean_category($raw): string
{
    return (is_string($raw) && isset(PRODUCT_CATEGORIES[$raw])) ? $raw : '';
}

/**
 * Cetak formulir produk (dipakai create.php dan edit.php).
 * $values : nilai isian (name, category, price_raw, description, status)
 * $errors : pesan kesalahan per kolom
 * $opts   : action, submit, current_image (nama file foto saat ini atau null)
 */
function product_form(array $values, array $errors, array $opts): void
{
    $currentImage = !empty($opts['current_image']) ? asset_image('products/' . basename($opts['current_image'])) : '';
    $field = static fn(string $k): string => isset($errors[$k]) ? '<p class="field-error" id="err-' . $k . '">' . icon('alert', 'ico--sm') . e($errors[$k]) . '</p>' : '';
    $inv   = static fn(string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . $k . '"' : '';
    ?>
    <form class="adm-form" method="post" action="<?= e($opts['action']) ?>" enctype="multipart/form-data" novalidate data-product-form>
        <?= csrf_field() ?>

<?php if (!empty($errors['general'])): ?>
        <p class="alert alert--error adm-form__full" role="alert"><?= icon('alert') ?><span><?= e($errors['general']) ?></span></p>
<?php endif; ?>

        <section class="adm-card adm-form__main" aria-label="Data produk">
            <div class="field">
                <label for="name">Nama produk</label>
                <input type="text" id="name" name="name" value="<?= e($values['name']) ?>" maxlength="150" required<?= $inv('name') ?>>
                <?= $field('name') ?>
            </div>

            <div class="adm-form__row">
                <div class="field">
                    <label for="category">Kategori</label>
                    <select id="category" name="category" required<?= $inv('category') ?>>
<?php foreach (PRODUCT_CATEGORIES as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= $values['category'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                    </select>
                    <?= $field('category') ?>
                </div>

                <div class="field">
                    <label for="price">Harga (Rp)</label>
                    <input type="text" id="price" name="price" value="<?= e($values['price_raw']) ?>" inputmode="numeric" autocomplete="off" placeholder="300000" required<?= $inv('price') ?>>
                    <?= $field('price') ?>
                </div>
            </div>

<?php if (empty($opts['stock_ready'])): ?>
            <p class="alert alert--info" role="status"><?= icon('alert') ?><span>Kolom <strong>Stok</strong> belum aktif karena database belum diperbarui. Jalankan <strong>database/update_database.sql</strong> di HeidiSQL (klik database bians_cake &rarr; File &rarr; Load SQL file &rarr; F9), lalu muat ulang halaman ini.</span></p>
<?php else: ?>
            <div class="field adm-stock-field">
                <label for="stock">Stok</label>
                <input type="text" id="stock" name="stock" value="<?= e($values['stock_raw']) ?>" inputmode="numeric" autocomplete="off" maxlength="6" placeholder="10" required<?= $inv('stock') ?>>
<?php if (isset($opts['stock_orig'])): ?>
                <input type="hidden" name="stock_orig" value="<?= (int) $opts['stock_orig'] ?>">
<?php endif; ?>
<?php if (!isset($errors['stock'])): ?>
                <p class="field-hint">Berkurang otomatis saat pesanan dibayar. Isi 0 bila habis; pembeli tidak bisa memesan melebihi stok.</p>
<?php endif; ?>
                <?= $field('stock') ?>
            </div>
<?php endif; ?>

            <div class="field">
                <label for="description">Deskripsi</label>
                <textarea id="description" name="description" rows="9" maxlength="<?= PRODUCT_MAX_DESCRIPTION ?>"<?= $inv('description') ?>><?= e($values['description']) ?></textarea>
                <p class="field-hint">Pisahkan paragraf dengan baris kosong. Untuk blok spesifikasi di halaman detail, mulai dengan baris <strong>Detail Spesifikasi Produk:</strong></p>
                <?= $field('description') ?>
            </div>

            <fieldset class="field adm-status">
                <legend class="field-label">Status</legend>
<?php foreach (PRODUCT_STATUSES as $key => $label): ?>
                <label class="adm-radio">
                    <input type="radio" name="status" value="<?= e($key) ?>"<?= $values['status'] === $key ? ' checked' : '' ?>>
                    <span><?= e($label) ?></span>
                </label>
<?php endforeach; ?>
                <?= $field('status') ?>
            </fieldset>
        </section>

        <div class="adm-form__aside">
        <section class="adm-card adm-form__side" aria-label="Foto produk">
            <p class="field-label">Foto produk</p>
<?php if ($currentImage !== ''): ?>
            <div class="adm-preview" data-preview>
                <img src="<?= $currentImage ?>" alt="Foto saat ini" data-preview-img>
            </div>
<?php else: ?>
            <div class="adm-preview is-empty" data-preview>
                <img src="" alt="Pratinjau foto" data-preview-img hidden>
                <span class="adm-preview__empty"><?= icon('image', 'ico--lg') ?>Belum ada foto</span>
            </div>
<?php endif; ?>
            <label class="sr-only" for="photo"><?= $currentImage !== '' ? 'Ganti foto' : 'Pilih foto' ?></label>
            <input class="adm-upload" type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" data-max-bytes="<?= PRODUCT_MAX_UPLOAD_BYTES ?>"<?= $inv('photo') ?>>
            <p class="field-hint">JPG, PNG, atau WebP. Maksimal <?= PRODUCT_MAX_UPLOAD_MB ?> MB. Rasio 4:5 (potret) paling pas.<?= $currentImage !== '' ? ' Biarkan kosong untuk memakai foto saat ini.' : '' ?></p>
            <?= $field('photo') ?>
        </section>
        </div>

        <div class="adm-form__buttons adm-form__full">
            <a class="btn btn--ghost" href="index.php">Batal</a>
            <button class="btn" type="submit"><?= e($opts['submit']) ?></button>
        </div>
    </form>
<?php
}
