<?php
/**
 * Penjaga halaman dan aksi ADMIN.
 * Include di baris paling atas SETIAP halaman maupun aksi (POST) admin.
 * Contoh dari admin/products/:
 *   require_once __DIR__ . '/../../includes/admin_check.php';
 *
 * - Belum login            -> diarahkan ke auth/login.php
 * - Login sebagai customer -> diarahkan ke customer/index.php
 * - Login sebagai admin    -> halaman dilanjutkan
 *
 * Menyediakan $baseUrl (mis. "/Bian's Cake").
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Hitung base URL project agar redirect benar dari folder mana pun
$docRoot = rtrim(str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
$project = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
$baseUrl = substr($project, strlen($docRoot));

// Versi ter-encode untuk header Location (nama folder boleh berisi spasi/apostrof)
$adminBaseEncoded = implode('/', array_map('rawurlencode', explode('/', $baseUrl)));

if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
    header('Location: ' . $adminBaseEncoded . '/auth/login.php');
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    header('Location: ' . $adminBaseEncoded . '/customer/index.php');
    exit;
}