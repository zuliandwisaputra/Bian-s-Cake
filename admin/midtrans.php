<?php
/**
 * Admin - Status Midtrans: memeriksa pengaturan pembayaran online TANPA menampilkan kunci.
 *  - mode Sandbox / Production, kunci sudah diisi atau belum, kunci tertukar
 *    (isi kunci tidak pernah dikirim ke browser, sebagian pun tidak)
 *  - ekstensi cURL, letak file midtrans.local.php (config/secrets.php), ca_bundle
 *  - tombol "Tes koneksi" (POST + CSRF): menanyakan transaksi yang pasti tidak ada ke Midtrans.
 *    Jawaban "transaksi tidak ditemukan" berarti tersambung dan Server Key diterima.
 * Halaman ini hanya membaca pengaturan; tidak mengubah data apa pun.
 * Kunci diisi di midtrans.local.php (lihat config/secrets.php dan docs/PANDUAN-MIDTRANS.md).
 */

require_once __DIR__ . '/../includes/admin_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/midtrans.php';

$cfg        = midtrans_config();
$serverKey  = trim((string) $cfg['server_key']);
$clientKey  = trim((string) $cfg['client_key']);
$production = !empty($cfg['is_production']);
$place      = bc_secret_place('midtrans');   // outside | config | none
$localFile  = $place !== 'none';
$caBundle   = trim((string) $cfg['ca_bundle']);

// ---------- Pemeriksaan pengaturan ----------
$warnings = [];
$placeOk  = $place === 'outside' || ($place === 'config' && bc_is_local_host());   // config/ wajar di Laragon
if ($place === 'config' && !bc_is_local_host()) {
    $warnings[] = 'File kunci masih di folder config/ di dalam website. Saat online, pindahkan ke folder bianscake-secrets yang sejajar dengan public_html (di luar folder website) agar tidak bisa dijangkau dari internet.';
}
if (!$localFile) {
    $warnings[] = 'File midtrans.local.php belum ada. Salin config/midtrans.local.example.php menjadi midtrans.local.php di folder bianscake-secrets (di luar folder website) atau di config/, lalu isi kuncinya.';
}
if ($serverKey === '' || $clientKey === '') {
    $warnings[] = 'Server Key dan Client Key harus diisi keduanya di midtrans.local.php.';
}
if ($serverKey !== '' && stripos($serverKey, 'client') !== false) {
    $warnings[] = 'Isi server_key terlihat seperti Client Key. Periksa apakah kedua kunci tertukar.';
}
if ($clientKey !== '' && stripos($clientKey, 'server') !== false) {
    $warnings[] = 'Isi client_key terlihat seperti Server Key. Server Key rahasia dan tidak boleh dipakai di browser; periksa apakah kedua kunci tertukar.';
}
foreach (['Server Key' => $serverKey, 'Client Key' => $clientKey] as $label => $key) {
    if ($key === '') {
        continue;
    }
    $isSandboxKey = stripos($key, 'SB-') === 0;
    if (!$production && !$isSandboxKey) {
        $warnings[] = "$label tidak diawali \"SB-\" (kunci Sandbox biasanya diawali SB-), padahal mode masih Sandbox. Mungkin ini kunci Production.";
    }
    if ($production && $isSandboxKey) {
        $warnings[] = "$label diawali \"SB-\" (kunci Sandbox), padahal is_production = true. Ganti dengan kunci Production.";
    }
    if (preg_match('/\s/', $key) === 1) {
        $warnings[] = "$label mengandung spasi. Salin ulang kuncinya tanpa spasi.";
    }
}
if ($caBundle !== '' && !is_file($caBundle)) {
    $warnings[] = 'File ca_bundle tidak ditemukan: ' . $caBundle . '. Periksa lokasinya atau kosongkan baris itu.';
}
$curlOk = function_exists('curl_init');
if (!$curlOk) {
    $warnings[] = 'Ekstensi PHP cURL belum aktif. Di Laragon: Menu -> PHP -> Extensions -> curl, lalu Reload.';
}

// ---------- Tes koneksi (POST) ----------
$test = null;   // ['type' => ok|error, 'title' => ..., 'detail' => ...]
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $test = ['type' => 'error', 'title' => 'Sesi tidak valid', 'detail' => 'Muat ulang halaman lalu tekan Tes koneksi lagi.'];
    } elseif (!midtrans_ready()) {
        $test = ['type' => 'error', 'title' => 'Kunci belum lengkap', 'detail' => 'Isi Server Key dan Client Key di config/midtrans.local.php terlebih dahulu.'];
    } else {
        $res = midtrans_fetch_status('BC-CEK-' . bin2hex(random_bytes(6)));
        if ($res['ok']) {
            $test = ['type' => 'ok', 'title' => 'Tersambung ke Midtrans ' . ($production ? 'Production' : 'Sandbox'),
                     'detail' => 'Server Key diterima. Langkah berikutnya: coba pesan kue sebagai pelanggan lalu bayar.'];
        } elseif (strpos($res['error'], '403') !== false) {
            $test = ['type' => 'error', 'title' => 'Server Key belum punya izin yang dibutuhkan',
                     'detail' => 'Di dashboard Midtrans (Settings -> Access Keys -> Server Keys), ubah izin kunci ini: Snap Checkout = Write dan Core API = Read, lalu tes lagi.'];
        } elseif (strpos($res['error'], '401') !== false) {
            $test = ['type' => 'error', 'title' => 'Server Key ditolak Midtrans',
                     'detail' => 'Kunci salah salin, atau kunci Sandbox/Production tertukar dengan pengaturan is_production. Salin ulang dari dashboard Midtrans: Settings -> Access Keys (pastikan lingkungan yang sama).'];
        } elseif (stripos($res['error'], 'certificate') !== false || stripos($res['error'], 'SSL') !== false) {
            $test = ['type' => 'error', 'title' => 'Masalah sertifikat SSL di komputer ini',
                     'detail' => 'Di config/midtrans.local.php, aktifkan baris \'ca_bundle\' => \'C:/laragon/etc/ssl/cacert.pem\' (hapus // di depannya), simpan, lalu tes lagi. Pesan asli: ' . $res['error']];
        } else {
            $test = ['type' => 'error', 'title' => 'Belum bisa tersambung ke Midtrans',
                     'detail' => 'Periksa koneksi internet komputer ini lalu tes lagi. Pesan asli: ' . $res['error']];
        }
    }
}

// Alamat notifikasi untuk diisi di dashboard Midtrans (setelah website online)
$host        = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$https       = bc_is_https();
$baseEncoded = implode('/', array_map('rawurlencode', explode('/', (string) $baseUrl)));
$notifyUrl   = ($https ? 'https://' : 'http://') . $host . $baseEncoded . '/customer/midtrans_notify.php';
$isLocal     = preg_match('/^(localhost|127\.|192\.168\.|10\.)/i', $host) === 1;

$ready       = $serverKey !== '' && $clientKey !== '' && $curlOk;
$pageTitle   = "Status Midtrans - Admin Bian's Cake";
$adminActive = 'midtrans';

require __DIR__ . '/../includes/admin_header.php';
?>
            <header class="adm-head">
                <div>
                    <h1 class="adm-title">Status Midtrans</h1>
                    <p class="adm-subtitle">Periksa pengaturan pembayaran online sebelum pelanggan membayar.</p>
                </div>
            </header>

<?php if ($test !== null): ?>
            <p class="alert <?= $test['type'] === 'ok' ? 'alert--ok' : 'alert--error' ?> adm-flash" role="status"><?= icon($test['type'] === 'ok' ? 'check-circle' : 'alert') ?><span><strong><?= e($test['title']) ?>.</strong> <?= e($test['detail']) ?></span></p>
<?php endif; ?>

            <div class="od-layout">
                <div class="od-main">
                    <section class="adm-card" aria-labelledby="mt-setting">
                        <h2 class="adm-card__title" id="mt-setting"><?= icon('wallet') ?> Pengaturan</h2>
                        <dl class="adm-dl">
                            <div><dt>Mode</dt><dd><span class="badge <?= $production ? 'badge--ok' : 'badge--wait' ?>"><?= $production ? 'Production (uang sungguhan)' : 'Sandbox (uji coba)' ?></span></dd></div>
                            <div><dt>Server Key</dt><dd><?= $serverKey !== '' ? '<span class="badge badge--ok">Sudah diisi</span>' : '<span class="badge badge--danger">Belum diisi</span>' ?></dd></div>
                            <div><dt>Client Key</dt><dd><?= $clientKey !== '' ? '<span class="badge badge--ok">Sudah diisi</span>' : '<span class="badge badge--danger">Belum diisi</span>' ?></dd></div>
                            <div><dt>File kunci</dt><dd><?= $place === 'outside' ? '<span class="badge badge--ok">Di luar folder website</span>' : ($place === 'config' ? '<span class="badge ' . ($placeOk ? 'badge--ok' : 'badge--wait') . '">Di folder config/</span>' : '<span class="badge badge--danger">Belum ada</span>') ?></dd></div>
                            <div><dt>Ekstensi cURL</dt><dd><?= $curlOk ? '<span class="badge badge--ok">Aktif</span>' : '<span class="badge badge--danger">Belum aktif</span>' ?></dd></div>
                            <div><dt>Batas bayar</dt><dd><?= (int) max(1, (int) $cfg['expiry_hours']) ?> jam setelah pesanan dibuat</dd></div>
                        </dl>
<?php if ($warnings): ?>
                        <div class="alert alert--info" role="alert">
                            <?= icon('alert') ?>
                            <div>
                                <strong>Perlu diperiksa:</strong>
                                <ul class="mt-list">
<?php foreach ($warnings as $w): ?>
                                    <li><?= e($w) ?></li>
<?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
<?php endif; ?>
                    </section>

                    <section class="adm-card" aria-labelledby="mt-try">
                        <h2 class="adm-card__title" id="mt-try"><?= icon('receipt') ?> Coba bayar (mode Sandbox)</h2>
                        <ol class="mt-steps">
                            <li>Keluar dari akun admin, masuk sebagai pelanggan, pilih kue, lalu <strong>Beli Sekarang</strong> sampai langkah <strong>Bayar Sekarang</strong>.</li>
                            <li>Di popup Midtrans pilih <strong>kartu kredit</strong>: <code>4811 1111 1111 1114</code>, CVV <code>123</code>, masa berlaku tahun depan, OTP <code>112233</code>. Atau pilih transfer bank/QRIS lalu bayar di <a href="https://simulator.sandbox.midtrans.com/" target="_blank" rel="noopener noreferrer">simulator Midtrans</a>.</li>
                            <li>Kembali ke website dan klik <strong>Periksa status</strong>. Status berubah menjadi <strong>Pembayaran Berhasil</strong>, dan di Kelola Pesanan menjadi <strong>Dibayar</strong>.</li>
                        </ol>
                    </section>
                </div>

                <aside class="od-side">
                    <section class="adm-card" aria-labelledby="mt-test">
                        <h2 class="adm-card__title" id="mt-test"><?= icon('shield') ?> Tes koneksi</h2>
                        <p class="adm-note">Menanyakan satu transaksi uji ke Midtrans memakai Server Key. Tidak membuat pesanan dan tidak menarik uang.</p>
                        <form method="post" action="midtrans.php">
                            <?= csrf_field() ?>
                            <button class="btn btn--block" type="submit"<?= $ready ? '' : ' disabled' ?>><?= icon('shield') ?> Tes koneksi</button>
                        </form>
<?php if (!$ready): ?>
                        <p class="adm-note">Isi kedua kunci dan aktifkan cURL dulu agar tes bisa dijalankan.</p>
<?php endif; ?>
                    </section>

                    <section class="adm-card" aria-labelledby="mt-notify">
                        <h2 class="adm-card__title" id="mt-notify"><?= icon('bell') ?> Notification URL</h2>
<?php if ($isLocal): ?>
                        <p class="adm-note">Website masih berjalan di komputer sendiri (localhost), jadi Midtrans belum bisa mengirim kabar otomatis. Tidak masalah: status dicek langsung saat pelanggan membuka halaman pembayaran atau menekan <strong>Periksa status</strong>.</p>
                        <p class="adm-note">Setelah website online, isi alamat ini di dashboard Midtrans (Settings &rarr; Payment &rarr; Payment Notification URL), dengan domainmu:</p>
                        <code class="mt-url">https://domainkamu.com/customer/midtrans_notify.php</code>
<?php else: ?>
                        <p class="adm-note">Isi alamat ini di dashboard Midtrans (Settings &rarr; Payment &rarr; Payment Notification URL):</p>
                        <code class="mt-url"><?= e($notifyUrl) ?></code>
<?php endif; ?>
                    </section>
                </aside>
            </div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
