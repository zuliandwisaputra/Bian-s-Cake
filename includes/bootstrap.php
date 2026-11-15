<?php
/**
 * Fungsi dasar yang dipakai sebelum halaman berjalan (sesi dan alamat dasar website).
 *   bc_session_start()  menyalakan sesi dengan cookie yang aman
 *   bc_base_url()       alamat folder proyek di server, mis. "" (di root domain) atau "/Bian's Cake"
 */

if (!function_exists('bc_is_https')) {
    /** Halaman dibuka lewat HTTPS? (termasuk di balik proxy/CDN yang mengirim X-Forwarded-Proto) */
    function bc_is_https(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }
}

if (!function_exists('bc_session_start')) {
    /**
     * Nyalakan sesi: cookie tidak bisa dibaca JavaScript (httponly), tidak ikut terkirim dari situs lain
     * (SameSite=Lax), dan hanya lewat HTTPS saat website memakai HTTPS (secure).
     */
    function bc_session_start(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => bc_is_https(),
        ]);
        session_start();
    }
}

if (!function_exists('bc_base_url')) {
    /**
     * Alamat folder proyek dilihat dari browser, tanpa garis miring di akhir.
     * Dihitung dari DOCUMENT_ROOT; bila hosting memakai susunan folder lain (mis. symlink atau
     * alias), dihitung dari alamat skrip yang sedang berjalan.
     */
    function bc_base_url(): string
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }
        $norm    = static fn(string $p): string => rtrim(str_replace('\\', '/', $p), '/');
        $project = $norm((string) realpath(__DIR__ . '/..'));
        $docRoot = $norm((string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')));

        if ($docRoot !== '' && ($project === $docRoot || strpos($project . '/', $docRoot . '/') === 0)) {
            $base = substr($project, strlen($docRoot));
            return $base;
        }

        // Cadangan: SCRIPT_NAME (alamat di browser) dikurangi lokasi skrip di dalam proyek
        $script = $norm((string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
        $name   = $norm((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($script !== '' && strpos($script, $project . '/') === 0) {
            $inside = substr($script, strlen($project));          // mis. "/customer/index.php"
            if ($inside !== '' && substr($name, -strlen($inside)) === $inside) {
                $base = substr($name, 0, -strlen($inside));
                return $base;
            }
        }

        $base = '';
        return $base;
    }
}
