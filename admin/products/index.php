<?php
/**
 * Admin - Kelola Produk: daftar produk + pencarian.
 * Hanya admin (includes/admin_check.php).
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';

$q = admin_clean_query($_GET['q'] ?? '');

$sql    = 'SELECT id, name, category, price, image, status FROM products';
$params = [];
if ($q !== '') {
    $sql .= ' WHERE name LIKE :q';
    // escape karakter khusus LIKE agar % dan _ dianggap teks biasa
    $params['q'] = '%' . addcslashes($q, '\\%_') . '%';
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

$flash       = admin_flash_pull();
$pageTitle   = "Kelola Produk - Admin Bian's Cake";
$adminActive = 'products';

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
                    </form>
                    <a class="adm-add" href="create.php">
                        <?= $icon('admin-plus.svg', 'ai--plus') ?>
                        <span>Tambah</span>
                    </a>
                </div>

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
                            <tr><td colspan="7" class="adm-empty"><?= $q !== '' ? 'Produk tidak ditemukan.' : 'Belum ada produk. Klik Tambah untuk membuat produk pertama.' ?></td></tr>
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
                                <td data-label="Kategori"><?= e(PRODUCT_CATEGORIES[$product['category']] ?? '-') ?></td>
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
                                            <button class="adm-btn adm-btn--light" type="submit"><?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                        </form>

                                        <form method="post" action="delete.php" data-confirm="<?= e($confirm) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="q" value="<?= e($q) ?>">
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