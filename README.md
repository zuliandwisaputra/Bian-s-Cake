<p align="center">
  <img src="docs/banner.png" alt="Bian's Cake: website toko kue ulang tahun dan kue basah" width="100%">
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white" alt="PHP 8.x">
  <img src="https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white" alt="MySQL 8">
  <img src="https://img.shields.io/badge/Pembayaran-Midtrans_Snap-0A2540" alt="Midtrans Snap">
  <img src="https://img.shields.io/badge/Tanpa_framework-PHP_native-B0275C" alt="PHP native">
  <img src="https://img.shields.io/badge/Status-dalam_pengembangan-FFE8A3" alt="Status: dalam pengembangan">
</p>

# Bian's Cake

Website toko kue **Bian's Cake** dari Balongan, Indramayu. Pelanggan bisa melihat menu
*birthday cake* dan kue basah, menyimpan pesanan di keranjang, memilih tanggal dan cara
pengiriman, lalu membayar online lewat **Midtrans**. Pemilik toko mengelola produk, pesanan,
dan status pengerjaan dari **panel admin**.

Dibangun dengan PHP native (tanpa framework) dan MySQL, sehingga mudah dijalankan di Laragon
maupun hosting PHP biasa.

## Daftar isi

- [Tampilan](#tampilan)
- [Fitur](#fitur)
- [Alur pesanan](#alur-pesanan)
- [Teknologi](#teknologi)
- [Menjalankan di komputer (Laragon)](#menjalankan-di-komputer-laragon)
- [Konfigurasi](#konfigurasi)
- [Struktur folder](#struktur-folder)
- [Rencana pengembangan](#rencana-pengembangan)
- [Tim](#tim)

## Tampilan

> Data produk dan pesanan pada gambar adalah data demo.

| Beranda | Best seller |
|:---:|:---:|
| <img src="docs/screenshots/beranda.jpg" alt="Beranda" width="420"> | <img src="docs/screenshots/best-seller.jpg" alt="Best seller di beranda" width="420"> |
| **Detail kue** | **Keranjang (pilih kue yang dipesan)** |
| <img src="docs/screenshots/detail-kue.jpg" alt="Detail kue" width="420"> | <img src="docs/screenshots/keranjang.jpg" alt="Keranjang dengan kotak centang" width="420"> |
| **Pemesanan: tanggal & kuota** | **Pemesanan: pengiriman** |
| <img src="docs/screenshots/pemesanan-tanggal.jpg" alt="Langkah tanggal dengan label kuota" width="420"> | <img src="docs/screenshots/pemesanan-pengiriman.jpg" alt="Langkah pengiriman" width="420"> |
| **Pemesanan: periksa lalu bayar** | **Pembayaran berhasil** |
| <img src="docs/screenshots/pemesanan-bayar.jpg" alt="Langkah bayar" width="420"> | <img src="docs/screenshots/pembayaran-berhasil.jpg" alt="Pembayaran berhasil" width="420"> |
| **Pesanan saya** | **Masuk (bisa dengan Google)** |
| <img src="docs/screenshots/pesanan-saya.jpg" alt="Pesanan saya" width="420"> | <img src="docs/screenshots/login.jpg" alt="Halaman masuk dengan tombol Masuk dengan Google" width="420"> |
| **Menu akun** | **Lokasi toko** |
| <img src="docs/screenshots/menu-akun.jpg" alt="Menu akun di pojok kanan atas" width="420"> | <img src="docs/screenshots/lokasi-toko.jpg" alt="Lokasi toko bergaya etalase dengan peta" width="420"> |

**Tampilan HP**

<img src="docs/screenshots/tampilan-hp.jpg" alt="Tampilan di HP: beranda, best seller, pilih tanggal, pesanan saya" width="100%">

**Panel admin**

| Dashboard | Detail pesanan |
|:---:|:---:|
| <img src="docs/screenshots/admin-dashboard.jpg" alt="Dashboard admin" width="420"> | <img src="docs/screenshots/admin-detail-pesanan.jpg" alt="Detail pesanan" width="420"> |
| **Kelola produk** | **Kuota pesanan** |
| <img src="docs/screenshots/admin-produk.jpg" alt="Kelola produk" width="420"> | <img src="docs/screenshots/admin-kuota.jpg" alt="Kuota pesanan per tanggal" width="420"> |
| **Histori pemesanan** | **Laporan penjualan** |
| <img src="docs/screenshots/admin-histori.jpg" alt="Histori pemesanan" width="420"> | <img src="docs/screenshots/admin-laporan.jpg" alt="Laporan penjualan dan produk terlaris" width="420"> |

## Fitur

### Untuk pelanggan
- **Menu kue** per kategori (Birthday Cake dan Kue Basah), pencarian nama kue, dan halaman detail dengan deskripsi serta spesifikasi.
- **Best seller** di beranda (ringkas, di atas pita pink bersprinkles; medali emas/perak/perunggu, pita TERLARIS untuk #1, bar popularitas; foto kue selalu utuh; tata letak `polaroid`, `etalase`, atau `papan` lewat `BEST_LAYOUT` di `includes/bestseller.php`): 4 kue yang paling banyak dibeli dari pesanan lunas 90 hari terakhir, lengkap dengan peringkat dan jumlah terjual, serta lencana "Terlaris #1" di daftar menu. Kue yang laris sampai stoknya habis tetap tampil dengan label "Stok habis". Tidak ada kue pengisi: selama belum ada penjualan, bagian ini tidak ditampilkan.
- **Stok terlihat** di setiap kue ("Stok 10", "Sisa 2", "Stok habis"); jumlah pesanan tidak bisa melebihi stok.
- **Lokasi toko**: bergaya etalase toko kue (kanopi bergaris, papan nama, maskot cupcake). Peta Google Maps di halaman Kontak (bagian *Lokasi toko*) dengan tombol Petunjuk arah, kartu "Mampir ke toko kami" di beranda, dan alamat di footer yang menuju peta. Titik peta, tautan Maps, dan jam buka diatur di `config/contact.php`.
- **Masuk/daftar dengan Google**: satu klik, akun pelanggan dibuat otomatis; akun lama dengan email yang sama ikut tertaut. Aktif setelah Client ID & Secret diisi ([panduan](docs/PANDUAN-GOOGLE-LOGIN.md)); akun admin tetap memakai password.
- **Menu akun** di pojok kanan atas: inisial dan "Halo, Nama" setelah masuk. Diklik untuk melihat nama lengkap, email, Pesanan saya, Keranjang, dan Keluar.
- **Keranjang** yang tersimpan di akun: isinya tetap ada setelah keluar lalu masuk lagi. Keranjang yang diisi sebelum login ikut digabung.
- **Pilih produk di keranjang**: centang kue yang ingin dipesan sekarang (atau "Pilih semua"). Hanya yang dicentang ikut ke pemesanan; sisanya tetap tersimpan di keranjang. Produk yang stoknya habis otomatis tidak dicentang.
- **Pemesanan 3 langkah**
  1. **Tanggal**: birthday cake dijadwalkan 3 atau 7 hari setelah pesan, lengkap dengan **tulisan di kue** (mis. "Happy Birthday Zeeshan").
  2. **Pengiriman**: diantar ke seluruh Kabupaten Indramayu (kecamatan, desa, RT/RW, alamat) dengan **ongkos kirim per kecamatan**, atau ambil sendiri di toko. Bisa menambah catatan untuk toko.
  3. **Bayar**: popup Midtrans Snap (QRIS, e-wallet, transfer bank/virtual account, kartu).
- **Pesanan saya** dan **lacak pesanan**: seperti di marketplace, pembeli melihat langkah pesanan (dibayar, kue sedang dibuat, sedang diantar / siap diambil, selesai) lengkap dengan jamnya, dan bisa membayar ulang pesanan yang belum dibayar.
- **WhatsApp**: tanya tentang kue tertentu dan tombol **Kue Kustom** dengan pesan pembuka otomatis.
- **Akun**: daftar, masuk, dan lupa password.

### Untuk admin
- **Dashboard**: total pendapatan, pesanan, pelanggan, produk, dan pesanan terbaru.
- **Kelola produk**: tambah, edit, nonaktifkan, dan hapus. Produk yang sudah punya riwayat pesanan hanya dinonaktifkan. Unggah foto (maksimal 5 MB) divalidasi dan dilengkapi pratinjau.
- **Stok**: diatur per produk, berkurang otomatis saat pesanan dibayar, dan dashboard memberi peringatan stok menipis.
- **Kelola pesanan**: verifikasi pembayaran manual, batalkan pesanan, dan majukan status pengerjaan (diproses, sedang diantar / siap diambil, selesai). Pembeli langsung melihat perubahannya.
- **Kabari via WhatsApp**: satu klik membuka chat ke nomor pembeli dengan pesan status yang sudah terisi.
- **Slip dapur**: halaman siap cetak berisi tanggal, kue, tulisan di kue, catatan, dan penerima.
- **Ongkos kirim**: atur tarif tiap kecamatan, gratis ongkir, atau matikan kecamatan yang belum dilayani.
- **Kuota pesanan**: batas birthday cake per tanggal (mis. 5 kue sehari), tanggal khusus untuk hari ramai atau libur, dan jadwal 14 hari ke depan. Tanggal yang penuh otomatis tidak bisa dipilih pembeli, dan dicek ulang saat membayar agar slot terakhir tidak terambil dua orang.
- **Laporan penjualan**: pendapatan, produk terlaris, dan daftar pesanan per periode, plus **unduh Excel** (.xlsx).
- **Histori pemesanan**: pesanan selesai, dibatalkan, atau ditolak, dengan pencarian dan filter tanggal.
- **Akun saya**: ganti nama, email login, dan password admin.

### Keamanan
- Semua query memakai *prepared statement* (PDO). Setiap form dan aksi POST dilindungi token CSRF.
- Percobaan login, daftar, dan lupa password dibatasi agar password tidak bisa ditebak terus-menerus.
- `.htaccess` menutup folder `config`, `database`, `includes`, `storage`, `docs`, `vendor`, dan `.git` dari browser, serta menambahkan header keamanan.
- Password disimpan dengan `password_hash()`, dan session diperbarui saat login untuk mencegah *session fixation*.
- Harga dan status produk selalu dibaca ulang dari database, tidak pernah dipercaya dari browser.
- Alamat produk memakai kode acak, bukan ID angka urut (`product_detail.php?kue=hello-kitty-pinky-k7q2xm9a`). Mengganti kodenya menampilkan "Produk tidak ditemukan", jadi produk lain tidak bisa ditebak satu per satu. Pesanan hanya bisa dibuka oleh pemiliknya.
- Status pembayaran diambil langsung dari server Midtrans, notifikasi diverifikasi dengan *signature*, dan jumlah bayar dicocokkan dengan total pesanan.
- Unggahan foto dicek dari isi file (bukan dari nama file), dan nama file dibuat acak oleh server.
- Kunci rahasia (Server Key Midtrans, Client Secret Google, password database dan email) disimpan di file **`.env`** di server: tidak ikut ke Git, tidak disimpan di database, tidak bisa dibuka dari browser, dan isinya tidak pernah dikirim ke browser. Saat online, `.env` disimpan di folder `bianscake-secrets` di luar `public_html` (lihat `config/secrets.php`).

### Tampilan dan aksesibilitas
- Responsif untuk HP, tablet, dan desktop. Area sentuh minimal 44px, fokus keyboard terlihat, dan label form jelas.
- Animasi ringan: elemen muncul saat digulir, perpindahan halaman halus, dan taburan *sprinkles* saat pembayaran berhasil. Gerak pegas (Motion): kartu best seller mendarat dan terangkat saat disorot, tombol terasa empuk saat ditekan, dan foto beranda bergeser pelan saat digulir. Semua animasi otomatis mati untuk pengguna yang memilih "kurangi gerakan".

## Alur pesanan

```mermaid
flowchart LR
    A[Keranjang atau<br>Beli Sekarang] --> B[1. Tanggal]
    B --> C[2. Pengiriman]
    C --> D[3. Bayar<br>Midtrans]
    D -->|berhasil| E[Dibayar]
    D -->|gagal| F[Pembayaran Ditolak]
    D -->|lewat batas waktu| G[Dibatalkan]
    E --> H[Kue Sedang Dibuat] --> I[Sedang Diantar /<br>Siap Diambil] --> J[Selesai]
```

Status pembayaran (`orders.status`) dan status pengerjaan (`orders.fulfillment_status`) disimpan
terpisah, sehingga angka pendapatan di dashboard tidak berubah saat pesanan diproses. Waktu tiap langkah
(`paid_at`, `processing_at`, `ready_at`, `completed_at`) ditampilkan di halaman lacak pesanan.

## Teknologi

| Bagian | Yang dipakai |
|---|---|
| Server | PHP 8 (native, tanpa framework), PDO |
| Database | MySQL 8 / MariaDB |
| Tampilan | HTML, CSS, dan JavaScript; ikon SVG dari set Lucide |
| Animasi | CSS + [Motion](https://motion.dev) versi ringkas (`assets/js/vendor/motion-lite.min.js`, MIT) untuk gerak pegas: kartu best seller, tombol, efek magnet, parallax |
| Huruf | Yeseva One, Plus Jakarta Sans, Pinyon Script (Google Fonts) |
| Pembayaran | Midtrans Snap (dipanggil dengan cURL, tanpa SDK) |
| Email (opsional) | PHPMailer, hanya untuk mode Lupa Password lewat email |
| Laporan Excel | File .xlsx ditulis langsung oleh PHP (ekstensi zip bawaan Laragon), tanpa library |

## Menjalankan di komputer (Laragon)

1. **Salin proyek** ke folder web Laragon, misalnya `C:\laragon\www\Bian's Cake`.
2. **Jalankan Laragon** (Start All).
3. **Buat database**: buka HeidiSQL (Laragon → Database), lalu jalankan:
   - `database/bians_cake.sql` (membuat database dan semua tabel)
   - `database/seed_admin.sql` (akun admin pertama; email dan password awal tertulis di file itu)
4. **Sesuaikan koneksi** di `config/database.php` bila MySQL kamu memakai password.
5. Buka `http://localhost/Bian's Cake` di browser.
6. Masuk sebagai admin, lalu **segera ganti password admin bawaan** lewat menu **Akun saya**.
7. Atur **Ongkos Kirim** di panel admin (tarif awal hanya contoh).
8. Atur **Kuota Pesanan** di panel admin (awalnya tidak dibatasi).
9. (Opsional) Aktifkan **Masuk dengan Google**: ikuti [docs/PANDUAN-GOOGLE-LOGIN.md](docs/PANDUAN-GOOGLE-LOGIN.md).

Sudah punya database dari versi sebelumnya? Jangan jalankan `bians_cake.sql`. Jalankan
`database/update_database.sql`: file ini hanya menambah tabel/kolom yang belum ada dan aman diulang.

Mau online-kan di hosting? Ikuti [docs/PANDUAN-HOSTING.md](docs/PANDUAN-HOSTING.md): pemindahan database, unggah file, HTTPS, Midtrans Production, dan daftar crosscheck.

## Konfigurasi

| File | Isi |
|---|---|
| `.env` | **Kunci rahasia**: Midtrans, Google, database hosting, email. Salin dari `.env.example` lalu isi. Tidak ikut ke Git |
| `config/database.php` | Koneksi MySQL untuk Laragon. Di hosting, isi `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` di `.env` |
| `config/contact.php` | Alamat, email, telepon, Instagram, dan Facebook (tampil di halaman Kontak dan footer) |
| `config/whatsapp.php` | Nomor WhatsApp toko (tombol Kue Kustom dan Tanya via WhatsApp) |
| `config/auth.php` | Cara kerja Lupa Password: `direct` (langsung) atau `email` (link reset) |
| `config/midtrans.php` | Pengaturan Midtrans (tanpa kunci). Kunci diisi di `.env`; panduan lengkap ada di [docs/PANDUAN-MIDTRANS.md](docs/PANDUAN-MIDTRANS.md) |
| `config/mail.php` | Pengaturan email. Password SMTP (`MAIL_PASSWORD`) diisi di `.env`, hanya untuk mode Lupa Password `email` |

File `.env` berisi rahasia dan otomatis diabaikan Git (lihat `.gitignore`). Di Laragon taruh di folder proyek (sejajar `index.php`); di hosting taruh di folder `bianscake-secrets` yang sejajar dengan `public_html` (di luar folder website), lihat [panduan hosting](docs/PANDUAN-HOSTING.md).

## Struktur folder

```
Bian's Cake/
├── admin/            Panel admin: dashboard, produk, pesanan, histori
├── assets/
│   ├── css/          style.css (design system), site.css, auth.css, admin.css
│   ├── js/           motion.js & motion-dev.js (animasi), checkout-flow.js, payment.js, vendor/ (Motion)
│   └── images/       banner, foto produk, media sosial
├── auth/             Masuk, daftar, lupa password, password baru, keluar
├── config/           Pengaturan (database, kontak, WhatsApp, Midtrans, email)
├── customer/         Menu, detail, keranjang, pemesanan, pembayaran, pesanan saya
├── database/         bians_cake.sql, update_database.sql, seed_admin.sql
├── docs/             Screenshot README dan panduan Midtrans
├── includes/         Fungsi bersama dan potongan tampilan (header, navbar, footer, ikon)
├── storage/          Log lokal (tidak bisa dibuka dari browser)
└── vendor/phpmailer/ Pengirim email (opsional)
```

## Rencana pengembangan

- [ ] Mendaftar Midtrans dan mengaktifkan pembayaran Production ([panduan](docs/PANDUAN-MIDTRANS.md))
- [ ] Online di hosting dan domain sendiri ([panduan hosting](docs/PANDUAN-HOSTING.md)), lalu mengatur *Notification URL* Midtrans
- [ ] Kompres foto produk agar halaman lebih cepat di HP
- [ ] Pilihan ukuran kue (mis. diameter 16/20/24 cm) dengan harga berbeda

## Tim

| Nama | Peran | GitHub |
| --- | --- | --- |
| Zulian Dwi Saputra | Ketua kelompok | [zuliandwisaputra](https://github.com/zuliandwisaputra) |
| Honidah Safitri | Anggota | [honidahsafitri](https://github.com/honidahsafitri) |
| Nashiva Alsyarazanah Jasmine | Anggota | [nassshivasyaja](https://github.com/nassshivasyaja) |

---

© 2026 Bian's Cake, Balongan, Indramayu. Seluruh hak cipta dilindungi.
