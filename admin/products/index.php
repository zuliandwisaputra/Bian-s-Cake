<?php
/**
 * Admin - Kelola Produk: daftar produk + pencarian.
 * Hanya admin (includes/admin_check.php).
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';

$q        = admin_clean_query($_GET['q'] ?? '');
$category = admin_clean_category($_GET['kategori'] ?? '');

$sql    = 'SELECT id, name, category, price, image, status' . stock_select($pdo) . ' FROM products';
$where  = [];
$params = [];
if ($q !== '') {
    $where[] = 'name LIKE :q';
    // escape karakter khusus LIKE agar % dan _ dianggap teks biasa
    $params['q'] = '%' . addcslashes($q, '\\%_') . '%';
}
if ($category !== '') {
    $where[] = 'category = :cat';
    $params['cat'] = $category;
}
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY id DESC';

$products  = [];
$loadError = false;
try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Gagal memuat daftar produk admin: ' . $e->getMessage());
    $loadError = true;
}

// Jumlah produk per kategori (mengikuti kata kunci pencarian) untuk tombol filter
$counts = ['' => 0];
foreach (PRODUCT_CATEGORIES as $key => $label) {
    $counts[$key] = 0;
}
try {
    $cSql = 'SELECT category, COUNT(*) AS n FROM products' . ($q !== '' ? ' WHERE name LIKE :q' : '') . ' GROUP BY category';
    $cStmt = $pdo->prepare($cSql);
    $cStmt->execute($q !== '' ? ['q' => $params['q']] : []);
    foreach ($cStmt->fetchAll() as $row) {
        if (isset($counts[$row['category']])) {
            $counts[$row['category']] = (int) $row['n'];
            $counts['']              += (int) $row['n'];
        }
    }
} catch (PDOException $e) {
    error_log('Gagal menghitung kategori produk: ' . $e->getMessage());
}

$flash       = admin_flash_pull();
$pageTitle   = "Kelola Produk - Admin Bian's Cake";
$adminActive = 'products';

require __DIR__ . '/../../includes/admin_header.php';
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Kelola Produk</h1>
                    <p class="adm-subtitle">Tambah, ubah, atau nonaktifkan kue yang tampil di menu.</p>
                </div>
                <div class="adm-head__actions">
                    <a class="btn" href="create.php"><?= icon('plus') ?> Tambah produk</a>
                </div>
            </header>

<?php if (!stock_ready($pdo)): ?>
            <p class="alert alert--info adm-flash" role="status"><?= icon('alert') ?><span>Kolom <strong>Stok</strong> belum aktif karena database belum diperbarui. Jalankan <strong>database/update_database.sql</strong> di HeidiSQL (klik database bians_cake &rarr; File &rarr; Load SQL file &rarr; F9), lalu muat ulang halaman ini.</span></p>
<?php endif; ?>
<?php if ($flash): ?>
            <p class="alert <?= $flash['type'] === 'success' ? 'alert--ok' : 'alert--error' ?> adm-flash" role="status"><?= icon($flash['type'] === 'success' ? 'check-circle' : 'alert') ?><span><?= e($flash['message']) ?></span></p>
<?php endif; ?>

            <section class="adm-card">
                <div class="adm-toolbar">
                    <nav class="adm-tabs" aria-label="Filter kategori">
<?php foreach (['' => 'Semua'] + PRODUCT_CATEGORIES as $key => $label): ?>
                        <a class="adm-tabs__item<?= $category === $key ? ' is-active' : '' ?>" href="<?= e(admin_list_url($q, $key)) ?>"<?= $category === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> <span class="adm-tabs__count"><?= (int) ($counts[$key] ?? 0) ?></span></a>
<?php endforeach; ?>
                    </nav>
                    <form class="adm-search" method="get" action="index.php" role="search">
                        <label class="sr-only" for="q">Cari nama produk</label>
                        <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Cari nama produk…" maxlength="100" autocomplete="off">
<?php if ($category !== ''): ?>
                        <input type="hidden" name="kategori" value="<?= e($category) ?>">
<?php endif; ?>
                        <button type="submit" aria-label="Cari"><?= icon('search') ?></button>
                    </form>
                </div>

                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th scope="col">Produk</th>
                                <th scope="col">Kategori</th>
                                <th scope="col">Harga</th>
<?php if (stock_ready($pdo)): ?>
                                <th scope="col">Stok</th>
<?php endif; ?>
                                <th scope="col">Status</th>
                                <th scope="col"><span class="sr-only">Aksi</span></th>
                            </tr>
                        </thead>
                        <tbody>
<?php if ($loadError): ?>
                            <tr><td colspan="6" class="adm-empty">Daftar produk belum dapat dimuat. Muat ulang halaman ini sebentar lagi.</td></tr>
<?php elseif (empty($products)): ?>
                            <tr><td colspan="6" class="adm-empty"><?= ($q !== '' || $category !== '') ? 'Tidak ada produk yang cocok dengan pencarian atau filter ini.' : 'Belum ada produk. Tekan "Tambah produk" untuk membuat produk pertama.' ?></td></tr>
<?php else: ?>
<?php foreach ($products as $i => $product): ?>
<?php
    $isActive = $product['status'] === 'active';
    $photo    = !empty($product['image']) ? asset_image('products/' . basename($product['image'])) : '';
    $confirm  = 'Hapus produk "' . $product['name'] . '"? Jika produk sudah punya riwayat pesanan, produk hanya dinonaktifkan dan tidak dihapus.';
?>
                            <tr class="<?= $isActive ? '' : 'is-off' ?>">
                                <td data-label="Produk">
                                    <div class="adm-product">
                                        <span class="adm-thumb">
<?php if ($photo !== ''): ?>
                                            <img src="<?= $photo ?>" alt="" loading="lazy">
<?php else: ?>
                                            <?= icon('image') ?>
<?php endif; ?>
                                        </span>
                                        <span class="adm-name"><?= e($product['name']) ?></span>
                                    </div>
                                </td>
                                <td data-label="Kategori"><span class="badge badge--plain<?= $product['category'] === 'kue_basah' ? ' badge--wait' : '' ?>"><?= e(PRODUCT_CATEGORIES[$product['category']] ?? '-') ?></span></td>
                                <td data-label="Harga" class="adm-money"><?= e(rupiah($product['price'])) ?></td>
<?php if (stock_ready($pdo)): ?>
<?php $st = (int) $product['stock']; ?>
                                <td data-label="Stok"><span class="badge <?= $st <= 0 ? 'badge--danger' : ($st <= STOCK_LOW ? 'badge--wait' : 'badge--plain') ?>"><?= $st <= 0 ? 'Habis' : ($st <= STOCK_LOW ? 'Sisa ' . $st : $st) ?></span></td>
<?php endif; ?>
                                <td data-label="Status"><span class="badge <?= $isActive ? 'badge--ok' : 'badge--off' ?>"><?= $isActive ? 'Tersedia' : 'Nonaktif' ?></span></td>
                                <td data-label="Aksi" class="adm-cell-action">
                                    <div class="adm-actions">
                                        <a class="btn btn--sm btn--ghost" href="edit.php?id=<?= (int) $product['id'] ?>"><?= icon('pencil', 'ico--sm') ?> Edit</a>

                                        <form method="post" action="status.php">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="action" value="<?= $isActive ? 'deactivate' : 'activate' ?>">
                                            <input type="hidden" name="q" value="<?= e($q) ?>">
                                            <input type="hidden" name="kategori" value="<?= e($category) ?>">
                                            <button class="btn btn--sm btn--ghost" type="submit"><?= icon($isActive ? 'eye-off' : 'eye', 'ico--sm') ?> <?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                        </form>

                                        <form method="post" action="delete.php" data-confirm="<?= e($confirm) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="q" value="<?= e($q) ?>">
                                            <input type="hidden" name="kategori" value="<?= e($category) ?>">
                                            <button class="btn btn--sm btn--danger" type="submit" aria-label="Hapus <?= e($product['name']) ?>" title="Hapus"><?= icon('trash', 'ico--sm') ?></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
<?php endforeach; ?>
<?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>
