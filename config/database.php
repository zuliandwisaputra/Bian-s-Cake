<?php
/**
 * Bian's Cake - Koneksi Database (PDO)
 *
 * Cara pakai di file lain:
 *   require_once __DIR__ . '/../config/database.php';
 *   $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email');
 *   $stmt->execute(['email' => $email]);
 */

// ---------- Pengaturan waktu & tampilan error ----------
// Semua jam (pesanan, pembayaran, laporan) memakai WIB, di server mana pun website dijalankan.
date_default_timezone_set('Asia/Jakarta');

// Di hosting (bukan localhost/Laragon), pesan error PHP tidak ditampilkan ke pengunjung;
// tetap dicatat ke log error server.
if (PHP_SAPI !== 'cli' && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? '')) !== 1) {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

// ---------- Konfigurasi ----------
// Nilai di bawah untuk Laragon. Di hosting, JANGAN ubah file ini: salin
// config/database.local.example.php menjadi database.local.php lalu isi data database
// dari panel hosting. Simpan di folder bianscake-secrets di luar folder website
// (lihat config/secrets.php). File .local.php tidak ikut ke GitHub.
$dbConfig = [
    'host'    => 'localhost',
    'port'    => '3306',
    'name'    => 'bians_cake',
    'user'    => 'root',
    'pass'    => '',          // ganti jika MySQL kamu memakai password
    'charset' => 'utf8mb4',
];
require_once __DIR__ . '/secrets.php';
$dbConfig = bc_secret_config('database', $dbConfig);

define('DB_HOST', (string) $dbConfig['host']);
define('DB_PORT', (string) $dbConfig['port']);
define('DB_NAME', (string) $dbConfig['name']);
define('DB_USER', (string) $dbConfig['user']);
define('DB_PASS', (string) $dbConfig['pass']);
define('DB_CHARSET', (string) $dbConfig['charset']);
unset($dbConfig);

// ---------- Koneksi ----------
$dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // error dilempar sebagai exception
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // hasil query berupa array asosiatif
    PDO::ATTR_EMULATE_PREPARES   => false,                    // gunakan prepared statement asli dari MySQL
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    // Jam MySQL disamakan dengan WIB (NOW(), waktu pesanan dibuat/dibayar)
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    // Detail error hanya dicatat ke log server, tidak ditampilkan ke pengunjung
    error_log('Koneksi database gagal: ' . $e->getMessage());
    http_response_code(500);
    exit('Terjadi kesalahan pada server. Silakan coba lagi nanti.');
}