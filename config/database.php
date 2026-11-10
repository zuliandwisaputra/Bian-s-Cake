<?php
/**
 * Bian's Cake - Koneksi Database (PDO)
 *
 * Cara pakai di file lain:
 *   require_once __DIR__ . '/../config/database.php';
 *   $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email');
 *   $stmt->execute(['email' => $email]);
 */

// ---------- Konfigurasi ----------
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'bians_cake');
define('DB_USER', 'root');
define('DB_PASS', '');          // ganti jika MySQL kamu memakai password
define('DB_CHARSET', 'utf8mb4');

// ---------- Koneksi ----------
$dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // error dilempar sebagai exception
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // hasil query berupa array asosiatif
    PDO::ATTR_EMULATE_PREPARES   => false,                    // gunakan prepared statement asli dari MySQL
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    // Detail error hanya dicatat ke log server, tidak ditampilkan ke pengunjung
    error_log('Koneksi database gagal: ' . $e->getMessage());
    http_response_code(500);
    exit('Terjadi kesalahan pada server. Silakan coba lagi nanti.');
}