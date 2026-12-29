# Memasang portal di server kantor

Untuk orang yang memasang portal di server Dell. Portal berjalan di jaringan kantor saja, tanpa layanan berlangganan.

## Cara cepat di Ubuntu Server

Untuk Ubuntu 24.04 atau 26.04 di server yang belum dipakai aplikasi web lain. Skrip ini menjadikan portal sebagai situs utama di port 80. Kalau server sudah melayani situs lain, pakai langkah manual di bawah.

```
sudo apt update && sudo apt install -y git
sudo git clone -b portal-rhoci https://github.com/irsyadmaulana0105/erprhoci.git /var/www/rochi
cd /var/www/rochi
sudo bash deploy/pasang-ubuntu.sh
sudo -u www-data php artisan rochi:install
sudo -u www-data php artisan rochi:content
```

Beri server alamat IP tetap lebih dulu. Skrip memakai alamat IP server saat itu. Kalau ingin menentukan sendiri, tulis di belakangnya: `sudo bash deploy/pasang-ubuntu.sh 192.168.1.10`. `rochi:install` menanyakan nama perusahaan, nama admin, email, dan kata sandi. Email itulah yang dipakai untuk masuk.

Buka `https://ALAMAT-SERVER/portal` dari komputer lain di jaringan yang sama. Kalau tidak terbuka dan firewall Ubuntu aktif, izinkan jaringan kantor saja, misalnya `sudo ufw allow from 192.168.1.0/24 to any port 80,443 proto tcp`. Alamat `http` otomatis pindah ke `https`, karena absen dengan lokasi hanya jalan di `https`. Browser memberi peringatan sertifikat saat pertama dibuka: pilih **Lanjutan**, lalu **Lanjutkan**.

Untuk memperbarui, cadangkan dulu, lalu:

```
cd /var/www/rochi
sudo git pull
sudo bash deploy/pasang-ubuntu.sh
```

Kalau ada halaman yang error, lihat `storage/logs/laravel.log`.

## Membuka portal dari luar kantor lewat Tailscale

Portal tetap tertutup dari internet. Hanya perangkat di akun Tailscale yang sama yang bisa membukanya.

```
curl -fsSL https://tailscale.com/install.sh | sudo sh
sudo tailscale up
sudo ufw allow in on tailscale0 to any port 80 proto tcp
tailscale ip -4
```

`tailscale up` menampilkan tautan untuk masuk. Setelah itu buka `https://ALAMAT-TAILSCALE/portal` dari perangkat yang Tailscale-nya menyala. Di halaman admin Tailscale, pilih **Disable key expiry** untuk server ini supaya koneksinya tidak putus setelah beberapa bulan. Jangan pakai Tailscale Funnel, karena itu membuka portal ke internet.

## Yang harus ada di server

- PHP 8.3, 8.4, atau 8.5 dengan ekstensi bcmath, curl, fileinfo, gd, intl, mbstring, openssl, pdo_mysql, pdo_sqlite, zip
- MySQL 8
- Composer dan Node.js (Node hanya dipakai saat memasang dan memperbarui)
- Tesseract OCR, gratis, hanya untuk membaca scan dan foto (lihat bagian Isi otomatis)
- Apache atau Nginx yang mengarah ke folder `public`, bukan ke folder utama proyek

Di Windows Server, Laragon sudah berisi PHP, MySQL, dan Apache. Internet diperlukan saat memasang untuk mengunduh paket. Setelah itu portal bisa dipakai tanpa internet.

## Langkah pemasangan

1. Beri server alamat IP tetap di jaringan kantor, misalnya `192.168.1.10`.
2. Salin folder proyek ke server, lalu buat database kosong bernama `rochi`.
3. Salin `.env.example` menjadi `.env` dan isi bagian ini:

   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://192.168.1.10
   DB_DATABASE=rochi
   DB_USERNAME=...
   DB_PASSWORD=...
   ```

   `APP_URL` adalah alamat utama portal di jaringan kantor.

4. Jalankan dari folder proyek:

   ```
   composer install --no-dev --optimize-autoloader
   npm ci
   npm run build
   php artisan key:generate
   php artisan migrate --force
   php artisan storage:link
   php artisan rochi:install
   php artisan rochi:content
   ```

   Di Windows, `storage:link` perlu terminal yang dibuka sebagai administrator. `rochi:install` menanyakan nama perusahaan, nama admin, email, dan kata sandi. `rochi:content` mengisi company profile dari PDF RHOCI 2026, tanpa menimpa isian yang sudah ada.

   Simpan salinan `.env` di tempat aman. `APP_KEY` di dalamnya tidak boleh diganti setelah portal dipakai.

5. Di Linux, web server harus bisa menulis ke `storage` dan `bootstrap/cache`. File bahasa juga ditulis saat portal dipakai, jadi salin ke `storage`. Tanpa ini halaman buat dokumen error.

   ```
   sudo mkdir -p storage/app/lang
   sudo cp resources/data/lang/*.json storage/app/lang/
   echo "TRANSMATIC_FILE_PATH=storage/app/lang" | sudo tee -a .env
   sudo chown -R www-data:www-data storage bootstrap/cache
   ```

6. Buka port 80 di firewall server hanya untuk jaringan kantor. Jangan teruskan port ini dari router ke internet.

## Isi otomatis dari PDF dan foto

PDF yang teksnya bisa disorot langsung terbaca. Scan dan foto perlu Tesseract:

1. Pasang Tesseract di server. Di Ubuntu: `sudo apt install tesseract-ocr tesseract-ocr-ind`. Di Windows, pakai pemasangnya dan centang bahasa Indonesia di daftar data bahasa. Tanpa data Indonesia, portal memakai bahasa Inggris.
2. Kalau portal tidak menemukannya sendiri, isi lokasinya di `.env`:

   ```
   TESSERACT_PATH="C:/Program Files/Tesseract-OCR/tesseract.exe"
   ```

3. Di `php.ini`, atur `upload_max_filesize = 16M` dan `post_max_size = 20M`, lalu nyalakan ulang web server. Di Nginx, tambahkan `client_max_body_size 20M;`.

Dokumen dibaca di server ini dan berkasnya langsung dihapus.

Kode di nomor surat (`001/PO/RHOCI/XII/2026`) diatur lewat `PORTAL_LETTER_CODE`. PPN yang ditambahkan ke setiap penawaran diatur lewat `PORTAL_QUOTATION_TAX_RATE` (11 persen). Nama penanda tangan dan kop ada di **Pengaturan > Identitas dan kop surat**.

## Pengingat otomatis

Pengingat baru terkirim kalau penjadwal berjalan setiap menit.

**Windows**, lewat terminal administrator (sesuaikan kedua lokasi):

```
schtasks /Create /TN "Portal RHOCI" /SC MINUTE /MO 1 /RU SYSTEM /TR "C:\laragon\bin\php\php-8.4\php.exe C:\laragon\www\rochi\artisan schedule:run"
```

**Linux**, lewat `crontab -e` milik pengguna web server:

```
* * * * * cd /var/www/rochi && php artisan schedule:run >> /dev/null 2>&1
```

Untuk mencoba tanpa menunggu: `php artisan rochi:send-reminders`.

## Setelah terpasang

1. Buka `https://192.168.1.10/portal` dan masuk.
2. **Company profile** di menu utama: periksa isi dan foto lewat **Pratinjau**, lalu nyalakan **Tampilkan tanpa login**. Alamat dan kop surat ada di **Dokumen > Pengaturan > Identitas dan kop surat**.
3. **Pengaturan perusahaan > Pajak dan diskon**: tarif bawaannya contoh dari aplikasi asal (8%). Ganti sebelum membuat penawaran.
4. **Data karyawan > Tambah karyawan**: isi nama, NIK, telepon, dan email. Bisa juga tempel balasan karyawan atau pilih foto KTP, lalu periksa hasilnya sebelum disimpan. Portal membuat kata sandi sementara yang hanya tampil sekali. Kalau **Pengiriman email** aktif, pesannya langsung terkirim ke email karyawan. Kalau belum, kirim lewat WhatsApp atau salin. Karyawan wajib menggantinya saat pertama masuk.
5. **Aplikasi karyawan > Lokasi absen**: buka dari HP di kantor, lalu tambahkan lokasinya. Selama kosong, absen diterima dari mana saja. Tombol **Cetak QR absen** di halaman yang sama membuat lembar untuk ditempel di kantor. QR memakai `APP_URL` di `.env`, jadi cetak ulang kalau alamat portal berubah.

## Pengiriman email

Menu **Pengiriman email** hanya terlihat oleh superadmin. Yang dikirim: kata sandi sementara dan semua notifikasi portal (tugas, izin, reimburse, lupa kata sandi).

1. Siapkan Gmail khusus perusahaan dan nyalakan Verifikasi 2 langkah di akun itu.
2. Buat kata sandi aplikasi di `https://myaccount.google.com/apppasswords`.
3. Isi alamat Gmail dan kata sandi aplikasinya di **Pengiriman email**, lalu tekan **Kirim percobaan dan simpan**. Setelan hanya tersimpan kalau server email menerima percobaannya.

Server harus tersambung ke internet. Kata sandi aplikasi disimpan terenkripsi dengan `APP_KEY`. Kalau email gagal terkirim, notifikasinya tetap ada di portal dan alasannya tercatat di `storage/logs`.

## Karyawan lupa kata sandi

Karyawan menekan **Lupa kata sandi?** di halaman masuk, lalu superadmin menerima notifikasi di portal dan di email. Pastikan dulu orangnya memang meminta. Buka **Data karyawan**, tekan **Reset sandi** di baris orangnya. Pesannya terkirim lewat email kalau **Pengiriman email** aktif. Kata sandi lama langsung tidak berlaku.

## Cadangan

Yang harus dicadangkan setiap hari ke perangkat lain: database, folder `storage/app`, dan `.env`. NIK disimpan terenkripsi dengan `APP_KEY` di `.env`, jadi tanpa berkas itu NIK tidak bisa dibaca lagi.

```
mysqldump -u root -p --single-transaction rochi > rochi.sql
```

## Memperbarui

Cadangkan dulu, lalu salin kode baru dan jalankan:

```
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan rochi:content
php artisan optimize:clear
```
