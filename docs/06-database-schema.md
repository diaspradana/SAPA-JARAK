# 06. Skema Database Aktual

Daftar berikut dirangkum dari migration yang ada dan status MySQL terakhir: semua migration `Ran`, tidak ada `Pending`. Skema belum bersih dari kolom/tabel legacy. Jangan menghapusnya di luar migration baru yang disetujui dan setelah backup.

## Tabel aplikasi inti

### `applications`

Kolom aktual berdasarkan migration:

`id`, `ticket_number`, `beneficiary_id`, `hamlet_id`, `reporter_name`, `reporter_phone`, `reporter_relationship`, `assistance_type`, `status`, `description`, `needs_description`, `assistance_details`, `is_on_behalf`, `status_note`, `latitude`, `longitude`, `submitted_at`, `verified_at`, `approved_at`, `completed_at`, `survey_scheduled_at`, `priority_score`, `urgency_level`, `created_at`, `updated_at`, `deleted_at`.

Kolom aktif untuk alur sekarang antara lain nomor tiket, relasi penerima/dusun, `reporter_*`, `assistance_type`, status, deskripsi, `assistance_details`, `is_on_behalf`, catatan status, lokasi, waktu pengajuan/verifikasi, dan soft delete.

Kolom legacy yang belum dijatuhkan: `approved_at`, `completed_at`, `survey_scheduled_at`, `priority_score`, `urgency_level`. API/resource aktif tidak menampilkan nilai skor/urgensi.

### `verifications`

Kolom aktual:

`id`, `application_id`, `verifier_id`, `verification_level`, `latitude`, `longitude`, `parameters_checklist`, `calculated_score`, `recommendation`, `notes`, `signature_svg`, `verified_at`, `answers`, `surveyed_at`, `created_at`, `updated_at`.

Alur survei memakai `answers`, `recommendation`, `notes`, koordinat, `surveyed_at`, `application_id`, dan `verifier_id`. Kolom `parameters_checklist`, `calculated_score`, `signature_svg`, `verification_level`, dan `verified_at` masih ada; kolom legacy tidak menjadi kontrak UI/API aktif.

### `documents`

Kolom aktual:

`id`, `application_id` (nullable), `document_type`, `file_path`, `original_filename`, `visibility`, `uploaded_by`, `public_file_path`, `file_size`, `mime_type`, `description`, `blur_status`, `faces_detected`, `public_file_size`, `created_at`, `updated_at`.

File aktif disimpan pada disk `private_documents`; resource hanya memuat metadata dan path tidak dikirim kepada klien. Kolom yang masih tersisa dari skema terdahulu: `visibility`, `public_file_path`, `blur_status`, `faces_detected`, `public_file_size`. Keberadaan kolom tersebut bukan alasan untuk menyimpan/melayani berkas melalui URL publik.

## Tabel aktif lainnya

| Tabel | Kolom utama |
|---|---|
| `users` | `name`, `email`, `phone`, `role`, `status`, `hamlet_id`, identitas/profil warga, `phone_verified_at`, timestamp |
| `beneficiaries` | `name`, `nik`, `kk_number`, `phone`, `hamlet_id`, `rt`, `rw`, `address`, metadata registrasi, timestamp |
| `hamlets` | `name`, `code`, status, aturan wilayah RT/RW, timestamp |
| `survey_criteria` | `type`, `label`, `input_type`, `options`, `sort_order`, `is_active`, timestamp |
| `document_requirements` | `type`, `doc_type`, `label`, `is_required`, `alternative_group`, `max_files`, `is_active`, timestamp |
| `forward_targets` | `name`, `serves_type`, `email`, `phone`, `address`, `is_active`, timestamp |
| `application_forwardings` | `application_id`, `forward_target_id`, `forwarded_to_name`, `letter_number`, `sent_via`, `sent_at`, `sent_by`, `package_pdf_path`, `dinas_status`, `dinas_status_note`, `email_status`, `email_error`, `sent_to_email`, `email_attempts`, timestamp |
| `notifications` | `application_id`, `recipient_phone`, `channel`, `event_type`, `message`, `status`, `failure_reason`, hash OTP, expiry, sent time |
| `audit_logs` | actor, action, entity, old/new values, IP, user-agent, timestamp |
| `settings` | `key`, `value`, `group`, `type`, `description`, timestamp |
| `personal_access_tokens` | token Sanctum, abilities, last use, expiry |
| `jobs`, `job_batches`, `failed_jobs` | queue database dan catatan job gagal |

Migration queue memeriksa keberadaan tabel sebelum membuatnya. `down()` migration tersebut sengaja kosong agar rollback tidak menjatuhkan tabel antrean yang mungkin sudah ada sebelum migration ini.

## Tabel legacy yang masih ada

Migration lama yang sudah diterapkan tetap membuat tabel `assistances`, `fundings`, `procurements`, dan `handovers`. Tidak ada route aktif pada alur baru yang memakainya. Tabel ini berpotensi berisi data lama; jangan menjatuhkan tabel sebelum backup dan inventarisasi data. Penghapusan direncanakan pada migration Langkah 18.

## Status data

`applications.status` sekarang bertipe string untuk menerima status baru dan nilai migrasi; enum domain aktif hanya `SUBMITTED`, `SURVEYED`, `NEEDS_COMPLETION`, `VERIFIED`, `FORWARDED`, `REJECTED`.

Pemetaan status legacy, aturan transisi, dan seluruh keputusan skema ada di [PRD](../PRD_SAPA-JARAK_Laravel.md).
