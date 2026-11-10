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

$sql    = 'SELECT id, name, category, price, image, status FROM products';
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
$adminExtraCss = ['admin-products.css'];

require __DIR__ . '/../../includes/admin_header.php';
?>
                <header class="adm-head">
                    <h1 class="adm-title">Kelola Produk</h1>
                    <p class="adm-subtitle">Kelola produk kue yang tersedia di Bian’s Cake</p>
                </header>

<?php if ($flash): ?>
                <p class="adm-alert is-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>" role="status"><?= e($flash['message']) ?></p>
<?php endif; ?>

                <div class="adm-toolbar">
                    <form class="adm-search" method="get" action="index.php" role="search">
                        <button type="submit" aria-label="Cari"><?= $icon('admin-search.svg') ?></button>
                        <label class="sr-only" for="q">Cari nama produk</label>
                        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="Cari nama produk..." maxlength="100" autocomplete="off">
<?php if ($category !== ''): ?>
                        <input type="hidden" name="kategori" value="<?= e($category) ?>">
<?php endif; ?>
                    </form>
                    <a class="adm-add" href="create.php">
                        <?= $icon('admin-plus.svg', 'ai--plus') ?>
                        <span>Tambah</span>
                    </a>
                </div>

                <nav class="adm-cats" aria-label="Filter kategori">
<?php foreach (['' => 'Semua'] + PRODUCT_CATEGORIES as $key => $label): ?>
                    <a class="adm-cat<?= $category === $key ? ' is-active' : '' ?>" href="<?= e(admin_list_url($q, $key)) ?>"<?= $category === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?> <span><?= (int) ($counts[$key] ?? 0) ?></span></a>
<?php endforeach; ?>
                </nav>

                <div class="adm-table-wrap">
                    <table class="adm-table">
                        <colgroup>
                            <col style="width:6%"><col style="width:12%"><col style="width:22%"><col style="width:13%">
                            <col style="width:13%"><col style="width:12%"><col style="width:22%">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">Gambar</th>
                                <th scope="col">Nama Produk</th>
                                <th scope="col">Kategori</th>
                                <th scope="col">Harga</th>
                                <th scope="col">Status</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
<?php if ($loadError): ?>
                            <tr><td colspan="7" class="adm-empty">Daftar produk belum dapat dimuat. Silakan coba lagi nanti.</td></tr>
<?php elseif (empty($products)): ?>
                            <tr><td colspan="7" class="adm-empty"><?= ($q !== '' || $category !== '') ? 'Produk tidak ditemukan.' : 'Belum ada produk. Klik Tambah untuk membuat produk pertama.' ?></td></tr>
<?php else: ?>
<?php foreach ($products as $i => $product): ?>
<?php
    $isActive = $product['status'] === 'active';
    $photo    = !empty($product['image']) ? asset_image('products/' . basename($product['image'])) : '';
    $confirm  = 'Hapus produk "' . $product['name'] . '"? Jika produk sudah punya riwayat pesanan, produk hanya dinonaktifkan dan tidak dihapus.';
?>
                            <tr class="<?= $isActive ? '' : 'is-off' ?>">
                                <td data-label="No"><?= $i + 1 ?></td>
                                <td data-label="Gambar">
                                    <div class="adm-thumb">
<?php if ($photo !== ''): ?>
                                        <img src="<?= $photo ?>" alt="<?= e($product['name']) ?>" loading="lazy">
<?php endif; ?>
                                    </div>
                                </td>
                                <td data-label="Nama Produk" class="adm-name"><?= e($product['name']) ?></td>
                                <td data-label="Kategori"><span class="adm-cat-badge is-<?= $product['category'] === 'birthday_cake' ? 'birthday' : 'basah' ?>"><?= e(PRODUCT_CATEGORIES[$product['category']] ?? '-') ?></span></td>
                                <td data-label="Harga"><?= e(rupiah($product['price'])) ?></td>
                                <td data-label="Status">
                                    <span class="adm-badge<?= $isActive ? '' : ' is-off' ?>"><?= $isActive ? 'Tersedia' : 'Nonaktif' ?></span>
                                </td>
                                <td data-label="Aksi">
                                    <div class="adm-actions">
                                        <a class="adm-btn adm-btn--light" href="edit.php?id=<?= (int) $product['id'] ?>">Edit</a>

                                        <form method="post" action="status.php">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="action" value="<?= $isActive ? 'deactivate' : 'activate' ?>">
                                            <input type="hidden" name="q" value="<?= e($q) ?>">
                                            <input type="hidden" name="kategori" value="<?= e($category) ?>">
                                            <button class="adm-btn adm-btn--light" type="submit"><?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                        </form>

                                        <form method="post" action="delete.php" data-confirm="<?= e($confirm) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="q" value="<?= e($q) ?>">
                                            <input type="hidden" name="kategori" value="<?= e($category) ?>">
                                            <button class="adm-btn adm-btn--dark" type="submit">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
<?php endforeach; ?>
<?php endif; ?>
                        </tbody>
                    </table>
                </div>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>