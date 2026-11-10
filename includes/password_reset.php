<?php
/**
 * Logika Lupa Password (link reset via email, tanpa OTP).
 *
 * Prinsip keamanan:
 *  - Token acak 32 byte; di database hanya disimpan hash SHA-256-nya.
 *  - Berlaku 30 menit, sekali pakai; permintaan baru membatalkan link lama.
 *  - Respons ke pengunjung selalu sama, terdaftar atau tidak (anti tebak email).
 *  - Batas permintaan: 3 per email per 15 menit, 10 per IP per jam.
 *  - Waktu kedaluwarsa dihitung oleh MySQL (NOW()), bukan PHP, agar zona waktu tidak bentrok.
 */

require_once __DIR__ . '/mailer.php';

const PR_TTL_MINUTES    = 30;
const PR_MAX_PER_USER   = 3;     // per 15 menit
const PR_MAX_PER_IP     = 10;    // per jam

if (!function_exists('pr_client_ip')) {
    function pr_client_ip(): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }
}

if (!function_exists('pr_token_format_ok')) {
    function pr_token_format_ok($token): bool
    {
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }
}

if (!function_exists('pr_hash')) {
    function pr_hash(string $token): string
    {
        return hash('sha256', $token);
    }
}

if (!function_exists('pr_password_error')) {
    /** Aturan password sama dengan halaman Daftar. Mengembalikan pesan error atau ''. */
    function pr_password_error(string $password, string $confirm): string
    {
        if (strlen($password) < 8) {
            return 'Password minimal 8 karakter.';
        }
        if (strlen($password) > 72) {
            return 'Password maksimal 72 karakter.';
        }
        if ($password !== $confirm) {
            return 'Konfirmasi password tidak sama.';
        }
        return '';
    }
}

if (!function_exists('pr_request')) {
    /**
     * Proses permintaan reset untuk $email. Mengembalikan true jika email dikirim.
     * Hasilnya TIDAK boleh ditampilkan ke pengunjung (pesan di halaman selalu sama).
     */
    function pr_request(PDO $pdo, string $email): bool
    {
        // Bersih-bersih data lama (kedaluwarsa > 1 hari)
        $pdo->exec('DELETE FROM password_resets WHERE expires_at < (NOW() - INTERVAL 1 DAY)');

        $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        if (!$user) {
            return false;
        }

        $ip = pr_client_ip();

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM password_resets
              WHERE user_id = :u AND created_at > (NOW() - INTERVAL 15 MINUTE)'
        );
        $stmt->execute(['u' => $user['id']]);
        if ((int) $stmt->fetchColumn() >= PR_MAX_PER_USER) {
            return false;
        }

        if ($ip !== null) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM password_resets
                  WHERE ip = :ip AND created_at > (NOW() - INTERVAL 1 HOUR)'
            );
            $stmt->execute(['ip' => $ip]);
            if ((int) $stmt->fetchColumn() >= PR_MAX_PER_IP) {
                return false;
            }
        }

        $base = mail_base_url();
        if ($base === '') {
            mail_fail('base_url belum diisi di config/mail.php (wajib untuk driver smtp).');
            return false;
        }

        $token = bin2hex(random_bytes(32));

        $pdo->beginTransaction();
        try {
            // Link lama milik user ini tidak berlaku lagi
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :u AND used_at IS NULL')
                ->execute(['u' => $user['id']]);

            $pdo->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at, ip)
                 VALUES (:u, :h, (NOW() + INTERVAL ' . PR_TTL_MINUTES . ' MINUTE), :ip)'
            )->execute(['u' => $user['id'], 'h' => pr_hash($token), 'ip' => $ip]);

            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Lupa password: gagal menyimpan token: ' . $e->getMessage());
            return false;
        }

        $link = $base . '/auth/reset_password.php?token=' . $token;
        $name = (string) $user['name'];
        $mins = PR_TTL_MINUTES;

        $text = "Halo $name,\n\n"
              . "Kami menerima permintaan untuk mengatur ulang password akun Bian's Cake kamu.\n"
              . "Buka link berikut untuk membuat password baru (berlaku $mins menit, hanya bisa dipakai sekali):\n\n"
              . "$link\n\n"
              . "Jika bukan kamu yang meminta, abaikan email ini. Password kamu tidak berubah.\n\n"
              . "Bian's Cake";
        $html = '<p>Halo ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>'
              . "<p>Kami menerima permintaan untuk mengatur ulang password akun Bian's Cake kamu.</p>"
              . '<p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Buat password baru</a><br>'
              . "<small>Link berlaku $mins menit dan hanya bisa dipakai sekali.</small></p>"
              . '<p>Jika tombol tidak bisa dibuka, salin alamat ini ke browser:<br>'
              . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</p>'
              . '<p>Jika bukan kamu yang meminta, abaikan email ini. Password kamu tidak berubah.</p>'
              . "<p>Bian's Cake</p>";

        $sent = mail_send((string) $user['email'], $name, "Atur ulang password Bian's Cake", $html, $text);

        if (!$sent) {
            // Email gagal: link tidak ada gunanya, batalkan.
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id')->execute(['id' => $id]);
        }

        return $sent;
    }
}

if (!function_exists('pr_token_is_valid')) {
    /** Token (teks mentah dari URL) masih berlaku dan belum dipakai? */
    function pr_token_is_valid(PDO $pdo, $token): bool
    {
        if (!pr_token_format_ok($token)) {
            return false;
        }
        $stmt = $pdo->prepare(
            'SELECT 1 FROM password_resets
              WHERE token_hash = :h AND used_at IS NULL AND expires_at > NOW() LIMIT 1'
        );
        $stmt->execute(['h' => pr_hash($token)]);
        return (bool) $stmt->fetchColumn();
    }
}

if (!function_exists('pr_apply')) {
    /**
     * Pasang password baru. Atomik: token dikunci, password diganti, semua token
     * milik user ditandai terpakai. Mengembalikan data user atau null jika token tidak valid.
     */
    function pr_apply(PDO $pdo, string $token, string $newPassword): ?array
    {
        if (!pr_token_format_ok($token)) {
            return null;
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, user_id FROM password_resets
                  WHERE token_hash = :h AND used_at IS NULL AND expires_at > NOW()
                  LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['h' => pr_hash($token)]);
            $row = $stmt->fetch();
            if (!$row) {
                $pdo->rollBack();
                return null;
            }

            $pdo->prepare('UPDATE users SET password = :p WHERE id = :id')
                ->execute(['p' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $row['user_id']]);

            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = :u AND used_at IS NULL')
                ->execute(['u' => $row['user_id']]);

            $stmt = $pdo->prepare('SELECT name, email FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $row['user_id']]);
            $user = $stmt->fetch() ?: null;

            $pdo->commit();
            return $user;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Lupa password: gagal memasang password baru: ' . $e->getMessage());
            return null;
        }
    }
}

// ------------------------------------------------------------------
// Mode 'direct' (sederhana, tanpa email). Lihat config/auth.php.
// ------------------------------------------------------------------
const PR_DIRECT_TTL = 600;   // detik: waktu untuk mengisi password baru setelah email diterima

if (!function_exists('pr_mode')) {
    /** 'direct' (default) atau 'email'. */
    function pr_mode(): string
    {
        $file = __DIR__ . '/../config/auth.php';
        $cfg  = is_file($file) ? (array) require $file : [];
        return (($cfg['reset_mode'] ?? 'direct') === 'email') ? 'email' : 'direct';
    }
}

if (!function_exists('pr_direct_start')) {
    /**
     * Mulai reset langsung untuk $email.
     * Mengembalikan ['ok' => bool, 'error' => string].
     */
    function pr_direct_start(PDO $pdo, string $email): array
    {
        $stmt = $pdo->prepare('SELECT id, role FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['ok' => false, 'error' => 'Email belum terdaftar.'];
        }
        if ($user['role'] !== 'customer') {
            return ['ok' => false, 'error' => 'Akun ini tidak bisa direset lewat halaman ini. Hubungi pemilik website.'];
        }

        session_regenerate_id(true);
        $_SESSION['reset_user_id'] = (int) $user['id'];
        $_SESSION['reset_until']   = time() + PR_DIRECT_TTL;

        return ['ok' => true, 'error' => ''];
    }
}

if (!function_exists('pr_direct_user_id')) {
    /** ID user yang sedang boleh mengganti password, atau null jika tidak ada / kedaluwarsa. */
    function pr_direct_user_id(): ?int
    {
        $id    = $_SESSION['reset_user_id'] ?? null;
        $until = $_SESSION['reset_until'] ?? 0;
        if (!is_int($id) || $id < 1 || !is_int($until) || $until < time()) {
            pr_direct_clear();
            return null;
        }
        return $id;
    }
}

if (!function_exists('pr_direct_clear')) {
    function pr_direct_clear(): void
    {
        unset($_SESSION['reset_user_id'], $_SESSION['reset_until']);
    }
}

if (!function_exists('pr_direct_apply')) {
    /** Pasang password baru untuk pelanggan $userId. true jika berhasil. */
    function pr_direct_apply(PDO $pdo, int $userId, string $newPassword): bool
    {
        $stmt = $pdo->prepare("UPDATE users SET password = :p WHERE id = :id AND role = 'customer'");
        $stmt->execute(['p' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $userId]);
        return $stmt->rowCount() === 1;
    }
}
