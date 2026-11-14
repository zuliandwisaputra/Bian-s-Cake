<?php
/**
 * Sesi untuk halaman PUBLIK (katalog dan Kontak).
 * Include di bagian paling atas halaman yang boleh dibuka tanpa login:
 *   require_once __DIR__ . '/../includes/public_session.php';
 *
 * - Menyalakan session agar navbar tahu apakah pengunjung sudah login.
 * - Menghitung $baseUrl (mis. "/Bian's Cake").
 * - TIDAK mengalihkan siapa pun dan TIDAK mengubah session maupun role.
 *   Tamu, customer, dan admin semuanya boleh membuka halaman ini.
 *
 * Pengecekan login dilakukan per halaman: order_guard() di includes/order_guard.php
 * (pemesanan customer) atau includes/admin_check.php (admin).
 */

require_once __DIR__ . '/bootstrap.php';
bc_session_start();

// Hitung base URL project agar tautan benar dari folder mana pun
$baseUrl = bc_base_url();