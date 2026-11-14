<?php
/**
 * Pembatas percobaan (mis. login gagal) tanpa database: dicatat di storage/ratelimit/.
 *
 *   $wait = rate_limit_wait('login', $key, 8, 900);   // detik tunggu bila sudah 8x gagal dalam 15 menit, atau 0
 *   rate_limit_hit('login', $key, 900);               // catat satu percobaan gagal
 *   rate_limit_clear('login', $key);                  // berhasil: hapus catatan
 *
 * $key berisi identitas percobaan (mis. IP + email); disimpan sebagai hash, bukan teks asli.
 * Bila folder storage tidak bisa ditulis, pembatas tidak aktif (website tetap berjalan).
 */

if (!function_exists('rate_limit_file')) {
    function rate_limit_file(string $action, string $key): ?string
    {
        $dir = dirname(__DIR__) . '/storage/ratelimit';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        return $dir . '/' . preg_replace('/[^a-z_]/', '', $action) . '-' . hash('sha256', $key) . '.json';
    }
}

if (!function_exists('rate_limit_read')) {
    /** Waktu-waktu percobaan dalam jendela $window detik terakhir. */
    function rate_limit_read(?string $file, int $window): array
    {
        if ($file === null || !is_file($file)) {
            return [];
        }
        $data = json_decode((string) @file_get_contents($file), true);
        $now  = time();
        return array_values(array_filter(is_array($data) ? $data : [], static fn($t): bool => is_int($t) && $t > $now - $window));
    }
}

if (!function_exists('rate_limit_wait')) {
    /** Detik yang harus ditunggu bila percobaan sudah mencapai $max dalam $window detik; 0 bila boleh. */
    function rate_limit_wait(string $action, string $key, int $max, int $window): int
    {
        $times = rate_limit_read(rate_limit_file($action, $key), $window);
        if (count($times) < $max) {
            return 0;
        }
        sort($times);
        return max(1, $times[count($times) - $max] + $window - time());
    }
}

if (!function_exists('rate_limit_hit')) {
    /** Catat satu percobaan. */
    function rate_limit_hit(string $action, string $key, int $window): void
    {
        $file = rate_limit_file($action, $key);
        if ($file === null) {
            return;
        }
        $times   = rate_limit_read($file, $window);
        $times[] = time();
        @file_put_contents($file, json_encode(array_slice($times, -50)), LOCK_EX);

        // Sesekali bersihkan catatan lama (1 dari 50 kali)
        if (random_int(1, 50) === 1) {
            foreach ((array) glob(dirname($file) . '/*.json') as $old) {
                if (is_file($old) && filemtime($old) < time() - 86400) {
                    @unlink($old);
                }
            }
        }
    }
}

if (!function_exists('rate_limit_clear')) {
    function rate_limit_clear(string $action, string $key): void
    {
        $file = rate_limit_file($action, $key);
        if ($file !== null && is_file($file)) {
            @unlink($file);
        }
    }
}

if (!function_exists('rate_limit_ip')) {
    /** IP pengunjung (REMOTE_ADDR; header proxy tidak dipercaya karena mudah dipalsukan). */
    function rate_limit_ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }
}

if (!function_exists('rate_limit_minutes')) {
    /** "3 menit" dari detik (dibulatkan ke atas). */
    function rate_limit_minutes(int $seconds): string
    {
        return max(1, (int) ceil($seconds / 60)) . ' menit';
    }
}
