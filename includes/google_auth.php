<?php
/**
 * Masuk dengan Google (OAuth 2.0 "authorization code" + OpenID Connect), tanpa library tambahan.
 *
 * Alur:
 *   1. auth/google_start.php    simpan state + nonce acak di sesi, arahkan ke halaman pilih akun Google
 *   2. Google mengembalikan pembeli ke auth/google_callback.php?code=...&state=...
 *   3. google_exchange_code()   server menukar code dengan ID token langsung ke Google (HTTPS +
 *                               client_secret), lalu memeriksa isi token: penerbit, client_id (aud),
 *                               masa berlaku, nonce, dan email yang sudah diverifikasi Google
 *   4. google_find_or_create_user()
 *        - akun yang sudah tertaut (users.google_sub)       -> masuk
 *        - email sama dengan akun customer yang sudah ada   -> ditautkan, lalu masuk
 *        - belum ada                                        -> akun customer baru dibuat otomatis
 *        - akun admin tidak bisa masuk lewat Google (tetap email + password)
 *
 * Kunci di config/google.local.php (lihat config/google.php dan docs/PANDUAN-GOOGLE-LOGIN.md).
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/helpers.php';   // db_columns_exist()

const GOOGLE_AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
const GOOGLE_TOKEN_URL = 'https://oauth2.googleapis.com/token';
const GOOGLE_STATE_TTL = 600;   // detik: batas waktu memilih akun di halaman Google
const GOOGLE_ISSUERS   = ['accounts.google.com', 'https://accounts.google.com'];

function google_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/../config/google.php';
        $cfg  = is_file($file) ? (array) require $file : [];
        $cfg += ['client_id' => '', 'client_secret' => '', 'redirect_uri' => '', 'ca_bundle' => '', 'auth_url' => '', 'token_url' => ''];
        // Laragon/Windows: bila ca_bundle Google kosong, pakai ca_bundle Midtrans (sering sudah diisi)
        if (trim((string) $cfg['ca_bundle']) === '' && is_file(__DIR__ . '/../config/midtrans.php')) {
            $mid = (array) require __DIR__ . '/../config/midtrans.php';
            $cfg['ca_bundle'] = (string) ($mid['ca_bundle'] ?? '');
        }
    }
    return $cfg;
}

/** Client ID dan Client Secret sudah diisi? (tombol Google hanya tampil bila true) */
function google_ready(): bool
{
    $c = google_config();
    return trim((string) $c['client_id']) !== '' && trim((string) $c['client_secret']) !== '';
}

/** Kolom users.google_sub sudah ada? (database/update_database.sql) */
function google_db_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready === null) {
        try {
            $ready = db_columns_exist($pdo, ['users' => ['google_sub']]);
        } catch (PDOException $e) {
            error_log('Cek kolom google_sub gagal: ' . $e->getMessage());
            $ready = false;
        }
    }
    return $ready;
}

/** Alamat kembali dari Google; harus sama persis dengan yang didaftarkan di Google Cloud. */
function google_redirect_uri(): string
{
    $fixed = trim((string) google_config()['redirect_uri']);
    if ($fixed !== '') {
        return $fixed;
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/i', $host) !== 1) {
        $host = 'localhost';
    }
    $path = str_replace('%2F', '/', rawurlencode(bc_base_url() . '/auth/google_callback.php'));
    return (bc_is_https() ? 'https' : 'http') . '://' . $host . $path;
}

/** Alamat halaman pilih akun Google. */
function google_auth_url(string $state, string $nonce): string
{
    $c    = google_config();
    $base = trim((string) $c['auth_url']) !== '' ? trim((string) $c['auth_url']) : GOOGLE_AUTH_URL;
    return $base . '?' . http_build_query([
        'client_id'     => trim((string) $c['client_id']),
        'redirect_uri'  => google_redirect_uri(),
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'nonce'         => $nonce,
        'prompt'        => 'select_account',
        'access_type'   => 'online',
    ], '', '&', PHP_QUERY_RFC3986);
}

function google_b64url_decode(string $data)
{
    $data = strtr($data, '-_', '+/');
    $pad  = strlen($data) % 4;
    if ($pad) {
        $data .= str_repeat('=', 4 - $pad);
    }
    return base64_decode($data, true);
}

/**
 * Tukar code dengan ID token lalu periksa isinya.
 * @return array{ok: bool, claims: array, error: string}
 */
function google_exchange_code(string $code, string $nonce): array
{
    $fail = static fn(string $msg): array => ['ok' => false, 'claims' => [], 'error' => $msg];
    $c    = google_config();

    if (!function_exists('curl_init')) {
        error_log('Google login: ekstensi cURL tidak aktif.');
        return $fail('Masuk dengan Google belum bisa dipakai di server ini (ekstensi cURL belum aktif).');
    }

    $url = trim((string) $c['token_url']) !== '' ? trim((string) $c['token_url']) : GOOGLE_TOKEN_URL;
    $ch  = curl_init($url);
    $opt = [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_POSTFIELDS     => http_build_query([
            'code'          => $code,
            'client_id'     => trim((string) $c['client_id']),
            'client_secret' => trim((string) $c['client_secret']),
            'redirect_uri'  => google_redirect_uri(),
            'grant_type'    => 'authorization_code',
        ]),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if (trim((string) $c['ca_bundle']) !== '') {
        $opt[CURLOPT_CAINFO] = trim((string) $c['ca_bundle']);
    }
    curl_setopt_array($ch, $opt);
    $raw  = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        error_log('Google login: gagal menghubungi Google: ' . $err);
        return $fail(stripos($err, 'certificate') !== false || stripos($err, 'SSL') !== false
            ? 'Server belum bisa terhubung aman ke Google (sertifikat SSL). Lihat bagian ca_bundle di config/google.php.'
            : 'Server belum bisa terhubung ke Google. Periksa koneksi internet lalu coba lagi.');
    }
    $body = json_decode((string) $raw, true);
    if ($http !== 200 || !is_array($body) || empty($body['id_token']) || !is_string($body['id_token'])) {
        $code = is_array($body) ? (string) ($body['error'] ?? '') : '';
        error_log('Google login: penukaran code gagal (HTTP ' . $http . ') ' . $code);
        return $fail($code === 'invalid_client' || $code === 'unauthorized_client'
            ? 'Pengaturan Google belum benar (Client ID/Secret). Hubungi admin toko.'
            : ($code === 'redirect_uri_mismatch'
                ? 'Alamat Redirect URI belum didaftarkan di Google Cloud. Hubungi admin toko.'
                : 'Masuk dengan Google gagal. Silakan coba lagi.'));
    }

    // ID token diterima langsung dari Google lewat HTTPS dengan client_secret, jadi cukup periksa isinya
    $parts  = explode('.', $body['id_token']);
    $claims = count($parts) === 3 ? json_decode((string) google_b64url_decode($parts[1]), true) : null;
    if (!is_array($claims)) {
        return $fail('Jawaban Google tidak dapat dibaca. Silakan coba lagi.');
    }
    $now = time();
    $aud = $claims['aud'] ?? '';
    $audOk = is_array($aud) ? in_array(trim((string) $c['client_id']), $aud, true) : $aud === trim((string) $c['client_id']);
    if (!in_array($claims['iss'] ?? '', GOOGLE_ISSUERS, true) || !$audOk) {
        error_log('Google login: token bukan untuk aplikasi ini (iss/aud).');
        return $fail('Masuk dengan Google gagal diverifikasi. Silakan coba lagi.');
    }
    if ((int) ($claims['exp'] ?? 0) < $now - 60) {
        return $fail('Sesi masuk dengan Google sudah kedaluwarsa. Silakan coba lagi.');
    }
    if (!is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce'])) {
        error_log('Google login: nonce tidak cocok.');
        return $fail('Masuk dengan Google gagal diverifikasi. Silakan coba lagi.');
    }
    if (!is_string($claims['sub'] ?? null) || $claims['sub'] === '' || strlen($claims['sub']) > 64) {
        return $fail('Akun Google tidak valid.');
    }
    $verified = ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true';
    $email    = strtolower(trim((string) ($claims['email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        return $fail('Akun Google ini tidak memberikan alamat email.');
    }
    if (!$verified) {
        return $fail('Email akun Google ini belum diverifikasi oleh Google. Gunakan akun lain atau daftar dengan email.');
    }
    $claims['email'] = $email;

    return ['ok' => true, 'claims' => $claims, 'error' => ''];
}

/**
 * Cari, tautkan, atau buat akun dari data Google.
 * $allowCreate = false: akun baru tidak dibuat (mis. batas pendaftaran per jaringan tercapai).
 * @return array{user: ?array, error: string, created: bool, linked: bool}
 */
function google_find_or_create_user(PDO $pdo, array $claims, bool $allowCreate = true): array
{
    $sub   = (string) $claims['sub'];
    $email = (string) $claims['email'];
    $res   = ['user' => null, 'error' => '', 'created' => false, 'linked' => false];
    $adminMsg = 'Akun admin masuk dengan email dan password, bukan dengan Google.';

    $find = static function (string $sql, array $params) use ($pdo): ?array {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    };
    $cols = 'SELECT id, name, email, role, google_sub FROM users';

    // 1. Sudah pernah masuk dengan akun Google ini
    $user = $find($cols . ' WHERE google_sub = :s LIMIT 1', ['s' => $sub]);
    if ($user) {
        if ($user['role'] !== 'customer') {
            $res['error'] = $adminMsg;
            return $res;
        }
        $res['user'] = $user;
        return $res;
    }

    // 2. Email sama dengan akun yang sudah ada -> tautkan
    $user = $find($cols . ' WHERE email = :e LIMIT 1', ['e' => $email]);
    if ($user) {
        if ($user['role'] !== 'customer') {
            $res['error'] = $adminMsg;
            return $res;
        }
        if (!empty($user['google_sub']) && $user['google_sub'] !== $sub) {
            $res['error'] = 'Email ini sudah tertaut ke akun Google lain. Masuk dengan email dan password.';
            return $res;
        }
        $pdo->prepare('UPDATE users SET google_sub = :s WHERE id = :id AND google_sub IS NULL')
            ->execute(['s' => $sub, 'id' => (int) $user['id']]);
        $user['google_sub'] = $sub;
        $res['user']   = $user;
        $res['linked'] = true;
        return $res;
    }

    // 3. Akun baru (customer). Password acak: tetap bisa dibuat lewat "Lupa password" bila perlu.
    if (!$allowCreate) {
        $res['error'] = 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi nanti.';
        return $res;
    }
    $name = trim(preg_replace('/\s+/u', ' ', (string) ($claims['name'] ?? '')));
    if (mb_strlen($name) < 2) {
        $name = ucfirst((string) strstr($email, '@', true));
    }
    $name = mb_substr($name, 0, 100);
    try {
        $pdo->prepare('INSERT INTO users (name, email, password, role, google_sub) VALUES (:n, :e, :p, :r, :s)')
            ->execute(['n' => $name, 'e' => $email, 'p' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), 'r' => 'customer', 's' => $sub]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') {
            throw $e;
        }
        // Dibuat bersamaan oleh permintaan lain: pakai akun yang sudah ada
        $user = $find($cols . ' WHERE google_sub = :s OR email = :e LIMIT 1', ['s' => $sub, 'e' => $email]);
        if (!$user || $user['role'] !== 'customer') {
            $res['error'] = $user ? $adminMsg : 'Akun belum dapat dibuat. Silakan coba lagi.';
            return $res;
        }
        $res['user'] = $user;
        return $res;
    }
    $res['user']    = ['id' => (int) $pdo->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => 'customer', 'google_sub' => $sub];
    $res['created'] = true;
    return $res;
}

/** Logo "G" Google (warna resmi), untuk tombol masuk. */
function google_logo_svg(): string
{
    return '<svg class="btn-google__logo" viewBox="0 0 48 48" aria-hidden="true" focusable="false">'
        . '<path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>'
        . '<path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>'
        . '<path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>'
        . '<path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>'
        . '</svg>';
}
