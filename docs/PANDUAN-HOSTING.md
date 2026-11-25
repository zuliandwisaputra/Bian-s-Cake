# Panduan Hosting Bian's Cake

Panduan ini membawa website dari Laragon ke hosting sampai siap dipakai pembeli sungguhan.
Kerjakan berurutan, lalu centang **Crosscheck setelah online** di bagian akhir.

---

## 1. Wajib diputuskan sebelum online

### a. Cara "Lupa password" (PENTING)

Saat ini `config/auth.php` memakai mode **`direct`**: siapa pun yang **tahu email** seorang pelanggan
bisa langsung membuat password baru untuk akun itu, lalu melihat alamat, nomor HP, dan pesanannya.
Di komputer sendiri ini tidak masalah, tetapi di internet sebaiknya diganti.

| Pilihan | Cara kerja | Yang dibutuhkan |
|---|---|---|
| **`email` (disarankan)** | Link reset sekali pakai dikirim ke email pelanggan | Akun email dari hosting (mis. `noreply@domainkamu.com`). **Tidak perlu Gmail App Password.** |
| `direct` (sekarang) | Isi email, langsung buat password baru | Tidak ada, tetapi berisiko seperti dijelaskan di atas |

Untuk mode `email` dengan email hosting:

1. Di panel hosting, buat akun email, misalnya `noreply@domainkamu.com`, lalu catat passwordnya.
2. Buat file `mail.local.php` di folder rahasia `bianscake-secrets` (lihat bagian 4 langkah 3):
   ```php
   <?php
   return [
       'base_url'   => 'https://domainkamu.com',      // alamat website (untuk link di email)
       'host'       => 'mail.domainkamu.com',          // lihat "Connect Devices"/"Email Settings" di panel
       'port'       => 465,
       'secure'     => 'ssl',
       'username'   => 'noreply@domainkamu.com',
       'password'   => 'password-email-tadi',
       'from_email' => 'noreply@domainkamu.com',
   ];
   ```
3. Ubah `config/auth.php` menjadi `'reset_mode' => 'email'`.
4. Coba "Lupa password" dengan akun pelanggan percobaan, lalu pastikan emailnya masuk (cek juga folder Spam).

### b. Midtrans mode Production (uang sungguhan)

1. Lengkapi data bisnis di dashboard Midtrans sampai akun **Production** disetujui.
2. Di dashboard **Production** (sidebar biru): Settings → Access Keys, lalu ambil Server Key dan Client Key.
3. Buat `midtrans.local.php` di folder rahasia `bianscake-secrets` (lihat bagian 4 langkah 3):
   ```php
   <?php
   return [
       'server_key'    => 'Mid-server-xxxx',   // tanpa "SB-"
       'client_key'    => 'Mid-client-xxxx',
       'is_production' => true,
   ];
   ```
4. Settings → Payment → **Notification URL**: `https://domainkamu.com/customer/midtrans_notify.php`
   (dengan notifikasi ini, pesanan yang tidak dibayar otomatis dibatalkan saat kedaluwarsa).
5. Buka Admin → **Midtrans**, lalu tekan **Tes koneksi** sampai hasilnya hijau.

### c. Data percobaan dan akun admin

- Ganti password admin lewat **Admin → Akun saya**, dan gunakan email admin yang aktif.
- Hapus pesanan dan akun pelanggan percobaan sebelum diekspor (atau langsung di phpMyAdmin).
- Periksa **Kelola Produk**: harga, foto, dan **stok** sesuai kenyataan.
- Periksa **Ongkos Kirim**: tarif awal hanya contoh.

---

## 2. Syarat hosting

- **PHP 8.1 atau lebih baru** (minimal 7.4), dengan ekstensi `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, `zip`.
  Di cPanel/hPanel biasanya bisa dipilih di menu "Select PHP Version" atau "PHP Configuration".
- **MySQL/MariaDB** dan **phpMyAdmin**.
- Web server **Apache atau LiteSpeed** (kebanyakan hosting Indonesia), supaya file `.htaccess` berlaku.
  Kalau hosting memakai Nginx, tanyakan ke CS cara memblokir folder `config`, `database`, `includes`,
  `storage`, `docs`, dan `vendor`.
- **SSL gratis** (Let's Encrypt/AutoSSL), karena Midtrans dan cookie login butuh `https`.

---

## 3. Memindahkan database

1. **Di Laragon**: jalankan dulu `database/update_database.sql` (HeidiSQL → klik `bians_cake` → File →
   Load SQL file → F9), supaya struktur database terbaru.
2. **Ekspor dari HeidiSQL**: klik kanan `bians_cake` → *Export database as SQL*.
   - Database(s): **hilangkan centang** *Drop* dan *Create*
   - Table(s): centang *Create*
   - Data: *Insert*
   - Output: *Single .sql file*, lalu simpan, misalnya `bianscake-online.sql`.
3. **Di panel hosting**: menu *MySQL Databases*, buat database dan user, beri user itu **All Privileges**
   ke database tersebut. Catat nama database, user, dan password-nya.
4. **phpMyAdmin hosting**: klik nama database di kiri → tab *Import* → pilih `bianscake-online.sql` → *Import*.
   Kalau muncul error `CREATE DATABASE` atau `USE`, buka file .sql dengan Notepad, hapus baris
   `CREATE DATABASE ...` dan `USE ...`, lalu impor lagi.

---

## 4. Mengunggah file website

1. Kompres folder proyek menjadi `.zip`, **tanpa** folder berikut:
   - `.git`
   - `config/*.local.php` (dibuat baru di server)
   - `storage/*.log.php` dan `storage/ratelimit`
   - folder `docs` (boleh ikut, karena sudah diblokir `.htaccess`)
2. Buka panel hosting → *File Manager* → `public_html`, unggah zip, lalu *Extract*. Isi folder proyek
   (`admin`, `assets`, `customer`, `index.php`, `.htaccess`, ...) harus langsung berada di `public_html`.
   - File `.htaccess` diawali titik dan kadang tersembunyi. Aktifkan "Show hidden files" untuk memastikan file itu ikut.
3. **Buat folder rahasia di luar website.** Di *File Manager*, naik satu tingkat dari `public_html`
   (folder `/home/namaakun`), lalu buat folder **`bianscake-secrets`**:
   ```
   /home/namaakun/
   ├── bianscake-secrets/     <- kunci rahasia di sini (tidak punya alamat web)
   │   ├── database.local.php
   │   ├── midtrans.local.php
   │   ├── google.local.php   (bila memakai Masuk dengan Google)
   │   └── mail.local.php     (bila memakai mode email)
   └── public_html/           <- website (bisa dibuka dari internet)
   ```
   Website otomatis membaca file di folder ini (`config/secrets.php`). Karena berada di luar
   `public_html`, file ini tidak bisa dibuka dari browser sama sekali. Kunci juga **tidak** disimpan
   di database dan **tidak** pernah dikirim ke browser.

   Buat `bianscake-secrets/database.local.php` (contoh isi ada di `config/database.local.example.php`):
   ```php
   <?php
   return [
       'host' => 'localhost',
       'name' => 'namaakun_bianscake',
       'user' => 'namaakun_bianscake',
       'pass' => 'password-database',
   ];
   ```
4. Di folder yang sama buat `midtrans.local.php` (bagian 1b), `google.local.php` bila memakai Masuk
   dengan Google (isi seperti `config/google.local.example.php`), dan `mail.local.php` bila memakai mode
   email (bagian 1a). Jangan menaruh file-file ini di `public_html/config/`.
5. Pastikan folder `assets/images/products` dan `storage` bisa ditulis (permission **755**; kalau upload
   foto gagal, coba 775).
6. Foto produk boleh sampai **5 MB**. File `.htaccess` dan `.user.ini` sudah menaikkan batas PHP
   (6 MB per file, 8 MB per form). Pastikan `.user.ini` ikut terunggah (file tersembunyi). Kalau foto
   di atas 2 MB tetap ditolak, buka cPanel > **Select PHP Version** > **Options**, lalu set
   `upload_max_filesize` = 6M dan `post_max_size` = 8M.

---

## 5. Mengaktifkan HTTPS

1. Aktifkan SSL di panel hosting (*SSL/TLS Status* → *Run AutoSSL*, atau menu SSL gratis).
2. Setelah `https://domainkamu.com` terbuka dengan ikon gembok, buka file `.htaccess` di `public_html`
   dan **hapus tanda `#`** pada 6 baris di bagian paling bawah (blok `RewriteEngine`). Mulai saat itu
   semua pengunjung otomatis diarahkan ke https.
3. Buka lagi website dan pastikan tidak terjadi "too many redirects". Kalau terjadi, kembalikan tanda `#`
   lalu tanyakan ke CS hosting.

---

## 6. Crosscheck setelah online

Kerjakan dengan HP (data seluler) dan laptop.

**Keamanan**
- [ ] `https://domainkamu.com/database/bians_cake.sql` menampilkan **404** (tidak terunduh)
- [ ] `https://domainkamu.com/config/database.php` dan `/.git/config` menampilkan **404**
- [ ] Ikon gembok (https) tampil, dan `http://` otomatis pindah ke `https://`
- [ ] Admin → **Midtrans** dan Admin → **Login Google**: baris *File kunci* bertuliskan **Di luar folder website**, dan kunci hanya tampil sebagai "Sudah diisi"
- [ ] Buka halaman mana pun → klik kanan → *View page source* → tekan Ctrl+F, cari `Mid-server` dan `GOCSPX`. Hasilnya **tidak ditemukan**.
- [ ] Buka satu produk, lalu ubah satu huruf kode di akhir alamatnya (`?kue=...`). Muncul **Produk tidak ditemukan**.

**Pembeli**
- [ ] Daftar akun baru, lalu masuk. Animasi pembuka tampil dengan nama yang benar.
- [ ] Katalog: stok tampil, dan produk yang stoknya 0 tidak bisa dibeli
- [ ] Tambah ke keranjang, keluar, lalu masuk lagi. Keranjang masih ada.
- [ ] Checkout **ambil sendiri** dan **diantar**: ongkir dan total benar, tulisan di kue tersimpan
- [ ] Bayar sungguhan nominal kecil (mis. produk percobaan Rp 1.000). Status menjadi **Pembayaran Berhasil** dan stok berkurang.
- [ ] Pesanan Saya → **Lacak pesanan** menampilkan langkah dan jam yang benar (WIB)
- [ ] Lupa password berjalan sesuai mode yang dipilih
- [ ] Masuk dengan Google (bila dipakai): Redirect URI `https://...` dari Admin → Login Google sudah ditambahkan di Google Cloud, `google.local.php` ada di folder `bianscake-secrets`, dan aplikasi sudah **Publish app**
- [ ] Tombol WhatsApp dan Kue Kustom membuka nomor yang benar

**Admin**
- [ ] Admin → Midtrans → Tes koneksi berwarna hijau, dan mode **Production**
- [ ] Majukan status pesanan percobaan sampai Selesai. Pembeli melihat perubahannya.
- [ ] Kabari via WhatsApp, Cetak slip dapur, dan Laporan → Unduh Excel berfungsi
- [ ] Tambah produk dengan foto (upload berhasil)
- [ ] Hapus produk/pesanan percobaan setelah selesai menguji

---

## 7. Perawatan

- **Cadangan**: aktifkan backup otomatis di hosting, atau minimal ekspor database tiap minggu
  (phpMyAdmin → Export).
- **Memperbarui website**: unggah file yang berubah saja. Jika catatan rilis menyebut perubahan database,
  impor `database/update_database.sql` lewat phpMyAdmin (aman diulang).
- **Foto produk**: kompres sebelum diunggah (mis. di squoosh.app, lebar ±1000 px) agar katalog cepat di HP.
- **Stok**: stok berkurang saat pesanan **dibayar**. Pesanan yang belum dibayar tidak mengunci stok.
  Kalau dua pembeli membayar kue terakhir pada detik yang hampir sama, stok tidak akan minus, tetapi satu
  pesanan perlu dikonfirmasi manual lewat WhatsApp.
