<?php
/**
 * KUNCI RAHASIA di file .env
 * (Server Key Midtrans, Client Secret Google, password database, password email).
 *
 * Aturan:
 *   - TIDAK di kode yang ikut GitHub  -> file .env tercantum di .gitignore
 *   - TIDAK di database               -> bila database bocor atau diekspor, kunci tidak ikut
 *   - TIDAK dikirim ke browser        -> hanya dibaca kode PHP di server; halaman admin pun
 *                                        hanya menampilkan "sudah diisi" atau "belum"
 *
 * Contoh isi: .env.example (salin menjadi .env lalu isi). Format: NAMA=nilai
 *
 * Nilai dibaca berurutan (yang pertama ada yang dipakai):
 *   1. Environment variable asli dari server (bila hosting menyediakan pengaturannya)
 *   2. File .env di folder "bianscake-secrets" DI LUAR folder website (disarankan saat online):
 *        /home/namaakun/bianscake-secrets/.env   <- tidak punya alamat web
 *        /home/namaakun/public_html/...           <- website
 *   3. File .env di folder website (praktis untuk Laragon, sejajar index.php).
 *      Tetap terlindungi: .htaccess menolak semua file berawalan titik (404).
 *   4. Cara lama: config/<nama>.local.php (masih dibaca agar website tidak putus,
 *      tetapi sebaiknya dipindahkan ke .env).
 */

/** Nama di .env -> kunci pengaturan, per kelompok. ":bool" / ":int" = diubah ke tipe itu. */
const BC_ENV_MAP = [
    'midtrans' => [
        'MIDTRANS_SERVER_KEY'    => 'server_key',
        'MIDTRANS_CLIENT_KEY'    => 'client_key',
        'MIDTRANS_IS_PRODUCTION' => 'is_production:bool',
        'MIDTRANS_CA_BUNDLE'     => 'ca_bundle',
    ],
    'google' => [
        'GOOGLE_CLIENT_ID'     => 'client_id',
        'GOOGLE_CLIENT_SECRET' => 'client_secret',
        'GOOGLE_REDIRECT_URI'  => 'redirect_uri',
        'GOOGLE_CA_BUNDLE'     => 'ca_bundle',
    ],
    'database' => [
        'DB_HOST' => 'host',
        'DB_PORT' => 'port',
        'DB_NAME' => 'name',
        'DB_USER' => 'user',
        'DB_PASS' => 'pass',
    ],
    'mail' => [
        'MAIL_BASE_URL'   => 'base_url',
        'MAIL_HOST'       => 'host',
        'MAIL_PORT'       => 'port:int',
        'MAIL_SECURE'     => 'secure',
        'MAIL_USERNAME'   => 'username',
        'MAIL_PASSWORD'   => 'password',
        'MAIL_FROM_EMAIL' => 'from_email',
    ],
];

if (!function_exists('bc_secrets_dir')) {
    /** Folder rahasia di luar folder website: <folder induk website>/bianscake-secrets */
    function bc_secrets_dir(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bianscake-secrets';
    }
}

if (!function_exists('bc_env_file')) {
    /** File .env yang dipakai (di luar folder website lebih dulu), atau null bila belum ada. */
    function bc_env_file(): ?string
    {
        foreach ([bc_secrets_dir(), dirname(__DIR__)] as $dir) {
            $file = $dir . DIRECTORY_SEPARATOR . '.env';
            // @ : sebagian hosting (open_basedir) melarang memeriksa folder tertentu
            if (@is_file($file) && @is_readable($file)) {
                return $file;
            }
        }
        return null;
    }
}

if (!function_exists('bc_env_values')) {
    /** Isi file .env sebagai [NAMA => nilai]. Dibaca sekali per request. */
    function bc_env_values(): array
    {
        static $values = null;
        if ($values !== null) {
            return $values;
        }
        $values = [];
        $file   = bc_env_file();
        if ($file === null) {
            return $values;
        }

        $text = (string) @file_get_contents($file);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);   // BOM dari Notepad
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (strncmp($line, 'export ', 7) === 0) {
                $line = ltrim(substr($line, 7));
            }
            $eq = strpos($line, '=');
            if ($eq === false) {
                continue;
            }
            $name  = trim(substr($line, 0, $eq));
            $value = trim(substr($line, $eq + 1));
            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $name) !== 1) {
                continue;
            }
            $quote = $value !== '' ? $value[0] : '';
            if (($quote === '"' || $quote === "'") && strlen($value) >= 2 && substr($value, -1) === $quote) {
                $value = substr($value, 1, -1);                 // "nilai dengan spasi atau #"
            } else {
                $value = trim((string) preg_replace('/\s+#.*$/', '', $value));   // komentar di belakang
            }
            $values[$name] = $value;
        }

        return $values;
    }
}

if (!function_exists('bc_env')) {
    /** Nilai satu nama (environment variable server, lalu file .env), atau $default. */
    function bc_env(string $name, ?string $default = null): ?string
    {
        $server = getenv($name);
        if (is_string($server) && $server !== '') {
            return $server;
        }
        $values = bc_env_values();
        if (isset($values[$name]) && $values[$name] !== '') {
            return $values[$name];
        }
        return $default;
    }
}

if (!function_exists('bc_secret_file')) {
    /** Cara lama: lokasi config/<nama>.local.php (atau di bianscake-secrets), atau null. */
    function bc_secret_file(string $name): ?string
    {
        foreach ([bc_secrets_dir(), __DIR__] as $dir) {
            $file = $dir . DIRECTORY_SEPARATOR . $name . '.local.php';
            if (@is_file($file)) {
                return $file;
            }
        }
        return null;
    }
}

if (!function_exists('bc_secret_config')) {
    /**
     * Pengaturan bawaan, ditimpa file lama *.local.php (bila masih ada),
     * lalu ditimpa nilai dari .env / environment variable (yang utama).
     */
    function bc_secret_config(string $name, array $defaults): array
    {
        $config = $defaults;

        $legacy = bc_secret_file($name);
        if ($legacy !== null) {
            $local = require $legacy;
            if (is_array($local)) {
                $config = array_merge($config, $local);
            }
        }

        foreach (BC_ENV_MAP[$name] ?? [] as $envName => $target) {
            $value = bc_env($envName);
            if ($value === null) {
                continue;
            }
            [$key, $type] = array_pad(explode(':', $target, 2), 2, '');
            if ($type === 'bool') {
                $value = in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
            } elseif ($type === 'int') {
                $value = (int) $value;
            }
            $config[$key] = $value;
        }

        return $config;
    }
}

if (!function_exists('bc_is_local_host')) {
    /** Website sedang dibuka di komputer sendiri (Laragon)? */
    function bc_is_local_host(): bool
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        return preg_match('/^(localhost|127\.0\.0\.1|\[::1\]|[a-z0-9.-]+\.test)(:\d+)?$/', $host) === 1;
    }
}

if (!function_exists('bc_secret_source')) {
    /**
     * Untuk halaman admin: dari mana kunci utama sebuah kelompok dibaca, tanpa menampilkan
     * isinya. $mainEnv mis. 'MIDTRANS_SERVER_KEY'.
     *   'server'      environment variable server
     *   'env-outside' file .env di luar folder website      (paling aman)
     *   'env-root'    file .env di folder website           (wajar di Laragon)
     *   'legacy'      file lama config/<nama>.local.php      (sebaiknya dipindah ke .env)
     *   'none'        belum diisi di mana pun
     */
    function bc_secret_source(string $name, string $mainEnv): string
    {
        $server = getenv($mainEnv);
        if (is_string($server) && $server !== '') {
            return 'server';
        }
        $values = bc_env_values();
        if (isset($values[$mainEnv]) && $values[$mainEnv] !== '') {
            return strpos((string) bc_env_file(), bc_secrets_dir()) === 0 ? 'env-outside' : 'env-root';
        }
        return bc_secret_file($name) !== null ? 'legacy' : 'none';
    }
}

if (!function_exists('bc_secret_source_view')) {
    /** Label + status untuk halaman admin: ['text' => ..., 'ok' => bool, 'warn' => pesan atau '']. */
    function bc_secret_source_view(string $name, string $mainEnv): array
    {
        $local = bc_is_local_host();
        switch (bc_secret_source($name, $mainEnv)) {
            case 'server':
                return ['text' => 'Environment variable server', 'ok' => true, 'warn' => ''];
            case 'env-outside':
                return ['text' => 'File .env di luar folder website', 'ok' => true, 'warn' => ''];
            case 'env-root':
                return ['text' => 'File .env di folder website', 'ok' => $local,
                        'warn' => $local ? '' : 'File .env masih di dalam folder website. Saat online, pindahkan ke folder bianscake-secrets yang sejajar dengan public_html (di luar folder website).'];
            case 'legacy':
                return ['text' => 'File lama ' . $name . '.local.php', 'ok' => false,
                        'warn' => 'Kunci masih dibaca dari file lama config/' . $name . '.local.php. Pindahkan isinya ke file .env (lihat .env.example), lalu hapus file lama itu.'];
            default:
                return ['text' => 'Belum ada', 'ok' => false, 'warn' => ''];
        }
    }
}
