# 05. Referensi API Aktual

Semua endpoint memiliki prefix `/api`. Respons normal berbentuk JSON `{ "success": true, ... }`; validasi umumnya HTTP 422 dengan `errors`. Endpoint petugas memakai Bearer token Sanctum dan token lifetime. Body untuk endpoint tanpa berkas adalah JSON; endpoint berkas menggunakan multipart.

## Publik

| Method | Path | Catatan |
|---|---|---|
| GET | `/api/public/hamlets` | Dusun aktif |
| GET | `/api/public/form-config?type=RTLH\|DISABILITAS` | Persyaratan dokumen; field data: `document_type`, `label`, `is_required`, `alternative_group`, `max_files` |
| POST | `/api/public/otp/request` | JSON: `phone`, `name` opsional; gateway dipanggil sinkron |
| POST | `/api/public/applications` | Multipart, lihat kontrak submit di bawah |
| GET | `/api/public/applications/track/{ticket}` | Data whitelist tiket; 404 generik; rate-limited |

### Submit aplikasi

Field request: `assistance_type`, `reporter_name`, `reporter_phone`, `reporter_relationship`, `is_on_behalf`, `beneficiary_name`, `nik`, `kk_number`, `address`, `rt`, `rw`, `hamlet_id`, `description`, `needs_description` opsional, `assistance_details` opsional, `latitude`/`longitude` opsional, `otp_code`, dan `documents[<document_type>][]`.

`is_on_behalf=true` membolehkan `nik`/`kk_number` dan dokumen `KTP`/`KK` kosong. OTP harus enam digit. Berkas maksimal 10 MB; jenis dokumen dan kewajiban diperiksa berdasarkan konfigurasi aktif.

Respons sukses HTTP 201 hanya memuat `ticket_number`, `status`, dan `status_label`.

### Tracking publik

`data` hanya memiliki `ticket_number`, `assistance_type`, `assistance_type_label`, `submitted_at`, `status`, `status_label`, `status_history` (status, label, tanggal), `forwarded_to_name`, dan `forwarded_at`. Data pribadi, detail dinas, dan catatan internal tidak disertakan.

## Warga terautentikasi

| Method | Path | Kontrak ringkas |
|---|---|---|
| GET | `/api/warga/applications` | Pengajuan terkait nomor akun terverifikasi; daftar kosong bila nomor belum diverifikasi |
| GET | `/api/warga/notifications` | Metadata notifikasi: `id`, `event_type`, `status`, `created_at` |
| POST | `/api/warga/phone/otp/request` | Meminta OTP untuk nomor akun saat ini |
| POST | `/api/warga/phone/verify` | JSON `otp_code` enam digit |
| PUT | `/api/warga/profile` | Memperbarui profil |
| POST | `/api/warga/pengaduan` | Route lama; hanya login, tanpa middleware role warga; di luar ruang lingkup |

`applications`, `notifications`, dan verifikasi telepon menerapkan `role:public`. Route profil dan pengaduan hanya menerapkan autentikasi/token lifetime; route pengaduan tidak menyimpan isi pesan pada record khusus.

## Autentikasi

| Method | Path | Akses |
|---|---|---|
| GET | `/api/auth/admin-registration-status` | Publik |
| POST | `/api/auth/register` | Publik; selalu role warga |
| POST | `/api/auth/register-staff` | Publik dengan kode undangan satu kali; role request hanya `admin`/`kasun` |
| POST | `/api/auth/login` | Publik |
| GET | `/api/auth/demo-accounts` | Hanya local/testing |
| GET | `/api/auth/me` | Login |
| POST | `/api/auth/logout`, `/api/auth/logout-all` | Login |
| PUT | `/api/auth/password` | Login; `current_password`, `new_password`, `new_password_confirmation` |

## Kasun (`role:kasun`)

| Method | Path | Kontrak ringkas |
|---|---|---|
| GET | `/api/kasun/queue?status=&per_page=` | `status` hanya `SUBMITTED`/`NEEDS_COMPLETION`; `per_page` 1–100; hasil terscope dusun |
| GET | `/api/kasun/applications/{id}` | Data detail dan metadata dokumen |
| GET | `/api/kasun/survey-criteria?type=RTLH\|DISABILITAS` | Kriteria aktif dan terurut |
| POST | `/api/kasun/applications/{id}/survey` | Multipart: `answers`, `notes`, `latitude`, `longitude`, `recommendation`, `status_note`, `photos[]` |
| POST | `/api/kasun/applications/{id}/complete-data` | Multipart untuk field penerima yang belum ada dan dokumen tambahan |
| GET | `/api/kasun/documents/{id}` | Unduh Blob terotorisasi |
| GET | `/api/kasun/reports/export` | Ekspor internal, mengandung data pribadi |
| PUT | `/api/kasun/applications/{id}/schedule` | Route lama; selalu HTTP 410 |

Rekomendasi: `LAYAK_DITERUSKAN`, `PERLU_DILENGKAPI`, `TIDAK_LAYAK`. Minimal satu foto diwajibkan untuk `LAYAK_DITERUSKAN`; `status_note` wajib untuk `PERLU_DILENGKAPI`. Jawaban kriteria boolean/select/text divalidasi server.

## Pemerintah Desa (`role:admin`)

| Method | Path | Kontrak ringkas |
|---|---|---|
| GET | `/api/desa/dashboard` | Filter: `status`, `hamlet_id`, `type`, `date_from`, `date_to`, `search`, `per_page`; berisi rekap dan antrean |
| GET | `/api/desa/applications/{id}` | Detail, survey, dokumen, audit status, dan penerusan |
| POST | `/api/desa/applications/{id}/verify` | JSON: `decision=approve\|return\|reject`, `note` wajib untuk return/reject |
| POST | `/api/desa/applications/{id}/forward` | JSON: `forward_target_id` atau `forwarded_to_name`, `letter_number` opsional, `send_email` boolean wajib, `email_override` opsional |
| POST | `/api/desa/applications/{id}/forwardings/{forwarding}/resend-email` | JSON kosong; memproses resend |
| GET | `/api/desa/applications/{id}/package.pdf` | VERIFIED: pratinjau; FORWARDED: PDF final tersimpan |
| POST | `/api/desa/applications/{id}/dinas-status` | JSON: `forwarding_id`, `dinas_status`, `note` opsional |
| GET | `/api/desa/documents/{id}` | Unduh Blob terotorisasi |
| DELETE | `/api/documents/{id}` | Hapus dokumen sesuai otorisasi dan status aplikasi |
| GET | `/api/desa/reports/recap` | Rekap agregat; parameter opsional tanggal dan format `json`/`csv` |
| GET | `/api/desa/reports/beneficiaries/export` | Ekspor internal |

PDF pratinjau dapat menerima query `forward_target_id`. PDF final menerima `forwarding_id` opsional untuk memilih catatan penerusan. Dokumen final dikembalikan inline dan `Cache-Control: private, no-store`.

## Data master Desa

`/api/desa/forward-targets`, `/api/desa/survey-criteria`, `/api/desa/document-requirements` mendukung operasi baca/tulis sesuai route. Kriteria juga memiliki `POST /survey-criteria/reorder`; syarat dokumen memiliki `POST /document-requirements/bulk`. Penghapusan record yang sudah dipakai mengubahnya menjadi tidak aktif.

## Admin dan kesehatan

- `GET /api/admin/overview`
- `/api/admin/managed-accounts/{category}`: GET/POST dan PUT/DELETE pada `/{id}`
- `/api/admin/users`: GET/POST dan GET/PUT/DELETE pada `/{id}`
- `/api/admin/hamlets`: GET/POST dan GET/PUT/DELETE pada `/{id}`
- `GET /api/admin/invitation-code`; `POST /api/admin/invitation-code/regenerate`
- `GET/PUT /api/admin/settings`; `GET/PUT /api/admin/settings/{key}`
- `GET /api/admin/audit-logs` dan `GET /api/admin/audit-logs/{id}`
- `/up` health endpoint Laravel.

Tidak ada endpoint publik data agregat/data internal. Referensi ini tidak mendokumentasikan route pengelolaan internal sebagai fitur warga.
