# Panduan Midtrans untuk Bian's Cake

Panduan ini mengaktifkan pembayaran online (langkah **3. Bayar** di halaman pemesanan).
Mulai dengan mode **Sandbox** (uji coba, uang tidak sungguhan), lalu pindah ke
**Production** (uang sungguhan) setelah semuanya berjalan.

> Nama menu di dashboard Midtrans bisa sedikit berubah dari waktu ke waktu.
> Jika ada yang berbeda, cari menu dengan nama yang mirip.

## Tahap A: Daftar akun (gratis)

1. Buka <https://dashboard.midtrans.com/register>.
2. Isi nama bisnis (Bian's Cake), nama lengkap, email, nomor HP, dan password.
   Email dan nomor HP belum boleh terdaftar di akun Midtrans lain.
3. Buka email dari Midtrans dan klik link verifikasinya.
4. Masuk di <https://dashboard.midtrans.com/login>.
5. Di kiri atas dashboard ada pilihan lingkungan. Pilih **Sandbox** (menu samping berwarna
   oranye). **Production** (menu biru) dipakai untuk uang sungguhan.

## Tahap B: Ambil kunci Sandbox

1. Pastikan sedang di **Sandbox**, lalu buka **Settings → Access Keys**.
2. Salin **Server Key** dan **Client Key**. Kunci Sandbox biasanya diawali
   `SB-Mid-server-` dan `SB-Mid-client-`.
3. **Server Key bersifat rahasia.** Jangan dikirim ke siapa pun dan jangan di-commit ke GitHub.

## Tahap C: Pasang kunci di website

1. Di folder proyek (sejajar `index.php`), salin `.env.example` menjadi `.env`. Di PowerShell:

   ```powershell
   Copy-Item .env.example .env
   ```

   Atau di VS Code: klik kanan `.env.example` → *Copy*, lalu *Paste*, lalu ganti namanya menjadi `.env`.

2. Buka `.env`, isi kuncinya, lalu simpan:

   ```
   MIDTRANS_SERVER_KEY=SB-Mid-server-....
   MIDTRANS_CLIENT_KEY=SB-Mid-client-....
   MIDTRANS_IS_PRODUCTION=false
   ```

   File `.env` otomatis diabaikan Git, jadi kuncinya tidak ikut ke GitHub. Kunci juga tidak disimpan
   di database dan file ini tidak bisa dibuka dari browser. Server Key hanya dipakai di server dan
   tidak pernah dikirim ke browser. Client Key memang dirancang Midtrans untuk browser (membuka
   popup pembayaran) dan tidak bisa dipakai menarik uang. Saat online di hosting, taruh `.env` di
   folder `bianscake-secrets` di luar `public_html` (lihat [panduan hosting](PANDUAN-HOSTING.md) bagian 4).

3. Jika muncul error SSL "certificate" (sering terjadi di Laragon), hapus `#` di depan baris
   `MIDTRANS_CA_BUNDLE=C:/laragon/etc/ssl/cacert.pem` di file `.env`.

## Tahap D: Coba bayar (uang tidak sungguhan)

1. Masuk sebagai **pelanggan** (bukan admin), pilih kue, lalu **Beli Sekarang**.
   Isi tanggal dan pengiriman, lalu tekan **Bayar Sekarang**. Popup Midtrans akan muncul.
2. Pilih salah satu cara bayar uji coba:
   - **Kartu kredit**: nomor `4811 1111 1111 1114`, CVV `123`, masa berlaku tahun berapa pun
     di masa depan (misalnya 12/30), lalu OTP `112233`.
   - **Virtual Account / transfer bank** (BCA, BNI, BRI, dll.): salin nomor VA yang muncul.
     Buka <https://simulator.sandbox.midtrans.com/>, pilih bank yang sama, tempel nomornya,
     klik **Inquire**, lalu bayar.
   - **QRIS**: klik kanan gambar QR, pilih *Copy image address*, buka simulator yang sama,
     pilih QRIS, tempel alamat gambarnya, lalu klik **Scan QR**.
3. Kembali ke website dan klik **Periksa status**. Status akan berubah menjadi
   **Pembayaran Berhasil**, dan di admin pesanan menjadi **Dibayar**.

Di localhost Midtrans tidak bisa mengirim kabar otomatis ke komputermu. Itu tidak masalah:
website mengecek status langsung ke Midtrans setiap kali halaman pembayaran dibuka atau
**Periksa status** diklik. Selain itu beranda, **Pesanan Saya**, dan halaman admin (Dashboard,
Kelola Pesanan) ikut menanyakan pesanan yang masih menunggu pembayaran, paling sering 1 sampai
2 menit sekali. Jadi pesanan yang sudah dibayar tetap menjadi **Dibayar** (stok berkurang dan
masuk best seller) walaupun pembeli tidak kembali ke halaman pembayaran.

## Tahap E: Setelah website online (hosting dan domain)

1. Di dashboard, buka **Settings → Payment**, lalu isi **Payment Notification URL** dengan:

   ```
   https://domainkamu.com/customer/midtrans_notify.php
   ```

   Dengan ini status terupdate otomatis walaupun pelanggan menutup halaman. Alamatnya harus
   domain HTTPS, bukan alamat IP.
2. Di `config/mail.php`, ubah `base_url` menjadi alamat domainmu.

## Tahap F: Menerima uang sungguhan (Production)

1. Lengkapi **verifikasi bisnis (KYC)** di dashboard: data usaha dan dokumen. Foto KTP pemilik
   harus jelas; dokumen lainnya mengikuti yang diminta di dashboard. Klik **Ajukan**, lalu
   tunggu peninjauan dari Midtrans.
2. Setelah disetujui, biasanya transfer bank (VA), GoPay, dan QRIS langsung bisa dipakai.
   Metode lain diajukan lewat menu **+ Payment Method**. Kartu kredit butuh waktu lebih lama.
3. Pindah ke lingkungan **Production** (menu biru), buka **Settings → Access Keys**, lalu salin
   kunci Production. Kunci ini berbeda dari kunci Sandbox.
4. Di file `.env` (di hosting: `bianscake-secrets/.env`), ganti kedua kunci dengan kunci Production dan ubah
   `MIDTRANS_IS_PRODUCTION=true`. Coba satu transaksi kecil dengan uang sungguhan.
5. Jangan mencampur kunci Sandbox dengan kunci Production.

## Sumber

- [Account Overview](https://docs.midtrans.com/docs/midtrans-account)
- [Bagaimana cara mendaftar menjadi merchant Midtrans?](https://docs.midtrans.com/docs/bagaimana-cara-mendaftar-menjadi-merchant-midtrans)
- [Testing Payment on Sandbox](https://docs.midtrans.com/docs/testing-payment-on-sandbox)
- [Midtrans Payment Simulator](https://simulator.sandbox.midtrans.com/)
- [Payment Settings](https://docs.midtrans.com/docs/payment-settings)
- [Switching to Production Mode](https://docs.midtrans.com/docs/switching-to-production-mode)
- [Activating Payment Methods & Upgrades](https://docs.midtrans.com/docs/payment-methods)
