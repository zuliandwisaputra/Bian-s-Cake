<?php
/**
 * Admin - Login Google: status "Masuk dengan Google" TANPA menampilkan kunci.
 *  - Client ID / Client Secret sudah diisi atau belum, format kunci, kunci tertukar
 *    (isi kunci tidak pernah dikirim ke browser, sebagian pun tidak)
 *  - letak file google.local.php (config/secrets.php), ekstensi cURL, kolom users.google_sub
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
$place     = bc_secret_place('google');   // outside | config | none
$localFile = $place !== 'none';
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

$warnings = [];
$placeOk  = $place === 'outside' || ($place === 'config' && bc_is_local_host());   // config/ wajar di Laragon
if ($place === 'config' && !bc_is_local_host()) {
    $warnings[] = 'File kunci masih di folder config/ di dalam website. Saat online, pindahkan ke folder bianscake-secrets yang sejajar dengan public_html (di luar folder website) agar tidak bisa dijangkau dari internet.';
}
if (!$localFile) {
    $warnings[] = 'File google.local.php belum ada. Salin config/google.local.example.php menjadi google.local.php di folder bianscake-secrets (di luar folder website) atau di config/, lalu isi Client ID dan Client Secret.';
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
                        <?php $row('Client ID', $clientId !== '' ? 'Sudah diisi' : 'Belum diisi', $clientId !== ''); ?>
                        <?php $row('Client Secret', $secret !== '' ? 'Sudah diisi' : 'Belum diisi', $secret !== ''); ?>
                        <?php $row('File kunci', $place === 'outside' ? 'Di luar folder website' : ($place === 'config' ? 'Di folder config/' : 'Belum ada'), $placeOk); ?>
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
                        <li>Salin <strong>Client ID</strong> dan <strong>Client secret</strong> ke <code>google.local.php</code> (folder <code>bianscake-secrets</code> di luar folder website, atau <code>config/</code> saat di Laragon).</li>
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
