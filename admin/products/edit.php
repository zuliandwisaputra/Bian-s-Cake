<?php
/**
 * Admin - Edit Produk (data lama terisi otomatis).
 * Hanya admin (includes/admin_check.php). Aksi POST dilindungi token CSRF.
 * URL: admin/products/edit.php?id=<id produk>
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';

$rawId     = $_GET['id'] ?? null;
$productId = is_string($rawId)
    ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;

$state   = 'ok';   // ok | invalid | notfound | error
$product = null;

if ($productId === false) {
    $state = 'invalid';
    http_response_code(400);
} else {
    try {
        $stmt = $pdo->prepare('SELECT id, name, category, price, description, image, status' . stock_select($pdo) . ' FROM products WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $productId]);
        $product = $stmt->fetch();
        if (!$product) {
            $state = 'notfound';
            http_response_code(404);
        }
    } catch (PDOException $e) {
        error_log('Gagal memuat produk untuk diedit: ' . $e->getMessage());
        $state = 'error';
        http_response_code(500);
    }
}

$errors = [];
$values = [];

if ($state === 'ok') {
    $values = [
        'name'        => (string) $product['name'],
        'category'    => (string) $product['category'],
        'price_raw'   => (string) (int) $product['price'],
        'stock_raw'   => (string) (int) ($product['stock'] ?? 0),
        'description' => (string) $product['description'],
        'status'      => (string) $product['status'],
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $errors['general'] = 'Data yang dikirim melebihi batas ukuran server. Gunakan foto yang lebih kecil (maksimal ' . PRODUCT_MAX_UPLOAD_MB . ' MB).';
        } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
            $errors['general'] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
        } else {
            $hasStock = stock_ready($pdo);
            $values   = product_validate($_POST + ($hasStock ? [] : ['stock' => '0']), $pdo, (int) $product['id'], $errors);
            // Stok hanya disimpan bila admin mengubahnya, agar tidak menimpa stok yang baru saja
            // berkurang karena ada pesanan dibayar saat form ini sedang dibuka.
            $stockOrig    = filter_var($_POST['stock_orig'] ?? null, FILTER_VALIDATE_INT);
            $stockChanged = $hasStock && ($stockOrig === false || $values['stock'] !== $stockOrig);

            if (!$errors) {
                $newImage = product_upload_image($_FILES['photo'] ?? [], $values['name'], $errors);

                if (!$errors) {
                    $image = $newImage ?? $product['image'];   // tanpa unggahan baru, foto lama dipertahankan
                    try {
                        $stmt = $pdo->prepare(
                            'UPDATE products
                                SET name = :name, category = :category, price = :price,
                                    description = :description, image = :image, status = :status'
                                    . ($stockChanged ? ', stock = :stock' : '') . '
                              WHERE id = :id'
                        );
                        $stmt->execute(($stockChanged ? ['stock' => $values['stock']] : []) + [
                            'name'        => $values['name'],
                            'category'    => $values['category'],
                            'price'       => $values['price'],
                            'description' => $values['description'] !== '' ? $values['description'] : null,
                            'image'       => $image,
                            'status'      => $values['status'],
                            'id'          => (int) $product['id'],
                        ]);

                        admin_flash('success', 'Produk "' . $values['name'] . '" berhasil diperbarui.');
                        header('Location: index.php');
                        exit;
                    } catch (PDOException $e) {
                        error_log('Gagal memperbarui produk: ' . $e->getMessage());
                        product_delete_uploaded($newImage);
                        $errors['general'] = 'Perubahan gagal disimpan. Silakan coba lagi.';
                    }
                }
            }
        }
    }
}

$pageTitle   = "Edit Produk - Admin Bian's Cake";
$adminActive = 'products';

require __DIR__ . '/../../includes/admin_header.php';
?>
                <header class="adm-head">
                    <div>
                    <a class="back-link" href="index.php"><?= icon('arrow-left', 'ico--sm') ?> Kelola Produk</a>
                    <h1 class="adm-title">Edit Produk</h1>
                    <p class="adm-subtitle">Perubahan langsung tampil di menu setelah disimpan.</p>
                    </div>
                </header>

<?php if ($state !== 'ok'): ?>
                <div class="adm-card adm-message-card">
                    <p class="adm-message">
<?php if ($state === 'invalid'): ?>
                        Alamat produk tidak valid.
<?php elseif ($state === 'notfound'): ?>
                        Produk tidak ditemukan.
<?php else: ?>
                        Produk belum dapat dimuat. Silakan coba lagi nanti.
<?php endif; ?>
                    </p>
                    <a class="btn" href="index.php">Kembali ke daftar produk</a>
                </div>
<?php else: ?>
<?php product_form($values, $errors, [
    'action'        => 'edit.php?id=' . (int) $product['id'],
    'submit'        => 'Simpan perubahan',
    'current_image' => $product['image'],
    'stock_ready'   => stock_ready($pdo),
    'stock_orig'    => (int) ($product['stock'] ?? 0),
]); ?>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>