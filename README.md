# 🏛️ SAPA-JARAK (Sistem Aspirasi & Pengajuan Bantuan Desa Jarak)

> **Platform pengajuan bantuan Rehabilitasi RTLH dan Bantuan Disabilitas, diverifikasi berjenjang oleh Kepala Dusun dan Pemerintah Desa, lalu diteruskan secara digital ke dinas terkait.**
> *Pemerintah Desa Jarak, Kecamatan Plosoklaten, Kabupaten Kediri, Jawa Timur*

[![Laravel](https://img.shields.io/badge/Laravel-11.x-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![React](https://img.shields.io/badge/React-18.x-61DAFB?style=for-the-badge&logo=react&logoColor=black)](https://reactjs.org)
[![TailwindCSS](https://img.shields.io/badge/Tailwind_CSS-3.4-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white)](https://tailwindcss.com)
[![shadcn/ui](https://img.shields.io/badge/shadcn%2Fui-Components-000000?style=for-the-badge&logo=shadcnui&logoColor=white)](https://ui.shadcn.com)
[![License](https://img.shields.io/badge/License-MIT-green.svg?style=for-the-badge)](LICENSE)

---

## 📖 Tentang SAPA-JARAK

**SAPA-JARAK** adalah sistem **form pengajuan bantuan** untuk warga Desa Jarak. Sistem mencakup dua jenis bantuan:

1. **Rehabilitasi Rumah Tidak Layak Huni (RTLH)**
2. **Bantuan Disabilitas**

Peran desa dalam sistem ini adalah **menerima, memverifikasi, dan meneruskan** pengajuan ke dinas terkait. Keputusan dan penyaluran bantuan sepenuhnya berada di dinas.

> **Ruang lingkup:** SAPA-JARAK **tidak** mengelola dana bantuan. Sistem tidak menyimpan atau menampilkan nominal anggaran, realisasi dana, RAB, maupun laporan keuangan. Tidak ada dashboard transparansi dana untuk publik.

Warga dapat menggunakan form publik tanpa login untuk mengajukan dan melacak tiket. Portal warga dengan login juga dipertahankan secara ringkas untuk melihat riwayat dan status pengajuan milik sendiri; portal ini tidak menampilkan dana atau dokumen pemohon lain.

Masalah yang diselesaikan:

1. **Akses warga**: formulir ramah mobile, dapat diajukan sendiri maupun atas nama orang lain (misalnya tetangga lansia atau warga terlantar).
2. **Data lapangan**: survei faktual oleh Kepala Dusun (Kasun) dengan geotagging GPS, foto, dan catatan.
3. **Penerusan ke dinas**: desa mengirim paket berkas secara digital, dengan opsi ekspor PDF jika dinas memerlukan berkas fisik.

---

## 🔄 Alur Sistem

```
┌──────────────────────────────────────────┐
│ 1. WARGA / MASYARAKAT                    │
│ Isi form (RTLH / Disabilitas) + unggah   │
│ dokumen, verifikasi OTP WhatsApp         │
│ → mendapat nomor tiket                   │
└────────────────────┬─────────────────────┘
                     ▼
┌──────────────────────────────────────────┐
│ 2. KEPALA DUSUN (KASUN)                  │
│ Survei lapangan: checklist kondisi,      │
│ foto, GPS, catatan, rekomendasi          │
└────────────────────┬─────────────────────┘
                     ▼
┌──────────────────────────────────────────┐
│ 3. PEMERINTAH DESA                       │
│ Cek kelengkapan berkas, setujui / kembalikan│
│ Pilih dinas tujuan                       │
└────────────────────┬─────────────────────┘
                     ▼
┌──────────────────────────────────────────┐
│ 4. DITERUSKAN KE DINAS TERKAIT           │
│ Kirim digital (email + PDF paket berkas) │
│ atau ekspor PDF untuk berkas fisik       │
└──────────────────────────────────────────┘
```

**Status tiket:** `Diajukan` → `Disurvei Kasun` → `Diverifikasi Desa` → `Diteruskan ke Dinas`
Status cabang: `Perlu Dilengkapi`, `Ditolak`.
Nomor tiket mengikuti format `SPJ-YYYY-NNNN`.

---

## 🌟 Fitur Utama

### 1. 📝 Form Pengajuan Warga
- Pilihan jenis bantuan: **RTLH** atau **Disabilitas**.
- Dapat diajukan di web oleh pemohon sendiri atau **atas nama orang lain**.
- Verifikasi nomor pelapor via **OTP WhatsApp** 6 digit.
- Pelacakan status memakai nomor tiket tanpa login.
- Portal warga dengan login menampilkan riwayat dan status pengajuan milik warga yang sedang login saja.

### 2. 📎 Dokumen Pengajuan

| Dokumen | RTLH | Disabilitas |
|---|---|---|
| KTP | Wajib | Wajib |
| Kartu Keluarga (KK) | Wajib | Wajib |
| Foto rumah (tampak depan dan kondisi kerusakan) | Wajib | - |
| Surat keterangan disabilitas | - | Wajib, **atau diganti foto kondisi penyandang disabilitas** jika tidak punya |

Daftar dokumen dikelola sebagai **data yang dapat diubah** oleh desa, sehingga persyaratan tambahan dapat ditambahkan tanpa mengubah kode.

### 3. 🔎 Survei Kasun (Tanpa Skor)
- Checklist kondisi (ya/tidak), foto lapangan, koordinat GPS, dan catatan bebas.
- Rekomendasi Kasun: **Layak diteruskan**, **Perlu dilengkapi**, atau **Tidak layak**.
- Isi checklist dapat diubah desa kapan saja. Tidak ada bobot, skor, atau urgensi otomatis, karena kriteria penilaian resmi belum ditetapkan.

### 4. ✅ Verifikasi & Penerusan oleh Desa
- Cek kelengkapan berkas dan hasil survei.
- Pilih **dinas tujuan** dari daftar yang dikelola desa, atau ketik manual bila belum terdaftar.
- Nomor surat pengantar dan tanggal penerusan tercatat otomatis.

### 5. 📤 Pengiriman Digital & Ekspor PDF
- Sistem membuat **paket berkas PDF** (data pemohon, hasil survei, foto, dokumen, surat pengantar).
- **Kirim digital** lewat email ke dinas tujuan, dengan paket PDF terlampir.
- **Ekspor PDF** siap cetak A4 berkop Pemerintah Desa Jarak bila dinas memerlukan berkas fisik.
- Desa dapat mencatat perkembangan dari dinas (diterima, diproses, disetujui, ditolak) tanpa informasi dana.

### 6. 📱 Notifikasi WhatsApp
Pemberitahuan ke warga setiap status berubah, termasuk saat pengajuan diteruskan ke dinas.

### 7. 🛡️ Privasi Data
- Seluruh dokumen (KTP, KK, foto) disimpan di **storage privat**, tanpa salinan publik, dan hanya dapat diakses melalui endpoint terotorisasi.
- Kasun hanya dapat melihat data dan dokumen pengajuan dari dusunnya; Pemerintah Desa dapat melihat pengajuan untuk tugas verifikasi.
- Halaman pelacakan publik hanya menampilkan informasi status yang diperlukan, tanpa NIK, KK, alamat lengkap, nomor telepon, atau dokumen.
- Portal warga hanya menampilkan riwayat/status pengajuan dengan `reporter_phone` yang cocok dengan nomor akun terverifikasi; NIK tidak digunakan untuk mengaitkan akun dan penerima. Tidak menampilkan data pribadi, dana, atau dokumen.
- OTP disimpan sebagai hash, bukan plaintext. Bypass OTP `123456` hanya diizinkan pada environment `testing`.
- Rate limiter OTP menggunakan cache. Production wajib memakai cache persisten dan bersama seperti Redis atau database, bukan `array`. Reset cache menghapus counter percobaan salah; OTP tetap kedaluwarsa dalam 10 menit, tetapi dapat menerima hingga lima percobaan baru sebelum kedaluwarsa.
- Aktivitas petugas dicatat di audit log.

### 8. 🧩 Data dan Peran
- Nilai role database: `kasun` untuk Kepala Dusun dan `admin` untuk Pemerintah Desa (label UI: **Pemerintah Desa**).
- Jenis bantuan disimpan pada `applications.assistance_type`; rincian formulir pada `applications.assistance_details` (JSON).
- Tabel `assistances` tidak digunakan dan dihapus seluruhnya karena sebelumnya menyimpan barang, biaya, vendor, dan progres penyaluran.
- Pengaturan format nomor surat, kop, nama penandatangan, dan jabatan disimpan pada tabel `settings` dengan `group = 'letter'`.
- `softDeletes` pada pengajuan dipertahankan sampai desa menetapkan kebijakan retensi. Tidak ada penghapusan otomatis.

### 9. 🌓 Dark & Light Mode
Desain **shadcn/ui** dengan palet **Deep Emerald & Slate Civic**, mendukung mode gelap/terang.

---

## 🗂️ Cakupan Wilayah (5 Dusun Desa Jarak)

| Kode | Nama Dusun | Kepala Dusun (Kasun) |
|---|---|---|
| `JL` | Dusun Jarak Lor | Bpk. Suwandi |
| `JK` | Dusun Jarak Kidul | Bpk. Budi Santoso |
| `KLS` | Dusun Kalasan | Bpk. Agus Santoso |
| `SG` | Dusun Sagi | Bpk. Bambang Purnomo |
| `SB` | Dusun Simbar | Bpk. Djoko Supriyanto |

---

## 💻 Tech Stack

**Backend:** Laravel 11.x, PHP 8.2+ (disarankan 8.4), MySQL 8.0, Eloquent ORM, Laravel Sanctum, Role-based Middleware, Rate Limiting. Ekspor PDF memakai `barryvdh/laravel-dompdf` (disarankan).

**Frontend:** React 18, Vite 5, shadcn/ui + Radix UI, Tailwind CSS 3.4, Lucide React, SweetAlert2.

---

## 📁 Struktur Direktori

```
SAPA-JARAK
├── app/
│   ├── Http/
│   │   ├── Controllers/Api/
│   │   │   ├── PublicApplicationController.php  # Pengajuan warga, OTP, lacak tiket
│   │   │   ├── KasunController.php              # Antrean & submit survei
│   │   │   ├── DesaController.php               # Verifikasi, penerusan, ekspor PDF
│   │   │   ├── ForwardTargetController.php      # Kelola daftar dinas tujuan
│   │   │   ├── CriteriaController.php           # Kelola checklist survei & syarat dokumen
│   │   │   └── AuthController.php
│   │   └── Middleware/CheckUserRole.php
│   ├── Models/
│   │   ├── User, Hamlet, Beneficiary, Application, Verification, Document
│   │   ├── SurveyCriterion, DocumentRequirement
│   │   ├── ForwardTarget, ApplicationForwarding
│   │   └── Notification, AuditLog
│   └── Services/
│       ├── ApplicationService.php               # Nomor tiket & transisi status
│       ├── VerificationService.php              # Survei Kasun
│       ├── DocumentService.php                  # Validasi & penyimpanan dokumen privat
│       ├── ForwardingService.php                # Penerusan ke dinas
│       ├── PackagePdfService.php                # Paket berkas PDF & surat pengantar
│       └── WhatsAppNotificationService.php      # Gateway WhatsApp & OTP
├── database/migrations/ , seeders/
├── routes/api.php , web.php
├── src/                                         # Frontend React
└── PRD_SAPA-JARAK_Laravel.md                    # Spesifikasi lengkap
```

---

## ⚙️ Instalasi & Menjalankan Proyek

### 1. Prasyarat
- PHP `>= 8.4.1` (ekstensi `pdo_mysql`, `mbstring`, `curl`, `gd`; `pdo_sqlite` untuk tes)
- Composer `>= 2.x`
- Node.js `>= 18.x` dan NPM
- MySQL (mis. via XAMPP)

### 2. Setup Pertama (Windows/XAMPP)

```
cd /d "C:\Users\Dias Pradana\Documents\SAPA-JARAK"
if not exist .env copy .env.example .env
composer install
php artisan key:generate
```

Nyalakan **MySQL**, buat database kosong `sapa_jarak` lewat phpMyAdmin, sesuaikan `DB_*` di `.env` bila perlu, lalu:

```
php artisan config:clear
php artisan migrate --seed
php artisan storage:link
npm install
```

> Jangan menjalankan `migrate:fresh` pada database yang berisi data. Jangan membagikan file `.env`.

Di production, jalankan `php artisan db:seed --force` **satu kali** setelah migrasi untuk mengisi data master. Jangan jalankan ulang setelah data master diedit. Seeder demo hanya aktif pada environment `local` dan `testing`.

Atur `upload_max_filesize` dan `post_max_size` minimal `12M` di `php.ini` untuk unggahan dokumen. Konfigurasi email (`MAIL_*`) dan WhatsApp gateway diisi di `.env` agar pengiriman digital dan OTP berfungsi.

### 3. Menjalankan

**Terminal 1 (backend):**
```
php artisan serve --host=127.0.0.1 --port=8000
```
**Terminal 2 (frontend):**
```
npm run dev
```
Buka **http://localhost:3000**.

**Terminal 3 (queue worker):**
```
php artisan queue:work
```

### 4. Build Produksi
```
npm run build
```

### 5. Docker Compose
```
cp .env.docker.example .env
docker compose up -d --build
```
Aplikasi di `http://localhost:8000`, health check di `/up`. Mode pengembangan: `docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d --build`.

---

## 📡 Ringkasan API

### Publik (`/api/public`)

| Method | Endpoint | Deskripsi |
|---|---|---|
| GET | `/hamlets` | Daftar dusun |
| GET | `/form-config?type=` | Syarat dokumen per jenis bantuan |
| POST | `/otp/request` | Minta OTP WhatsApp |
| POST | `/applications` | Kirim pengajuan (multipart) |
| GET | `/applications/track/{ticket}` | Lacak status tiket |

### Portal Warga (`/api/warga`, perlu login)

| Method | Endpoint | Deskripsi |
|---|---|---|
| GET | `/applications` | Riwayat dan status pengajuan milik warga yang login |
| GET | `/notifications` | Notifikasi milik warga yang login |
| POST | `/phone/otp/request` | Minta OTP untuk memverifikasi nomor akun |
| POST | `/phone/verify` | Verifikasi nomor akun melalui OTP |

### Kepala Dusun (`/api/kasun`)

| Method | Endpoint | Deskripsi |
|---|---|---|
| GET | `/queue` | Antrean pengajuan dusun |
| GET | `/applications/{id}` | Detail pengajuan |
| GET | `/survey-criteria?type=` | Checklist survei aktif |
| POST | `/applications/{id}/survey` | Kirim hasil survei |

### Pemerintah Desa (`/api/desa`)

| Method | Endpoint | Deskripsi |
|---|---|---|
| GET | `/dashboard` | Rekap pengajuan (internal) |
| GET | `/applications/{id}` | Detail pengajuan |
| POST | `/applications/{id}/verify` | Setujui / kembalikan / tolak |
| POST | `/applications/{id}/forward` | Teruskan ke dinas (kirim email + simpan PDF) |
| GET | `/applications/{id}/package.pdf` | Unduh paket berkas PDF |
| POST | `/applications/{id}/dinas-status` | Catat perkembangan dari dinas |
| CRUD | `/forward-targets` | Kelola daftar dinas tujuan |
| CRUD | `/survey-criteria` | Kelola checklist survei |
| CRUD | `/document-requirements` | Kelola syarat dokumen |

Spesifikasi lengkap (payload, aturan validasi, model data) ada di [PRD_SAPA-JARAK_Laravel.md](PRD_SAPA-JARAK_Laravel.md).

---

## 🧪 Akun Uji Coba (environment `local`)

1. **Warga / Pelapor**: form pengajuan dan pelacakan tanpa login; portal riwayat warga memerlukan login.
2. **Kepala Dusun** (role `kasun`): `kasun.kalasan@jarak-kediri.desa.id` / `password`
3. **Pemerintah Desa** (role `admin`): `kades@jarak-kediri.desa.id` atau `kesra@jarak-kediri.desa.id` / `password`

---

## 📄 Lisensi

Dikembangkan untuk **Pemerintah Desa Jarak, Kecamatan Plosoklaten, Kabupaten Kediri**. Didistribusikan di bawah lisensi **MIT License**.
