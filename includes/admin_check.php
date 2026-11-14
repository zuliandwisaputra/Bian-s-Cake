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

require_once __DIR__ . '/bootstrap.php';
bc_session_start();

// Hitung base URL project agar redirect benar dari folder mana pun
$baseUrl = bc_base_url();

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