# Arah desain portal RHOCI

Tema portal: biru, hitam, putih, abu RHOCI, diambil dari sampul company profile 2026. Disetujui pemilik (31 Desember 2026) menggantikan navy, teal, amber, supaya tampilannya terlihat milik RHOCI dan bukan templat.
Halaman publik dan cetak dokumen masih memakai navy dan teal sampai pemilik setuju tema baru diterapkan di sana.
Dial: ENERGY 1 / RHYTHM 2 / MOTION 1
Dial halaman publik dan halaman masuk: ENERGY 2 / RHYTHM 3 / MOTION 1.
Dial menu portal: ENERGY 2 / RHYTHM 3 / MOTION 1. Halaman kerja di dalam aplikasi tetap memakai dial di atas.

Reading this as: portal kerja dan halaman publik perusahaan, untuk tim internal dan calon pelanggan, dalam gaya dokumen bisnis yang tenang.

## Warna

| Token | Nilai | Dipakai untuk |
|---|---|---|
| Biru RHOCI | `#0f63b0` | Tombol, tautan, menu aktif, kepala menu portal, kartu absen |
| Biru muda | `#7db7ee` | Tautan di mode gelap |
| Hitam | `#111316` | Teks utama, menu samping, latar mode gelap |
| Abu | `#eceef1` | Latar halaman, supaya kartu putih terlihat batasnya |
| Amber | `#f5b544` | Hanya tombol dan busur jam absen, karena itu tombol yang ditekan tiap hari |
| Merah | `#b42318` | Hanya untuk yang terlambat atau gagal |

Halaman publik dan cetak: navy `#0a1a2f`, teal `#17958a`, teal tua `#0b6f67`.

## Tipografi

Montserrat untuk judul dan jam di portal, sama dengan huruf judul di company profile RHOCI. Isi dan tabel memakai Inter. Halaman publik dan cetak dokumen memakai IBM Plex Sans.

## Aturan

- Motif: garis teal pendek dengan tanda hari, diambil dari batang Gantt. Muncul di kepala dokumen cetak.
- Motif titik: titik hitam di atas biru dari sampul company profile. Hanya di halaman masuk dan kepala menu portal, supaya tetap jadi penanda merek dan tidak menjadi latar umum.
- Motif garis logo: lima garis mendatar di huruf R logo RHOCI. Di halaman publik menjadi bingkai foto utama, dan dipakai di layar loading.
- Menu portal dibuka dengan Perlu ditangani: yang terlambat, menunggu persetujuan, dan pengingat. Aplikasi menjadi daftar ringkas di sampingnya, karena yang dicari lebih dulu adalah pekerjaan yang tertahan.
- Ikon aplikasi berupa bidang warna penuh dengan ikon padat, diminta pemilik (29 Desember 2026) karena versi garis tipis kurang kontras. Tiap aplikasi memakai satu dari lima garis warna di huruf R logo: biru `#1ec0ed`, hijau muda `#6fbe44`, hijau tua `#007f4e`, sage `#a3b887`, abu `#c3c5ca` (dua terakhir diterangkan). Warna ini hanya untuk ikon kartu. Di dalam Aplikasi karyawan ikonnya satu warna.
- Layar loading saat pindah aplikasi: lima garis logo di atas hitam, dengan nama aplikasi yang dibuka. Diminta pemilik (29 Desember 2026). Tampil hanya selama halaman benar-benar dimuat, tanpa jeda buatan, dan garisnya diam kalau perangkat meminta gerakan dikurangi.
- Logo di menu samping: `public/images/logo-portal.png`, papan logo tanpa slogan karena slogannya hitam. Tanpa file ini, yang tampil nama perusahaan.
- Tidak ada gradasi. Kartu absen dan menu samping memakai satu warna penuh.
- Dashboard superadmin: Perlu ditangani dan daftar aplikasi, lalu Gantt semua proyek selebar halaman, grafik kas, kehadiran tim tujuh hari, dan aturan absen. Superadmin tidak melihat tombol absen, karena tugasnya mengatur, bukan mengisi. Anggota lain melihat daftar aplikasinya dan cincin progres.
- Grafik kehadiran: tepat waktu `#1668b5`, terlambat `#b97700`, izin `#8a5bbd`, alpa `#c8372d` (gelap: `#3f8ed8`, `#c98d12`, `#a27bd6`, `#e0584c`). Lolos uji buta warna, ada tabelnya, dan hanya dipakai di grafik ini.
- Grafik kas: masuk `#0f63b0`, keluar `#c2603a` (gelap: `#4a97e0` dan `#d9764f`). Lolos uji buta warna dan hanya dipakai di grafik.
- Tabel: satu bingkai tipis, kepala abu, angka sejajar rata kanan. Tab berupa garis bawah, rata kiri dengan judul.
- Uang di layar ditulis tanpa `,00` supaya tabel tidak penuh. Surat dan kwitansi tetap menulisnya.
- Halaman proyek dibuka dengan keuangan, baru jadwal, karena nilai dan biaya yang paling sering ditanyakan. Hanya tampil untuk yang punya akses Opex & capex.
- Penawaran: satu baris ringkasan menggantikan empat kartu angka, karena yang dipakai hanya jumlah dan nilai per status.
- Sudut 6px untuk tombol dan kolom isian, 10px untuk foto. Tidak ada bentuk pil.
- Tidak ada bayangan di halaman publik. Pemisah memakai garis dan jarak.
- Gerak hanya pada hover dan fokus. Di menu portal, batang data juga tumbuh sekali saat halaman dibuka, supaya nilainya terlihat lebih dulu. Semua gerak mati kalau perangkat meminta gerak dikurangi.
- Foto disediakan pemilik. Selama foto utama kosong, garisnya diisi warna. Penanda "Foto utama belum diunggah" hanya tampil di pratinjau, bukan ke pengunjung.
- Teks tidak memakai em dash, angka karangan, atau klaim tanpa bukti.

## Aplikasi karyawan dan halaman masuk

- Halaman masuk disusun seperti sampul company profile: biru bertitik, logo beralas putih, lalu bidang hitam berisi daftar aplikasi. Formulir di kanan tanpa kartu. Di HP hanya logo, judul, dan formulir, supaya kolom email langsung terlihat.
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
