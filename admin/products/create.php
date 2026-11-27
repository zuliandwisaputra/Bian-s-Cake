<?php
/**
 * Admin - Tambah Produk.
 * Hanya admin (includes/admin_check.php). Aksi POST dilindungi token CSRF.
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';
require_once __DIR__ . '/../../includes/product_code.php';

$errors = [];
$values = ['name' => '', 'category' => 'birthday_cake', 'price_raw' => '', 'stock_raw' => '10', 'description' => '', 'status' => 'active'];
$hasStock = stock_ready($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errors['general'] = 'Data yang dikirim melebihi batas ukuran server. Gunakan foto yang lebih kecil (maksimal ' . PRODUCT_MAX_UPLOAD_MB . ' MB).';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $values = product_validate($_POST + ($hasStock ? [] : ['stock' => '0']), $pdo, 0, $errors);

        if (!$errors) {
            // Foto baru disimpan hanya setelah isian lain lolos validasi
            $image = product_upload_image($_FILES['photo'] ?? [], $values['name'], $errors);

            if (!$errors) {
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO products (name, category, price, description, image, status' . ($hasStock ? ', stock' : '') . ')
                         VALUES (:name, :category, :price, :description, :image, :status' . ($hasStock ? ', :stock' : '') . ')'
                    );
                    $stmt->execute(($hasStock ? ['stock' => $values['stock']] : []) + [
                        'name'        => $values['name'],
                        'category'    => $values['category'],
                        'price'       => $values['price'],
                        'description' => $values['description'] !== '' ? $values['description'] : null,
                        'image'       => $image,
                        'status'      => $values['status'],
                    ]);

                    // Kode acak untuk alamat produk di toko (product_detail.php?kue=...)
                    $newId = (int) $pdo->lastInsertId();
                    if (product_code_ready($pdo)) {
                        product_code_assign($pdo, $newId);
                    }

                    admin_flash('success', 'Produk "' . $values['name'] . '" berhasil ditambahkan.');
                    header('Location: index.php');
                    exit;
                } catch (PDOException $e) {
                    error_log('Gagal menambah produk: ' . $e->getMessage());
                    product_delete_uploaded($image);
                    $errors['general'] = 'Produk gagal disimpan. Silakan coba lagi.';
                }
            }
        }
    }
}

$pageTitle   = "Tambah Produk - Admin Bian's Cake";
$adminActive = 'products';

require __DIR__ . '/../../includes/admin_header.php';
?>
                <header class="adm-head">
                    <div>
                    <a class="back-link" href="index.php"><?= icon('arrow-left', 'ico--sm') ?> Kelola Produk</a>
                    <h1 class="adm-title">Tambah Produk</h1>
                    <p class="adm-subtitle">Isi data kue baru. Produk berstatus Tersedia langsung tampil di menu.</p>
                    </div>
                </header>

<?php product_form($values, $errors, ['action' => 'create.php', 'submit' => 'Simpan produk', 'current_image' => null, 'stock_ready' => $hasStock]); ?>
<?php require __DIR__ . '/../../includes/admin_footer.php'; ?>