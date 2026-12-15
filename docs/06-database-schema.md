# 06. Skema Database

Dokumen ini menggambarkan skema target setelah migration pembersihan legacy Langkah 18. Migration baru belum diterapkan pada MySQL; operator menjalankannya setelah meninjau hasil `migrate --pretend`.

## Tabel aplikasi inti

### `applications`

Kolom:

`id`, `ticket_number`, `beneficiary_id`, `hamlet_id`, `reporter_name`, `reporter_phone`, `reporter_relationship`, `assistance_type`, `status`, `description`, `needs_description`, `assistance_details`, `is_on_behalf`, `status_note`, `latitude`, `longitude`, `submitted_at`, `verified_at`, `created_at`, `updated_at`, `deleted_at`.

`assistance_details` menyimpan rincian formulir sebagai JSON. `deleted_at` mendukung soft delete; penghapusan otomatis tidak dilakukan.

### `verifications`

Kolom:

`id`, `application_id`, `verifier_id`, `latitude`, `longitude`, `recommendation`, `notes`, `verified_at`, `answers`, `surveyed_at`, `created_at`, `updated_at`.

### `documents`

Kolom:

`id`, `application_id` (nullable), `document_type`, `file_path`, `original_filename`, `uploaded_by`, `file_size`, `mime_type`, `description`, `created_at`, `updated_at`.

File disimpan pada disk `private_documents`; resource hanya memuat metadata dan path tidak dikirim kepada klien. `description` juga menandai keterkaitan foto survei.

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

## Pembersihan skema legacy

Migration Langkah 18 menghapus tabel lama `assistances`, `fundings`, `procurements`, dan `handovers`, kolom legacy dari `applications`, `verifications`, dan `documents`, serta key scoring/transparency dan `village.active_budget_year`. Migration lama tetap berada di repository sebagai riwayat; jangan mengedit atau menjalankannya ulang secara terpisah.

Audit sebelum migration menemukan data pada tabel lama. Dump SQL privat tersedia di `database/archive/legacy_tables_2026-12-15.sql`, yang diabaikan Git. File fisik di `storage/app/public/documents` tidak dihapus oleh migration; peninjauan dan pembersihan manual harus dilakukan terpisah.

## Status data

`applications.status` bertipe string; enum domain aktif hanya `SUBMITTED`, `SURVEYED`, `NEEDS_COMPLETION`, `VERIFIED`, `FORWARDED`, `REJECTED`.

Pemetaan status legacy, aturan transisi, dan seluruh keputusan skema ada di [PRD](../PRD_SAPA-JARAK_Laravel.md).
