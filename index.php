<?php
/**
 * Halaman utama project: arahkan pengunjung ke katalog (customer/index.php).
 * Tidak ada tampilan sendiri.
 */

// Folder project dari URL yang sedang dipakai (mis. "/Bian's Cake"),
// di-encode per bagian agar aman untuk header Location.
$dir  = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$base = implode('/', array_map('rawurlencode', explode('/', $dir)));

header('Location: ' . $base . '/customer/index.php', true, 302);
exit;