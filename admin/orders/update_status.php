<?php
/**
 * Proses perubahan status pesanan (POST dari detail.php). Hanya admin.
 * Pemeriksaan: metode POST, token CSRF, id pesanan valid, tindakan dikenal, lalu aturan
 * transisi diperiksa ulang di server (orders_apply_action) dalam transaksi.
 */

require_once __DIR__ . '/../../includes/admin_check.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/products_admin.php';   // admin_flash(), admin_clean_query()
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/orders_admin.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$q       = admin_clean_query($_POST['q'] ?? '');
$page    = orders_clean_page($_POST['page'] ?? null);
$orderId = is_string($_POST['order_id'] ?? null)
    ? filter_var($_POST['order_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$action  = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

$known   = ['accept_payment', 'reject_payment', 'cancel_order', 'advance_fulfillment'];
$back    = $orderId !== false ? orders_detail_url($orderId, $q, $page) : orders_list_url($q, $page);

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    admin_flash('error', 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.');
    header('Location: ' . $back);
    exit;
}

if ($orderId === false || !in_array($action, $known, true)) {
    admin_flash('error', 'Permintaan tidak valid.');
    header('Location: ' . $back);
    exit;
}

$result = orders_apply_action($pdo, $orderId, $action, orders_has_fulfillment($pdo));
admin_flash($result['ok'] ? 'success' : 'error', $result['message']);

header('Location: ' . $back);
exit;
