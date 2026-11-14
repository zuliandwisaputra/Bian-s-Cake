<?php
/**
 * CONTOH pengaturan database untuk HOSTING.
 * Salin file ini menjadi config/database.local.php (di server hosting), lalu isi dengan data
 * dari panel hosting (menu "MySQL Databases" / "Database"). File database.local.php tidak ikut ke GitHub.
 * Kunci yang tidak diisi memakai nilai di config/database.php.
 */
return [
    'host' => 'localhost',          // biasanya tetap localhost
    'name' => 'namaakun_bianscake', // nama database (sering diawali nama akun hosting)
    'user' => 'namaakun_bianscake', // user database
    'pass' => 'password-database',  // password user database
];
