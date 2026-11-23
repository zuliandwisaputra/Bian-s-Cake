<?php
/**
 * Data kontak Bian's Cake: SATU sumber untuk halaman Kontak (customer/contact.php), footer
 * (includes/footer.php), kartu "Mampir ke toko kami" di beranda, dan lokasi ambil di pemesanan.
 * Ubah di sini jika ada perubahan; semuanya ikut berubah.
 * Nilai kosong = bagian itu tidak ditampilkan (footer) / ikon tanpa link (halaman Kontak).
 */

return [
    'address'       => 'Balongan, Kec. Balongan, Kabupaten Indramayu, Jawa Barat',
    'email'         => 'BianCake@gmail.com',
    'phone'         => '0893783688',
    'instagram_url' => 'https://www.instagram.com/bianscake_?exln=cWU0bGsxMndsanUy',
    'facebook_url'  => 'https://www.facebook.com/share/1ErgQcEZXU/',   // isi URL profil/halaman Facebook; kosong = ikon tampil tanpa link

    // ---------- Lokasi toko (peta di halaman Kontak, beranda, footer, pemesanan) ----------
    // Titik yang ditunjuk peta. PALING TEPAT pakai koordinat toko:
    //   buka Google Maps > klik kanan tepat di toko > klik angka koordinat paling atas
    //   (otomatis tersalin) > tempel di sini, mis. '-6.3712, 108.3956'.
    // Boleh juga nama toko seperti yang terdaftar di Google Maps. Kosong = memakai alamat di atas.
    'maps_query'    => "Bian's Cake, Balongan, Indramayu",
    // Tautan "Bagikan" dari Google Maps (mis. https://maps.app.goo.gl/xxxx). Kosong = dibuat otomatis.
    'maps_url'      => '',
    // Jam buka toko. Kosong = bagian jam buka tidak ditampilkan. Contoh pengisian:
    //   'hours' => [
    //       ['days' => 'Senin - Sabtu', 'time' => '08.00 - 20.00'],
    //       ['days' => 'Minggu',        'time' => '09.00 - 17.00'],
    //   ],
    'hours'         => [],
];
