<?php
/**
 * CONTOH pengaturan database untuk HOSTING.
 * Salin file ini menjadi database.local.php (di server hosting), lalu isi dengan data
 * dari panel hosting (menu "MySQL Databases" / "Database").
 * Letak file (lihat config/secrets.php):
 *   - Laragon : config/database.local.php
 *   - Hosting : bianscake-secrets/database.local.php, folder DI LUAR public_html (paling aman)
 * Isinya rahasia: tidak ikut GitHub, tidak disimpan di database, tidak dikirim ke browser.
 * Kunci yang tidak diisi memakai nilai di config/database.php.
 */
return [
    'host' => 'localhost',          // biasanya tetap localhost
    'name' => 'namaakun_bianscake', // nama database (sering diawali nama akun hosting)
    'user' => 'namaakun_bianscake', // user database
    'pass' => 'password-database',  // password user database
];
