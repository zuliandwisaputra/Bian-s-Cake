<?php
/**
 * Langkah setelah pengguna terbukti pemilik akun, dipakai login email/password (auth/login.php)
 * dan Masuk dengan Google (auth/google_callback.php):
 *   - ganti ID sesi (cegah session fixation) lalu simpan data pengguna di sesi
 *   - kembalikan keranjang customer yang tersimpan (digabung dengan keranjang tamu)
 *   - tentukan halaman berikutnya: lanjut pemesanan bila tadi sedang memesan, atau beranda/dashboard
 * Mengembalikan alamat tujuan relatif terhadap folder auth/.
 */

require_once __DIR__ . '/order_guard.php';
require_once __DIR__ . '/cart.php';

function auth_complete_login(PDO $pdo, array $user): string
{
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['name']    = (string) $user['name'];
    $_SESSION['email']   = (string) $user['email'];   // ditampilkan di menu akun (navbar)
    $_SESSION['role']    = (string) $user['role'];

    cart_restore($pdo);

    // Jika sebelumnya ingin memesan, customer kembali ke halaman pemesanan
    // (alamat dibangun server dari niat pesan di session, bukan dari URL).
    $intent = order_intent_get();
    order_intent_clear();

    if ($user['role'] === 'customer' && $intent !== null) {
        return '../customer/' . order_intent_path($intent);
    }
    if ($user['role'] === 'customer') {
        // Animasi pembuka "kue dihias" sekali di halaman berikutnya (includes/intro.php).
        // Tidak dipakai saat melanjutkan pemesanan agar checkout tidak disela.
        $_SESSION['bc_intro'] = true;
        return '../customer/index.php';
    }
    return '../admin/index.php';
}

/** Pesan galat sekali tampil untuk halaman masuk/daftar (mis. dari Masuk dengan Google). */
function auth_flash_set(string $message): void
{
    $_SESSION['auth_error'] = $message;
}

function auth_flash_pull(): string
{
    $message = is_string($_SESSION['auth_error'] ?? null) ? $_SESSION['auth_error'] : '';
    unset($_SESSION['auth_error']);
    return $message;
}
