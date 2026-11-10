<?php
/**
 * Sesi untuk halaman PUBLIK (katalog dan Kontak).
 * Include di bagian paling atas halaman yang boleh dibuka tanpa login:
 *   require_once __DIR__ . '/../includes/public_session.php';
 *
 * - Menyalakan session agar navbar tahu apakah pengunjung sudah login.
 * - Menghitung $baseUrl (mis. "/Bian's Cake"), sama seperti auth_check.php.
 * - TIDAK mengalihkan siapa pun dan TIDAK mengubah session maupun role.
 *   Tamu, customer, dan admin semuanya boleh membuka halaman ini.
 *
 * Halaman yang membutuhkan login tetap memakai includes/auth_check.php
 * (customer) atau includes/admin_check.php (admin).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Hitung base URL project agar tautan benar dari folder mana pun
$docRoot = rtrim(str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
$project = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
$baseUrl = substr($project, strlen($docRoot));