<?php
/**
 * Webhook notifikasi pembayaran Midtrans (dipanggil server Midtrans, bukan browser).
 * Daftarkan URL ini di Midtrans Dashboard -> Settings -> Payment -> Notification URL.
 * Tidak memakai login/CSRF; keamanannya: signature_key diverifikasi lalu status
 * diambil ulang langsung dari Midtrans (sumber kebenaran) dan jumlah bayar dicocokkan.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/midtrans.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}

$raw = file_get_contents('php://input', false, null, 0, 65536);
$n = json_decode((string) $raw, true);
if (!is_array($n) || !midtrans_signature_valid($n)) {
    midtrans_log('Notifikasi ditolak: signature tidak valid');
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit;
}

$gatewayId = (string) ($n['order_id'] ?? '');
try {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE gateway_order_id = :g');
    $stmt->execute(['g' => $gatewayId]);
    if ((int) $stmt->fetchColumn() === 0) {
        echo json_encode(['ok' => true, 'ignored' => true]);   // bukan pesanan kami (mis. tes dari dashboard)
        exit;
    }
    $res = midtrans_sync_order($pdo, $gatewayId);
    if (!$res['ok']) {
        midtrans_log('Notifikasi ' . $gatewayId . ' gagal diproses: ' . $res['note']);
        http_response_code(500);   // Midtrans akan mengirim ulang
        echo json_encode(['ok' => false]);
        exit;
    }
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    midtrans_log('Notifikasi error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false]);
}
