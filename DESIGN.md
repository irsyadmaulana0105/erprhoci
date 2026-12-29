# Arah desain portal RHOCI

Tema: navy, teal, amber. Dipilih pemilik produk (29 Desember 2026) menggantikan Ocean Depths, karena tombolnya paling menonjol dan navy tetap netral untuk logo perusahaan lain.
Dial: ENERGY 1 / RHYTHM 2 / MOTION 1
Dial halaman publik dan halaman masuk: ENERGY 2 / RHYTHM 3 / MOTION 2 untuk halaman masuk, MOTION 1 untuk halaman publik. Diminta pemilik (29 Desember 2026) karena versi sebelumnya kurang menarik.
Dial menu portal: ENERGY 2 / RHYTHM 3 / MOTION 2, diminta pemilik supaya lebih hidup. Halaman kerja di dalam aplikasi tetap memakai dial di atas.

Reading this as: portal kerja dan halaman publik perusahaan, untuk tim internal dan calon pelanggan, dalam gaya dokumen bisnis yang tenang.

## Warna

| Token | Nilai | Dipakai untuk |
|---|---|---|
| Navy | `#0a1a2f` | Teks utama, kepala dan kaki halaman publik, latar mode gelap |
| Teal | `#17958a` | Batang Gantt, garis penanda. Bukan untuk teks kecil |
| Teal tua | `#0b6f67` | Tombol dan tautan di mode terang, menu aktif (kontras putih di atasnya lolos AA) |
| Amber | `#f5b544` | Tombol utama dan penanda di atas navy, teksnya navy. Tidak dipakai sebagai teks di atas putih |
| Putih kebiruan | `#f7f9fb` | Latar bagian, teks di atas navy |
| Merah | `#b42318` | Hanya untuk yang terlambat |

## Tipografi

IBM Plex Sans untuk halaman publik dan cetak dokumen: angkanya sejajar di tabel harga dan nomor dokumen mudah dibaca. Panel admin memakai font bawaan Filament.

## Aturan

- Motif: garis teal pendek dengan tanda hari, diambil dari batang Gantt. Muncul di kepala dokumen cetak.
- Motif garis logo: lima garis mendatar di huruf R logo RHOCI, makin ke bawah makin tebal. Di halaman publik menjadi bingkai foto utama, di halaman masuk menjadi daftar aplikasi. Dipakai karena sudah milik merek ini, jadi halamannya tidak bisa tertukar dengan perusahaan lain.
- Menu portal mengikuti contoh dashboard dari pemilik (28 Desember 2026): kartu aplikasi di atas, grafik garis, kartu bergradasi, dan cincin progres, dengan sudut 20px. Warnanya tetap tema portal, bukan ungu seperti contoh. Isinya hanya data portal.
- Ikon kartu aplikasi berupa bidang warna penuh dengan ikon padat, diminta pemilik (29 Desember 2026) karena versi garis tipis kurang kontras. Tiap aplikasi memakai satu dari lima garis warna di huruf R logo: biru `#1ec0ed`, hijau muda `#6fbe44`, hijau tua `#007f4e`, sage `#a3b887`, abu `#c3c5ca` (dua terakhir diterangkan). Warna ini hanya untuk ikon kartu. Di dalam Aplikasi karyawan ikonnya satu warna.
- Layar loading saat pindah aplikasi: lima garis logo di atas navy, dengan nama aplikasi yang dibuka. Diminta pemilik (29 Desember 2026). Tampil hanya selama halaman benar-benar dimuat, tanpa jeda buatan, dan garisnya diam kalau perangkat meminta gerakan dikurangi.
- Logo di menu samping: `public/images/logo-portal.png`, papan logo tanpa slogan karena slogannya hitam. Tanpa file ini, yang tampil nama perusahaan.
- Gradasi navy ke teal hanya di kartu absen dan menu samping. Kartu absen diberi warna karena dipakai tiap hari.
- Dashboard superadmin: lima kartu aplikasi, lalu Gantt semua proyek selebar halaman, grafik kas, kehadiran tim tujuh hari, dan aturan absen. Superadmin tidak melihat tombol absen, karena tugasnya mengatur, bukan mengisi. Anggota lain melihat kartu aplikasinya dan cincin progres.
- Grafik kehadiran: tepat waktu `#0a8f86`, terlambat `#b97700`, izin `#4f7fd1`, alpa `#c8372d` (gelap: `#0f9f95`, `#c98d12`, `#5b8def`, `#e0584c`). Lolos uji buta warna, ada tabelnya, dan hanya dipakai di grafik ini.
- Grafik kas: masuk `#008f8f`, keluar `#c2603a` (gelap: `#00a5a5` dan `#d9764f`). Pasangan ini lolos uji buta warna dan hanya dipakai di grafik.
- Sudut 6px untuk tombol dan kolom isian, 10px untuk foto. Tidak ada bentuk pil.
- Tidak ada bayangan di halaman publik. Pemisah memakai garis dan jarak.
- Gerak hanya pada hover dan fokus. Di menu portal, batang data juga tumbuh sekali saat halaman dibuka, supaya nilainya terlihat lebih dulu. Semua gerak mati kalau perangkat meminta gerak dikurangi.
- Foto disediakan pemilik. Selama foto utama kosong, garisnya diisi warna. Penanda "Foto utama belum diunggah" hanya tampil di pratinjau, bukan ke pengunjung.
- Teks tidak memakai em dash, angka karangan, atau klaim tanpa bukti.

## Aplikasi karyawan dan halaman masuk

- Halaman masuk: logo dan daftar aplikasi sebagai batang di kiri, formulir di kanan tanpa kartu. Logo di kiri atas permintaan pemilik, beralas putih karena tulisannya hitam. Di tablet tegak batangnya pindah ke atas. Di HP hanya judul, logo, dan formulir, supaya kolom email langsung terlihat.
- Batang di halaman masuk tumbuh sekali saat dibuka, sama seperti di menu portal.
- Kaki menu samping berisi Ganti aplikasi dan Keluar, sama di semua aplikasi. Saat menu diciutkan tinggal ikonnya.
- Kalender riwayat: tanggal yang terisi berlatar, garis putus-putus berarti belum absen pulang, garis bawah berarti hari ini. Keterangannya juga dibaca pembaca layar.
- Kartu identitas tetap terang di mode gelap karena dicetak. Ukuran cetaknya 85,6 x 54 mm.
- Absen hanya ada di beranda karyawan, dengan satu tombol setinggi 72px dan satu jam di dalam lingkaran 24 jam. Busur amber menunjukkan jam kerja yang sudah lewat. Menu bawah berisi lima halaman yang dipakai harian. Menu bawah hanya ada di Aplikasi karyawan dan hilang di layar lebar.
- Ikon portal di layar utama HP memakai tulisan RHOCI dan batang Gantt. Ini sementara, sampai pemilik memberi ikon sendiri.

## Company profile dari sisi calon klien

- Urutannya mengikuti pertanyaan calon klien: apa yang dikerjakan, siapa perusahaannya, siapa yang sudah percaya, apa buktinya, lalu cara menghubungi.
- Kalimat pembuka menjadi judul besar, karena nama perusahaan sudah ada di logo. Nama sertifikat tampil di bawahnya sebagai bukti, diambil dari isian Sertifikat dan izin.
- Layanan pertama diberi blok teal karena itu layanan utama. Urutannya diatur pemilik di menu Company profile.
- Tiap layanan punya tautan WhatsApp dengan pesan yang sudah menyebut layanannya. Kalau nomor WhatsApp kosong, tautannya hilang.
- Kepala halaman putih, karena tulisan di bawah logo berwarna hitam.
