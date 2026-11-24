<?php
/**
 * Admin - Login Google: status "Masuk dengan Google" tanpa menampilkan kunci utuh.
 *  - Client ID / Client Secret terisi atau belum (disamarkan), format kunci, kunci tertukar
 *  - file config/google.local.php, ekstensi cURL, kolom users.google_sub di database
 *  - Redirect URI yang harus didaftarkan di Google Cloud (bisa disalin)
 *  - jumlah pelanggan yang sudah tertaut dengan akun Google
 * Halaman ini hanya membaca pengaturan. Langkah lengkap: docs/PANDUAN-GOOGLE-LOGIN.md.
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/google_auth.php';

$cfg       = google_config();
$clientId  = trim((string) $cfg['client_id']);
$secret    = trim((string) $cfg['client_secret']);
$localFile = is_file(__DIR__ . '/../config/google.local.php');
$hasCurl   = function_exists('curl_init');
$dbReady   = google_db_ready($pdo);
$ready     = google_ready() && $hasCurl && $dbReady;
$redirect  = google_redirect_uri();

$linked = null;
if ($dbReady) {
    try {
        $linked = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE google_sub IS NOT NULL AND role = 'customer'")->fetchColumn();
    } catch (PDOException $e) {
        error_log('Gagal menghitung akun Google: ' . $e->getMessage());
    }
}

$mask = static fn(string $v, int $keep = 6): string => $v === '' ? '' : substr($v, 0, $keep) . '••••••' . substr($v, -4);

$warnings = [];
if (!$localFile) {
    $warnings[] = 'File config/google.local.php belum ada. Salin dari config/google.local.example.php lalu isi Client ID dan Client Secret.';
}
if ($clientId === '' || $secret === '') {
    $warnings[] = 'Client ID dan Client Secret harus diisi keduanya. Selama belum lengkap, tombol "Masuk dengan Google" tidak ditampilkan.';
}
if ($clientId !== '' && !preg_match('/\.apps\.googleusercontent\.com$/', $clientId)) {
    $warnings[] = 'Client ID biasanya diakhiri ".apps.googleusercontent.com". Periksa apakah yang disalin sudah benar.';
}
if ($secret !== '' && preg_match('/\.apps\.googleusercontent\.com$/', $secret)) {
    $warnings[] = 'Isi client_secret terlihat seperti Client ID. Periksa apakah kedua kunci tertukar.';
}
foreach (['Client ID' => $clientId, 'Client Secret' => $secret] as $label => $value) {
    if ($value !== '' && preg_match('/\s/', $value) === 1) {
        $warnings[] = "$label mengandung spasi. Salin ulang tanpa spasi.";
    }
}
if (!$hasCurl) {
    $warnings[] = 'Ekstensi PHP cURL belum aktif. Aktifkan di Laragon (Menu -> PHP -> Extensions -> curl) atau di pengaturan PHP hosting.';
}
if (!$dbReady) {
    $warnings[] = 'Kolom users.google_sub belum ada. Jalankan database/update_database.sql di HeidiSQL.';
}
$host = (string) parse_url($redirect, PHP_URL_HOST);
if (strpos($redirect, 'http://') === 0 && !in_array($host, ['localhost', '127.0.0.1'], true)) {
    $warnings[] = 'Google hanya menerima Redirect URI ber-https, kecuali localhost. Aktifkan HTTPS di hosting, atau buka website lewat http://localhost/... saat mencoba di Laragon.';
}

$pageTitle   = "Login Google - Admin Bian's Cake";
$adminActive = 'google';

require __DIR__ . '/../includes/admin_header.php';

$row = static function (string $label, string $value, bool $ok) {
    echo '<div><dt>' . e($label) . '</dt><dd><span class="badge ' . ($ok ? 'badge--ok' : 'badge--wait') . '">' . e($value) . '</span></dd></div>';
};
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Login Google</h1>
                    <p class="adm-subtitle">Pembeli bisa masuk atau daftar dengan akun Google, tanpa mengisi formulir dan password.</p>
                </div>
            </header>

            <div class="acc-grid">
                <section class="adm-card" aria-labelledby="g-status">
                    <h2 class="adm-card__title" id="g-status"><?= icon($ready ? 'check-circle' : 'alert') ?> <?= $ready ? 'Aktif' : 'Belum aktif' ?></h2>
                    <dl class="adm-dl">
                        <?php $row('Client ID', $clientId !== '' ? $mask($clientId, 8) : 'Belum diisi', $clientId !== ''); ?>
                        <?php $row('Client Secret', $secret !== '' ? $mask($secret, 7) : 'Belum diisi', $secret !== ''); ?>
                        <?php $row('File config/google.local.php', $localFile ? 'Ada' : 'Belum ada', $localFile); ?>
                        <?php $row('Ekstensi cURL', $hasCurl ? 'Aktif' : 'Belum aktif', $hasCurl); ?>
                        <?php $row('Database', $dbReady ? 'Siap' : 'Perlu update_database.sql', $dbReady); ?>
<?php if ($linked !== null): ?>
                        <div><dt>Pelanggan memakai Google</dt><dd><strong><?= $linked ?></strong> akun</dd></div>
<?php endif; ?>
                    </dl>
<?php if ($warnings): ?>
                    <ul class="g-warn">
<?php foreach ($warnings as $w): ?>
                        <li><?= icon('alert', 'ico--sm') ?><span><?= e($w) ?></span></li>
<?php endforeach; ?>
                    </ul>
<?php endif; ?>
                </section>

                <section class="adm-card" aria-labelledby="g-redirect">
                    <h2 class="adm-card__title" id="g-redirect"><?= icon('login') ?> Redirect URI</h2>
                    <p class="adm-note">Daftarkan alamat ini di Google Cloud Console &rarr; <strong>Clients</strong> &rarr; client Web &rarr; <strong>Authorized redirect URIs</strong>. Harus sama persis.</p>
                    <div class="g-copy">
                        <input class="input" type="text" id="g-redirect-uri" value="<?= e($redirect) ?>" readonly aria-label="Redirect URI">
                        <button class="btn btn--ghost btn--sm" type="button" data-copy="#g-redirect-uri">Salin</button>
                    </div>
                    <p class="adm-note">Saat sudah online di hosting, buka halaman ini dari alamat hosting lalu tambahkan juga Redirect URI yang muncul (berawalan https://).</p>
                    <ol class="g-steps">
                        <li>Buka <strong>console.cloud.google.com</strong>, buat atau pilih project.</li>
                        <li><strong>Google Auth Platform</strong> &rarr; isi nama aplikasi &amp; email dukungan, pilih <strong>External</strong>.</li>
                        <li><strong>Clients</strong> &rarr; <strong>Create client</strong> &rarr; tipe <strong>Web application</strong> &rarr; tempel Redirect URI di atas.</li>
                        <li>Salin <strong>Client ID</strong> dan <strong>Client secret</strong> ke <code>config/google.local.php</code>.</li>
                        <li><strong>Audience</strong> &rarr; <strong>Publish app</strong> agar semua akun Google bisa masuk (selama mode Testing, hanya test users).</li>
                    </ol>
                    <p class="adm-note">Panduan lengkap: <code>docs/PANDUAN-GOOGLE-LOGIN.md</code>. Akun admin tetap masuk dengan email dan password.</p>
                </section>
            </div>
            <script>
                document.querySelectorAll('[data-copy]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var input = document.querySelector(btn.getAttribute('data-copy'));
                        input.select();
                        var done = function () { btn.textContent = 'Tersalin'; setTimeout(function () { btn.textContent = 'Salin'; }, 1800); };
                        if (navigator.clipboard) { navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); }); }
                        else { document.execCommand('copy'); done(); }
                    });
                });
            </script>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
