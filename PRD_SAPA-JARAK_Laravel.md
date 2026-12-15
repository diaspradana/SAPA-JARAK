# PRD SAPA-JARAK — RTLH dan Disabilitas

| | |
|---|---|
| Produk | Sistem pengajuan bantuan Desa Jarak |
| Stack | Laravel 11, React 18/Vite, MySQL |
| Status dokumen | Diselaraskan dengan implementasi yang diperiksa pada Langkah 17 |

## 1. Tujuan dan batas ruang lingkup

SAPA-JARAK menerima pengajuan RTLH dan Disabilitas, mendukung survei lapangan oleh Kasun, verifikasi Pemerintah Desa, dan penerusan berkas ke dinas melalui email atau pencatatan saluran manual. Keputusan dan penyaluran bantuan berada di luar sistem.

Tidak ada fitur penetapan kelayakan otomatis, pengelolaan pengadaan, atau halaman publik untuk data internal. Sejumlah migration dan kolom dari skema lama masih ada; lihat bagian 6. Itu bukan fitur yang boleh digunakan dan belum dihapus dari basis data.

## 2. Peran, registrasi, dan sesi

| Role | Label | Hak utama |
|---|---|---|
| `public` | Warga | Form dan pelacakan publik; portal akun milik sendiri |
| `kasun` | Kepala Dusun | Antrean, detail, survei, dan pelengkapan data di dusun terdaftar |
| `admin` | Pemerintah Desa | Dashboard, verifikasi, penerusan, rekap, data master, pengelolaan akun |

`POST /api/auth/register` hanya membuat role `public`. Petugas mendaftar melalui `POST /api/auth/register-staff` menggunakan kode satu kali yang terikat pada role dan (untuk Kasun) dusun. Admin pertama dapat aktif langsung bila belum ada admin; pendaftaran petugas setelahnya berstatus `inactive` sampai diaktifkan admin. Kode dibuat melalui `php artisan app:issue-staff-invitation {admin|kasun}` atau panel admin.

Token warga berlaku 168 jam; token petugas berlaku 12 jam. Warga baru perlu memverifikasi nomor akun sebelum riwayat pengajuan tampil.

## 3. Alur dan status aktual

| Status | Makna |
|---|---|
| `SUBMITTED` | Pengajuan masuk atau kembali ke antrean Kasun setelah data dilengkapi |
| `SURVEYED` | Survei Kasun selesai; rekomendasi Kasun dapat bernilai `LAYAK_DITERUSKAN` atau `TIDAK_LAYAK` |
| `NEEDS_COMPLETION` | Kasun atau Desa meminta data/dokumen dilengkapi |
| `VERIFIED` | Disetujui Desa dan siap diteruskan |
| `FORWARDED` | Penerusan tercatat; penerusan ulang ke dinas berbeda tidak mengubah status ini |
| `REJECTED` | Ditolak Desa dengan catatan |

Transisi yang diizinkan:

| Status awal | Status tujuan |
|---|---|
| `SUBMITTED` | `SURVEYED`, `NEEDS_COMPLETION` |
| `SURVEYED` | `VERIFIED`, `NEEDS_COMPLETION`, `REJECTED` |
| `NEEDS_COMPLETION` | `SUBMITTED`, `REJECTED` |
| `VERIFIED` | `FORWARDED` |
| `FORWARDED`, `REJECTED` | Tidak ada transisi status utama berikutnya |

Catatan tanggapan dinas disimpan pada riwayat penerusan dan tidak mengubah status utama.

### Pemetaan nilai status lama

Migration pemetaan yang sudah diterapkan mempertahankan pemetaan berikut. `DRAFT` yang belum pernah dikirim dibuat soft-deleted, bukan dihapus secara fisik.

| Nilai lama | Nilai sekarang | Catatan |
|---|---|---|
| `DRAFT` tanpa `submitted_at` | Soft-deleted | Record tetap tersimpan |
| `SUBMITTED`, `WAITING_KASUN_VERIFICATION`, `KASUN_VERIFICATION` | `SUBMITTED` | Survei belum selesai |
| `RETURNED_WITH_NOTES` | `NEEDS_COMPLETION` | |
| `FORWARDED_TO_VILLAGE`, `VILLAGE_REVIEW` | `SURVEYED` | Belum diteruskan ke dinas |
| `APPROVED`, `FUNDING_ALLOCATED`, `PROCUREMENT_IN_PROGRESS`, `READY_FOR_HANDOVER`, `COMPLETED` | `VERIFIED` | Catatan `Data dari alur lama`; bukan bukti telah diteruskan |
| `REJECTED` | `REJECTED` | |

## 4. Kebutuhan fungsional

### FR-1 — Form warga

- Pilih `RTLH` atau `DISABILITAS`.
- Data pemohon: `reporter_name`, `reporter_phone`, `reporter_relationship`, `is_on_behalf`; OTP 6 digit.
- Data penerima: `beneficiary_name`, `nik`, `kk_number`, `hamlet_id`, `rt`, `rw`, `address`, `description`; lokasi `latitude`/`longitude` opsional.
- Jika `is_on_behalf=true`, `nik` dan `kk_number` boleh kosong. Kategori dokumen `KTP` dan `KK` juga dikecualikan dari kewajiban; Kasun dapat melengkapi data kosong.
- Nomor tiket berbentuk `SPJ-YYYY-NNNN`.
- Rate limit OTP, kirim pengajuan, dan lacak tiket diterapkan.

### FR-2 — Dokumen

Persyaratan aktif dibaca dari `GET /api/public/form-config?type=...`. Seeder awal memasukkan:

| Jenis | Syarat awal |
|---|---|
| RTLH | KTP, KK, 1–5 foto rumah |
| Disabilitas | KTP, KK, dan salah satu: surat keterangan disabilitas atau foto kondisi |

Format yang diterima adalah JPG/PNG/PDF, maksimal 10 MB per berkas. Dokumen disimpan di disk privat. Persyaratan dapat diubah lewat data master.

### FR-3 — Survei Kasun

- Antrean hanya untuk dusun akun Kasun, status `SUBMITTED` dan `NEEDS_COMPLETION`; filter `status` dan `per_page` didukung. Tidak ada pencarian pada endpoint ini.
- Kriteria aktif dimuat dari `GET /api/kasun/survey-criteria?type=...`.
- Jawaban dikirim pada `answers`, catatan `notes`, lokasi `latitude`/`longitude`, rekomendasi `recommendation`, dan `status_note` jika perlu dilengkapi.
- Rekomendasi: `LAYAK_DITERUSKAN`, `PERLU_DILENGKAPI`, `TIDAK_LAYAK`. Rekomendasi selain `PERLU_DILENGKAPI` menghasilkan `SURVEYED`; rekomendasi adalah masukan untuk Desa, bukan keputusan akhir.
- `LAYAK_DITERUSKAN` mewajibkan setidaknya satu foto. Maksimal 5 foto JPG/PNG, ukuran 10 MB per foto. Teks jawaban kriteria maksimal 1.000 karakter; `notes`/`status_note` maksimal 5.000 karakter.
- Form jadwal sudah tidak tersedia; endpoint jadwal lama mengembalikan 410.

### FR-4 — Verifikasi Desa

Dashboard mendukung filter `status`, `hamlet_id`, `type`, `date_from`, `date_to`, `search`, dan `per_page`. Aksi `POST /api/desa/applications/{id}/verify` memakai JSON:

| Field | Nilai/aturan |
|---|---|
| `decision` | `approve`, `return`, atau `reject` |
| `note` | Wajib untuk `return` dan `reject` |

Keputusan setuju menghasilkan `VERIFIED`; kembali menghasilkan `NEEDS_COMPLETION`; tolak menghasilkan `REJECTED`.

### FR-5 — Penerusan dan status dinas

- `POST /api/desa/applications/{id}/forward` menerima JSON dengan `forward_target_id` atau `forwarded_to_name` (salah satu), `letter_number` opsional, `send_email` boolean wajib, dan `email_override` opsional.
- Endpoint menerima status `VERIFIED` maupun `FORWARDED`; penerusan ulang harus menuju dinas berbeda dan tetap menyimpan riwayat.
- Bila alamat email tersedia dan `send_email=true`, pencatatan penerusan berhasil dahulu lalu email diproses asinkron. Status email: `PENDING`, `SENT`, atau `FAILED`. Kegagalan email tidak membatalkan penerusan.
- Jika alamat email kosong atau email tidak dipilih, saluran tercatat `MANUAL`; petugas mengunduh PDF lalu mengirimnya melalui saluran di luar sistem.
- Status dinas memakai `forwarding_id`, `dinas_status` (`NONE`, `RECEIVED`, `IN_PROCESS`, `APPROVED`, `REJECTED`), dan `note` opsional.
- Format surat/kop dan identitas penandatangan memakai settings `letter.*`. Saat ini PDF membaca nama/jabatan penandatangan langsung dari setting; pemilihan penandatangan khusus per penerusan belum tersedia.

### FR-6 — PDF pratinjau dan final

- `GET /api/desa/applications/{id}/package.pdf?forward_target_id=...` menghasilkan pratinjau dinamis untuk status `VERIFIED`. Pratinjau tidak disimpan dan tidak membuat penerusan.
- Untuk status `FORWARDED`, endpoint tanpa parameter mengambil PDF final yang tersimpan; `forwarding_id` opsional memilih riwayat tertentu. Berkas disajikan inline dengan header no-store dan unduhan dicatat.
- Paket memuat surat pengantar, data pengajuan, hasil survei, gambar yang dapat disematkan, serta daftar nama lampiran PDF. Lampiran PDF asli dikirim terpisah sebagai attachment email, bukan digabung ke dalam PDF paket.
- PDF final disimpan di disk privat dan digunakan ulang untuk unduhan.

### FR-7 — Pelacakan dan portal warga

Pelacakan publik hanya mengembalikan `ticket_number`, `assistance_type`, label jenis, `submitted_at`, `status`, label status, `status_history`, dan (bila diteruskan) `forwarded_to_name` serta `forwarded_at`. Tidak mengembalikan NIK, KK, alamat, telepon, dokumen, catatan internal, atau status dinas.

Portal warga menampilkan data terkait akun warga yang nomor teleponnya sudah diverifikasi. Notifikasi warga hanya mengekspos metadata (`id`, `event_type`, `status`, `created_at`).

### FR-8 — Data master dan rekap

Pemerintah Desa mengelola dinas tujuan, checklist survei, dan syarat dokumen. Jika record sudah dipakai, endpoint penghapusan menonaktifkannya, bukan menghapus secara fisik. Rekap internal tersedia di `/api/desa/dashboard` dan `/api/desa/reports/recap`.

### FR-9 — Notifikasi dan audit

OTP dan notifikasi WhatsApp dikirim sinkron saat request berjalan. Hasil gateway dicatat; kegagalan notifikasi tidak membatalkan alur utama. Email penerusan diproses oleh queue worker.

### FR-10 — Persetujuan dan retensi

Antarmuka pengajuan meminta persetujuan penggunaan data, tetapi kode frontend saat ini tidak mengirim nilai persetujuan dan backend tidak menyimpan `consent_at`. Bukti persetujuan yang dapat diaudit masih belum terpenuhi. Kebijakan retensi belum ditetapkan; pengajuan mempertahankan `softDeletes` dan tidak dihapus otomatis.

## 5. Keamanan dan operasi

- Route petugas memakai Sanctum, token lifetime, dan pembatasan role; Kasun dibatasi berdasarkan `hamlet_id`.
- Berkas dibaca melalui endpoint unduh terotorisasi, bukan URL berkas publik.
- Production wajib memakai `APP_DEBUG=false`, HTTPS, APP_KEY tetap, origin CORS yang benar, proxy tepercaya yang dibatasi, dan cache rate limit persisten.
- Seeder demo hanya untuk `local`/`testing`. Seeder master dijalankan satu kali pada production setelah migration, tidak diulang setelah data diedit.
- Backup harus mencakup database dan `storage/app/private`; backup berisi data pribadi sehingga perlu enkripsi dan kontrol akses.

## 6. Skema aktual dan status migration

Pemeriksaan `migrate:status` pada database MySQL proyek menunjukkan semua migration berstatus `Ran`, tanpa migration `Pending`. Migration bertahap yang ada belum menghapus kolom/tabel lama.

### 6.1 Tabel inti

Nama kolom lama dipertahankan: `reporter_name`, `reporter_phone`, `assistance_type`, `document_type`, `file_path`, dan lainnya. Rincian lengkap termasuk kolom legacy yang masih ada dicatat dalam [kamus skema](docs/06-database-schema.md).

`applications.assistance_details` adalah JSON untuk rincian formulir; `assistances` bukan tabel jenis bantuan.

### 6.2 Legacy yang masih tersimpan

Tabel `assistances`, `fundings`, `procurements`, dan `handovers` masih dibuat oleh migration lama dan belum dijatuhkan. Kolom `applications.priority_score`, `urgency_level`, `approved_at`, `completed_at`, `survey_scheduled_at`; kolom `verifications.calculated_score`, `parameters_checklist`, `signature_svg`; dan kolom `documents.visibility`, `public_file_path`, `blur_status`, `faces_detected`, `public_file_size` juga masih ada sebagai legacy.

Penghapusan hanya dilakukan melalui migration baru yang disetujui setelah backup dan pemeriksaan data, pada Langkah 18. Jangan mengedit migration lama, menghapus data, atau menjalankan `migrate:fresh` pada database berisi data.

## 7. Ringkasan endpoint

Kontrak lengkap dan payload terdapat di [Referensi API](docs/05-api-reference.md). Prefix di bawah sudah mencantumkan `/api`.

| Area | Endpoint utama |
|---|---|
| Publik | `/api/public/hamlets`, `/api/public/form-config`, `/api/public/otp/request`, `/api/public/applications`, `/api/public/applications/track/{ticket}` |
| Warga | `/api/warga/applications`, `/api/warga/notifications`, `/api/warga/phone/otp/request`, `/api/warga/phone/verify` |
| Kasun | `/api/kasun/queue`, `/api/kasun/applications/{id}`, `/api/kasun/applications/{id}/survey`, `/api/kasun/applications/{id}/complete-data`, `/api/kasun/documents/{id}` |
| Desa | `/api/desa/dashboard`, `/api/desa/applications/{id}`, `/api/desa/applications/{id}/verify`, `/api/desa/applications/{id}/forward`, `/api/desa/applications/{id}/package.pdf`, `/api/desa/applications/{id}/dinas-status` |
| Admin | `/api/admin/*` untuk pengaturan, akun, dusun, undangan, dan audit |

## 8. Dampak ke basis kode

Implementasi utama berada di `app/Http/Controllers/Api`, `app/Http/Requests/Api`, `app/Http/Resources`, `app/Services`, dan `src/views`. Route API didefinisikan di `routes/api.php`; perubahan database dilakukan melalui migration baru. Bagian ini tidak menyetujui perubahan kode atau penghapusan data legacy.

## 9. Perbedaan implementasi yang masih perlu keputusan

1. Rute `POST /api/warga/pengaduan` masih terdaftar, padahal pengaduan bukan cakupan produk ini.
2. Checkbox persetujuan belum menjadi field API atau bukti tersimpan.
3. Pengaturan penandatangan berlaku global pada saat PDF dibuat; pilihan penandatangan per penerusan belum didukung.
4. Tabel dan kolom legacy pada bagian 6.2 masih ada; penghapusannya menunggu migration Langkah 18 dan keputusan penanganan data.
5. Seeder mengisi dinas tujuan placeholder tanpa email. `letter.number_format` dan `letter.header_name` juga perlu diganti dari placeholder sebelum surat produksi diterbitkan.
6. Kriteria penerimaan, statusnya, dan bukti tes ada pada [gap dan review penerimaan](docs/04-unimplemented-and-gap-analysis.md).

## 10. Kriteria Penerimaan

- [x] Warga dapat mengajukan RTLH dan Disabilitas, termasuk foto kondisi sebagai alternatif surat keterangan.
- [x] Pengajuan atas nama orang lain dapat dikirim tanpa NIK/KK dan dokumen KTP/KK.
- [x] Kasun hanya dapat mengakses pengajuan dusunnya; survei tidak memakai hasil skor.
- [x] Desa dapat menyetujui, mengembalikan, atau menolak dengan catatan wajib untuk dua tindakan terakhir.
- [x] Desa dapat meneruskan melalui email atau mencatat jalur manual, menyimpan PDF final, mencatat status dinas, dan meneruskan ulang ke dinas berbeda.
- [x] Dinas tujuan, checklist survei, dan syarat dokumen dikelola sebagai data master.
- [x] Endpoint pelacakan publik membatasi field; dokumen memerlukan otorisasi.
- [x] Perubahan status dicatat pada audit log dan hasil pengiriman notifikasi disimpan.
- [ ] Bukti persetujuan penggunaan data tersimpan di server. Checkbox UI belum dikirim dan belum ada `consent_at`.

Status dan bukti tes terperinci ada pada [review penerimaan](docs/04-unimplemented-and-gap-analysis.md).
