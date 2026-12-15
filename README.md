# SAPA-JARAK

SAPA-JARAK adalah aplikasi pengajuan bantuan Desa Jarak untuk:

1. Rehabilitasi Rumah Tidak Layak Huni (RTLH).
2. Bantuan Disabilitas.

Warga mengajukan, Kepala Dusun (Kasun) melakukan survei, lalu Pemerintah Desa memverifikasi dan meneruskan berkas ke dinas. Desa tidak mengelola penyaluran bantuan.

## Alur dan status

`SUBMITTED` → survei Kasun → `SURVEYED` → verifikasi Desa → `VERIFIED` → penerusan → `FORWARDED`.

Cabang yang dapat terjadi: `NEEDS_COMPLETION` dan `REJECTED`. Nomor tiket mengikuti format `SPJ-YYYY-NNNN`.

## Peran

| Nilai role database | Label | Akses utama |
|---|---|---|
| `public` | Warga | Pengajuan publik; setelah login, riwayat dan notifikasi akun sendiri |
| `kasun` | Kepala Dusun | Antrean dan survei di dusun yang ditugaskan |
| `admin` | Pemerintah Desa | Verifikasi, penerusan, laporan internal, data master, serta akun petugas |

Pendaftaran `/api/auth/register` hanya membuat akun `public`. Administrator pertama mendaftar melalui `/api/auth/register-staff` tanpa kode undangan; pendaftaran administrator berikutnya memerlukan kode sekali pakai dan menunggu aktivasi. Akun Kasun hanya dapat dibuat oleh administrator melalui dashboard. Rincian ada di [panduan deploy](docs/07-setup-and-deployment-guide.md).

## Keamanan dan privasi

- Dokumen pengajuan dan paket PDF disimpan pada disk privat, lalu diunduh melalui endpoint terotorisasi.
- Lacak tiket publik hanya mengembalikan nomor tiket, jenis bantuan, waktu pengajuan, status/riwayat, dan nama/waktu dinas bila sudah diteruskan.
- OTP disimpan sebagai hash, berlaku 10 menit, dan dikirim langsung oleh request ke gateway WhatsApp (bukan melalui worker queue).
- Token warga berlaku 168 jam; token petugas berlaku 12 jam.
- Browser menyimpan token autentikasi di `sessionStorage`; preferensi tampilan tema dan mode hemat data berada di `localStorage`. Data formulir pengajuan disimpan di state halaman. React context autentikasi hanya memegang metadata akun minimum, bukan rincian penerima atau dokumen.
- Retensi data belum ditetapkan. Pengajuan memakai `softDeletes`; tidak ada penghapusan otomatis.

## Teknologi

- Backend: Laravel 11, PHP 8.2+, MySQL 8, Laravel Sanctum.
- Frontend: React 18, Vite, Tailwind CSS, SweetAlert2.
- PDF: DomPDF.
- Queue: koneksi database; Supervisor menjalankan worker `queue-worker` di container aplikasi.

## Menjalankan lokal

Prasyarat: PHP dan ekstensi yang dibutuhkan Laravel, Composer, Node.js, npm, serta MySQL (atau konfigurasi database lokal lain).

```powershell
Copy-Item .env.example .env
composer install
php artisan key:generate
# Atur DB_* pada .env, kemudian:
php artisan migrate --seed
npm install
```

Seeder demo hanya berjalan pada environment `local` atau `testing`. Jalankan backend dan frontend pada terminal terpisah:

```powershell
# Terminal 1
php artisan serve --host=127.0.0.1 --port=8000
```

```powershell
# Terminal 2
npm run dev
```

```powershell
# Terminal 3: pemroses email di lingkungan lokal
php artisan queue:work --sleep=3 --tries=3
```

Vite berjalan di `http://localhost:3000`; backend di `http://localhost:8000`. Sesuaikan `CORS_ALLOWED_ORIGINS` bila origin frontend berbeda.

## API ringkas

Seluruh endpoint berada di bawah `/api`. Endpoint penting:

| Kelompok | Endpoint |
|---|---|
| Publik | `GET /public/hamlets`, `GET /public/form-config`, `POST /public/otp/request`, `POST /public/applications`, `GET /public/applications/track/{ticket}` |
| Warga | `GET /warga/applications`, `GET /warga/notifications`, `POST /warga/phone/otp/request`, `POST /warga/phone/verify`, `PUT /warga/profile` |
| Kasun | `GET /kasun/queue`, `GET /kasun/applications/{id}`, `POST /kasun/applications/{id}/survey`, `POST /kasun/applications/{id}/complete-data` |
| Pemerintah Desa | `GET /desa/dashboard`, `GET /desa/applications/{id}`, `POST /desa/applications/{id}/verify`, `POST /desa/applications/{id}/forward`, `GET /desa/applications/{id}/package.pdf`, `POST /desa/applications/{id}/dinas-status` |

`PUT /api/kasun/applications/{id}/schedule` masih terdaftar tetapi mengembalikan HTTP 410. Route pengaduan warga telah dihapus; path API yang tidak dikenal mengembalikan JSON 404 generik.

## Dokumen

- [PRD dan kontrak aktual](PRD_SAPA-JARAK_Laravel.md)
- [Indeks dokumentasi](docs/README.md)
- [Panduan petugas Desa, Kasun, dan warga](docs/panduan-petugas-desa.md)
- [Setup, deploy, antrean, dan backup](docs/07-setup-and-deployment-guide.md)

Gunakan `php artisan test` untuk tes backend dan `npm run build` untuk pemeriksaan build frontend.
