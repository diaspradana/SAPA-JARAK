# 01. Ikhtisar Sistem

SAPA-JARAK adalah aplikasi pengajuan bantuan Desa Jarak dengan dua jenis formulir: RTLH dan Disabilitas. Desa mengelola penerimaan, survei Kasun, verifikasi, dan penerusan berkas. Keputusan dan penyaluran berada di dinas.

## Peran

- Warga: mengajukan melalui form publik, melacak nomor tiket, dan setelah verifikasi nomor telepon melihat pengajuan sendiri.
- Kasun: mengakses antrean dan pengajuan pada dusun yang ditugaskan, melakukan survei serta meminta pelengkapan.
- Pemerintah Desa (`admin` di database): memverifikasi, meneruskan, mencatat tanggapan dinas, mengelola data master dan akun.

## Alur utama

`SUBMITTED` → survei → `SURVEYED` → verifikasi Desa → `VERIFIED` → penerusan → `FORWARDED`.

Pengajuan dapat menjadi `NEEDS_COMPLETION` atau `REJECTED`. Setelah dilengkapi, pengajuan kembali ke antrean Kasun sebagai `SUBMITTED`. Rekomendasi Kasun tidak menjadi keputusan akhir.

## Prinsip data

- Lacak publik hanya memuat informasi tiket dan status yang diizinkan oleh resource backend.
- Dokumen dan paket PDF disimpan pada disk privat.
- Tidak ada pengelolaan nilai bantuan dalam alur aktif.
- Retensi belum diputuskan; pengajuan memakai soft delete dan tidak dihapus otomatis.

## Kesiapan implementasi

Seluruh migration yang diperiksa berstatus `Ran`. Namun skema masih memuat tabel dan kolom legacy yang menunggu migration penghapusan Langkah 18. Endpoint pengaduan warga juga masih ada di backend walaupun bukan bagian dari alur produk.

Lihat [PRD](../PRD_SAPA-JARAK_Laravel.md), [gap penerimaan](./04-unimplemented-and-gap-analysis.md), dan [setup produksi](./07-setup-and-deployment-guide.md).
