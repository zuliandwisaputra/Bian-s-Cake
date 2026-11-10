<?php
/**
 * Pengirim email sederhana untuk Bian's Cake.
 * Pengaturan ada di config/mail.php (driver 'log' atau 'smtp').
 *
 *   require_once __DIR__ . '/mailer.php';
 *   $ok = mail_send('a@b.com', 'Nama', 'Judul', '<p>HTML</p>', 'Teks biasa');
 *
 * Mengembalikan true jika email terkirim (atau tertulis ke log), false jika gagal.
 * Detail kegagalan hanya masuk error_log server, tidak ditampilkan ke pengunjung.
 */

if (!function_exists('mail_config')) {
    function mail_config(): array
    {
        static $cfg = null;
        if ($cfg === null) {
            $file = __DIR__ . '/../config/mail.php';
            $cfg  = is_file($file) ? (array) require $file : [];
            $cfg += [
                'driver' => 'log', 'base_url' => '', 'host' => '', 'port' => 587,
                'secure' => 'tls', 'username' => '', 'password' => '',
                'from_email' => '', 'from_name' => "Bian's Cake",
            ];
        }
        return $cfg;
    }
}

if (!function_exists('mail_base_url')) {
    /**
     * Alamat dasar website untuk link di email.
     * Dari config (base_url); jika kosong dan driver 'log', dari request saat ini.
     * Untuk driver 'smtp' tanpa base_url: kosong (email tidak dikirim).
     */
    function mail_base_url(): string
    {
        $cfg  = mail_config();
        $base = rtrim(trim((string) $cfg['base_url']), '/');
        if ($base !== '') {
            return $base;
        }
        if ($cfg['driver'] !== 'log') {
            return '';
        }

        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '' || !preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) {
            return '';
        }
        $https  = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        // .../auth/forgot_password.php -> .../ (folder induk dari "auth")
        $root = dirname(dirname($script));
        $root = ($root === '/' || $root === '.') ? '' : $root;

        return ($https ? 'https://' : 'http://') . $host . implode('/', array_map('rawurlencode', explode('/', $root)));
    }
}

if (!function_exists('mail_fail')) {
    /**
     * Catat kegagalan kirim email: ke error_log server DAN ke storage/mail.log.php
     * (supaya mudah dibaca saat development). Tidak pernah berisi password.
     */
    function mail_fail(string $message): void
    {
        error_log('Email: ' . $message);
        $dir = __DIR__ . '/../storage';
        if (is_dir($dir)) {
            $file   = $dir . '/mail.log.php';
            $header = is_file($file) ? '' : "<?php http_response_code(404); exit; ?>\n";
            @file_put_contents($file, $header . '==== ' . date('Y-m-d H:i:s') . " ====\nGAGAL KIRIM EMAIL: " . $message . "\n\n", FILE_APPEND | LOCK_EX);
        }
    }
}

if (!function_exists('mail_send')) {
    function mail_send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody): bool
    {
        $cfg = mail_config();

        // Cegah header injection: tidak boleh ada baris baru pada alamat/judul.
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $toEmail . $toName . $subject)) {
            mail_fail('alamat atau judul tidak valid.');
            return false;
        }

        if ($cfg['driver'] === 'log') {
            return mail_write_log($toEmail, $subject, $textBody);
        }

        if ($cfg['driver'] !== 'smtp') {
            mail_fail('driver email tidak dikenal di config/mail.php (pakai \'log\' atau \'smtp\').');
            return false;
        }

        foreach (['host', 'username', 'password', 'from_email'] as $key) {
            if (trim((string) $cfg[$key]) === '') {
                mail_fail("config/mail.php belum lengkap: '$key' masih kosong.");
                return false;
            }
        }

        $dir = __DIR__ . '/../vendor/phpmailer/';
        foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $f) {
            if (!is_file($dir . $f)) {
                mail_fail('file PHPMailer tidak ditemukan di folder vendor/phpmailer.');
                return false;
            }
            require_once $dir . $f;
        }

        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = (string) $cfg['host'];
            $mail->Port       = (int) $cfg['port'];
            $mail->SMTPAuth   = true;
            $mail->Username   = (string) $cfg['username'];
            $mail->Password   = (string) $cfg['password'];
            $mail->SMTPSecure = $cfg['secure'] === 'ssl' ? 'ssl' : 'tls';
            $mail->Timeout    = 10;   // batas sambung ke server SMTP (detik)
            $mail->getSMTPInstance()->Timelimit = 15;   // batas tunggu balasan server (default PHPMailer 300 detik)
            $mail->CharSet    = 'UTF-8';
            $mail->setFrom((string) $cfg['from_email'], (string) $cfg['from_name']);
            $mail->addAddress($toEmail, $toName);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $textBody;
            $mail->send();
            return true;
        } catch (Throwable $e) {
            mail_fail('SMTP gagal: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('mail_write_log')) {
    function mail_write_log(string $toEmail, string $subject, string $textBody): bool
    {
        $dir = __DIR__ . '/../storage';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            error_log('Email: folder storage tidak bisa dibuat.');
            return false;
        }
        // File log berawalan kode PHP yang langsung berhenti: kalau ada yang membukanya
        // lewat browser, yang tampil hanya halaman kosong (aman di Apache maupun Nginx).
        $file   = $dir . '/mail.log.php';
        $header = is_file($file) ? '' : "<?php http_response_code(404); exit; ?>\n";
        $entry  = $header . "==== " . date('Y-m-d H:i:s') . " ====\n"
               . "Kepada : $toEmail\n"
               . "Judul  : $subject\n\n"
               . $textBody . "\n\n";

        return @file_put_contents($file, $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}
