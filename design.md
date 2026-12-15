# Panduan Visual SAPA-JARAK

Dokumen ringkas ini merangkum pola visual yang dipakai frontend saat ini. Dokumen ini bukan spesifikasi fitur baru.

## Prinsip

- Tampilkan satu tugas utama per layar dengan label dan instruksi yang jelas.
- Utamakan tata letak mobile-first, jarak yang lega, serta target sentuh yang mudah digunakan.
- Gunakan kontras yang memadai; status dan pesan tidak boleh dibedakan hanya dengan warna.
- Tampilkan fokus keyboard dengan jelas dan pertahankan label yang terhubung ke kontrol.

## Palet

Warna antarmuka menggunakan token CSS pada `src/index.css` dan palet utama Tailwind:

- Hijau utama: `#123B2A` hingga `#2F8F63`; token utama terang `hsl(156 58% 24%)`.
- Latar terang: `hsl(140 15% 98%)`; permukaan kartu putih.
- Teks terang: `hsl(160 30% 9%)`; garis pemisah `hsl(150 12% 88%)`.
- Status memakai warna emerald, amber, rose, dan sky beserta teks dan ikon yang sesuai.

## Tipografi

Font sans utama adalah Plus Jakarta Sans, dengan fallback Inter dan font sistem. Ukuran dan ketebalan mengikuti skala tipografi Tailwind yang digunakan komponen.

## Komponen dan tema

Komponen bersama menggunakan token untuk latar, teks, kartu, garis, input, fokus, dan radius. Pola yang digunakan mencakup tombol, kontrol formulir, kartu, badge status, dialog, tabel, dan timeline.

Tema terang memakai token `:root`. Tema gelap diaktifkan melalui kelas `.dark` pada elemen akar dan memakai token latarnya sendiri; komponen perlu mempertahankan keterbacaan pada kedua tema.

## Alur utama

1. Warga mengajukan permohonan RTLH atau Disabilitas.
2. Kepala Dusun melakukan survei.
3. Pemerintah Desa memverifikasi permohonan.
4. Pemerintah Desa meneruskan permohonan ke dinas.
