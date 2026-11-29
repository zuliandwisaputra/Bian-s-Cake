# Panduan "Masuk dengan Google"

Pembeli bisa masuk atau mendaftar hanya dengan memilih akun Google, tanpa mengisi formulir dan
tanpa membuat password. Fitur ini gratis dari Google. Yang dibutuhkan hanya **Client ID** dan
**Client Secret** dari Google Cloud Console.

Selama kunci belum diisi, tombol Google **tidak ditampilkan** dan login email + password tetap
berjalan seperti biasa.

---

## 1. Siapkan database

Jalankan `database/update_database.sql` di HeidiSQL (aman diulang). File ini menambah kolom
`users.google_sub` untuk menyimpan ID akun Google tiap pelanggan.

## 2. Lihat Redirect URI

Redirect URI = **alamat website kamu + `/auth/google_callback.php`**. Cara mengetahuinya: buka beranda
website di browser, salin alamatnya sampai sebelum `/customer/...`, lalu tambahkan `/auth/google_callback.php`.
Contoh:

```
http://localhost/Bian-s-Cake/auth/google_callback.php        (Laragon, folder Bian-s-Cake)
https://domainkamu.com/auth/google_callback.php               (hosting)
```

Kalau nama folder di Laragon mengandung spasi atau tanda petik (mis. `Bian's Cake`), salin persis seperti
yang tampil di kolom alamat browser, misalnya `http://localhost/Bian%27s%20Cake/auth/google_callback.php`.

Catatan penting:

- Google hanya menerima alamat **https**, kecuali **localhost**. Di Laragon, buka website lewat
  `http://localhost/<nama-folder>/...`, bukan lewat alamat `.test` (mis. `bian-s-cake.test`),
  karena alamat `.test` ditolak Google.
- Saat sudah online di hosting dengan HTTPS, daftarkan juga Redirect URI hosting
  (`https://domainkamu.com/auth/google_callback.php`).

## 3. Buat Client ID di Google Cloud Console

1. Buka <https://console.cloud.google.com> dan masuk dengan akun Google toko.
2. Di bagian atas, klik pilihan project lalu **New project**. Beri nama, mis. `Bians Cake`, lalu **Create**.
3. Buka menu **Google Auth Platform** (bisa dicari lewat kolom pencarian di atas;
   di tampilan lama namanya **APIs & Services -> OAuth consent screen**), lalu **Get started**:
   - **App name**: `Bian's Cake`
   - **User support email**: email toko
   - **Audience**: pilih **External**
   - **Contact information**: email toko
   - Centang persetujuan, lalu **Create**.
4. Buka **Clients -> Create client**:
   - **Application type**: **Web application**
   - **Name**: mis. `Website Bian's Cake`
   - **Authorized redirect URIs -> Add URI**: tempel Redirect URI dari langkah 2.
     (**Authorized JavaScript origins** tidak perlu diisi.)
   - Klik **Create**.
5. Muncul jendela berisi **Client ID** dan **Client secret**. Salin keduanya.
   (Client secret bisa dilihat lagi di halaman client tersebut.)
6. Buka **Audience**:
   - Selama status **Testing**, hanya akun yang ditambahkan di **Test users** yang bisa masuk.
     Tambahkan email kamu untuk mencoba.
   - Agar **semua** pembeli bisa masuk, klik **Publish app**. Website ini hanya meminta nama, email,
     dan foto profil dasar, jadi tidak perlu proses verifikasi khusus dari Google.

## 4. Isi kunci di website

1. Buka file `.env` di folder proyek (sejajar `index.php`). Kalau belum ada, salin `.env.example` menjadi `.env`.
2. Isi:

```
GOOGLE_CLIENT_ID=1234567890-abcdef.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxxxxxxxxxx
```

3. Simpan.
4. Buka halaman **Masuk**: tombol **Masuk dengan Google** sudah muncul.

File `.env` otomatis diabaikan git, jadi kunci **tidak** ikut ke GitHub. Kunci juga tidak disimpan di database, file ini tidak bisa dibuka dari browser, dan Client Secret tidak pernah dikirim ke browser. Saat online di hosting, taruh `.env` di folder `bianscake-secrets` di luar `public_html` (lihat [panduan hosting](PANDUAN-HOSTING.md) bagian 4).
Jangan bagikan Client secret di grup atau di repository.

## 5. Cara kerja

| Keadaan | Yang terjadi |
| --- | --- |
| Akun Google baru | Akun pelanggan dibuat otomatis (nama & email dari Google), lalu langsung masuk. |
| Email Google sama dengan akun yang sudah ada | Akun ditautkan ke Google, lalu masuk ke akun yang sama (riwayat pesanan tetap). |
| Sudah pernah masuk dengan Google | Langsung masuk. |
| Email akun admin | Ditolak. Admin tetap masuk dengan email dan password. |
| Email Google belum diverifikasi | Ditolak demi keamanan. |
| Sedang memesan lalu diminta masuk | Setelah masuk dengan Google, kembali ke halaman pemesanan. |

Pelanggan yang mendaftar lewat Google tetap bisa membuat password lewat **Lupa password** bila
ingin masuk dengan email juga.

## 6. Kalau ada masalah

| Pesan / gejala | Penyebab & solusi |
| --- | --- |
| Halaman Google: **Error 400: redirect_uri_mismatch** | Redirect URI belum didaftarkan atau berbeda satu karakter. Klik *error details* di halaman Google untuk melihat alamat yang dikirim website, lalu daftarkan alamat itu persis. |
| Halaman Google: **Access blocked / app not verified** | Aplikasi masih **Testing** dan email belum ada di Test users. Tambahkan, atau **Publish app**. |
| "Pengaturan Google belum benar (Client ID/Secret)" | Client ID atau secret salah salin / tertukar. Periksa `GOOGLE_CLIENT_ID` dan `GOOGLE_CLIENT_SECRET` di `.env`. |
| "Server belum bisa terhubung aman ke Google (sertifikat SSL)" | Di Laragon/Windows tambahkan `MIDTRANS_CA_BUNDLE=C:/laragon/etc/ssl/cacert.pem` (atau `GOOGLE_CA_BUNDLE=...`) di file `.env`. |
| "Server belum bisa terhubung ke Google" | Koneksi internet server/komputer bermasalah. |
| "Sesi masuk dengan Google sudah berakhir" | Terlalu lama di halaman Google (lebih dari 10 menit) atau tombol Back ditekan. Ulangi. |
| Tombol Google tidak muncul | `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` belum diisi lengkap di file `.env`. |
