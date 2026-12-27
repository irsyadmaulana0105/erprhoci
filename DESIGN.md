# Arah desain portal RHOCI

Tema: Ocean Depths, dipilih pemilik produk.
Dial: ENERGY 1 / RHYTHM 2 / MOTION 1

Reading this as: portal kerja dan halaman publik perusahaan, untuk tim internal dan calon pelanggan, dalam gaya dokumen bisnis yang tenang.

## Warna

| Token | Nilai | Dipakai untuk |
|---|---|---|
| Navy | `#1a2332` | Teks utama, kepala dan kaki halaman publik, latar mode gelap |
| Teal | `#2d8b8b` | Batang Gantt, garis penanda. Bukan untuk teks kecil |
| Teal tua | `#216b6b` | Tombol, tautan, menu aktif (kontras putih di atasnya lolos AA) |
| Seafoam | `#a8dadc` | Penanda di atas navy |
| Krem | `#f1faee` | Latar bagian, teks di atas navy |
| Merah | `#b42318` | Hanya untuk yang terlambat |

## Tipografi

IBM Plex Sans untuk halaman publik dan cetak dokumen: angkanya sejajar di tabel harga dan nomor dokumen mudah dibaca. Panel admin memakai font bawaan Filament.

## Aturan

- Motif: garis teal pendek dengan tanda hari, diambil dari batang Gantt. Muncul di judul bagian publik dan kepala dokumen cetak.
- Sudut 6px untuk tombol dan kolom isian, 10px untuk foto. Tidak ada bentuk pil.
- Tidak ada bayangan di halaman publik. Pemisah memakai garis dan jarak.
- Gerak hanya pada hover dan fokus.
- Foto disediakan pemilik. Selama kosong, tampil penanda "Foto belum diunggah".
- Teks tidak memakai em dash, angka karangan, atau klaim tanpa bukti.
