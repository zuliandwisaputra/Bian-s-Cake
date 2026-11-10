<?php
/**
 * Proteksi halaman CUSTOMER.
 * Include di bagian paling atas setiap halaman customer:
 *   require_once __DIR__ . '/../includes/auth_check.php';
 *
 * - Belum login            -> diarahkan ke auth/login.php
 * - Login sebagai admin    -> diarahkan ke admin/index.php
 * - Login sebagai customer -> halaman dilanjutkan
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Hitung base URL project (mis. "/bians-cake") agar redirect benar dari folder mana pun
$docRoot = rtrim(str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
$project = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
$baseUrl = substr($project, strlen($docRoot));

if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
    header('Location: ' . $baseUrl . '/auth/login.php');
    exit;
}

if ($_SESSION['role'] !== 'customer') {
    header('Location: ' . $baseUrl . '/admin/index.php');
    exit;
}