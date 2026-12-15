# 04. Gap Implementasi dan Review Kriteria Penerimaan

Status di bawah didasarkan pada route/request/resource dan tes yang ada. Hasil tes sebelumnya pada Langkah 16: 178 passed, 1 skipped, 1.773 assertions; jalankan kembali sebelum rilis final.

## Kriteria penerimaan PRD bagian 10

| # | Kriteria | Status | Bukti | Catatan |
|---|---|---|---|---|
| 1 | RTLH dan Disabilitas dapat diajukan; surat disabilitas dapat diganti foto kondisi | Terpenuhi | `ApplicationEndToEndWorkflowTest::test_rtlh_public_submission_runs_through_survey_verification_forwarding_dinas_status_and_tracking`, `test_disability_photo_condition_alternative_runs_through_the_full_workflow`; `PublicApplicationApiTest::test_disability_submission_accepts_either_alternative_proof` | |
| 2 | Pengajuan atas nama orang lain dapat tanpa KTP/KK | Terpenuhi | `PublicApplicationApiTest::test_on_behalf_submission_can_omit_ktp_and_kk_and_marks_beneficiary_unregistered_without_nik` | |
| 3 | Kasun hanya dapat melihat/mensurvei dusunnya; tidak memakai hasil skor | Terpenuhi | `KasunSurveyApiTest::test_queue_is_scoped_filtered_paginated_and_masks_nik`, `ApplicationEndToEndWorkflowTest::test_kasun_cannot_access_another_hamlets_detail_document_survey_or_completion` | Kolom legacy terkait masih ada di database, tetapi tidak diekspos sebagai hasil survei |
| 4 | Desa dapat setuju, mengembalikan, menolak; catatan wajib untuk kembali/tolak | Terpenuhi | `DesaWorkflowApiTest::test_verify_decisions_apply_allowed_transitions_and_append_status_note` | |
| 5 | Email penerusan, PDF final identik, serta opsi manual | Terpenuhi | `ApplicationForwardingApiTest::test_forward_sends_private_pdf_and_email_body_contains_only_allowed_summary`, `test_forward_without_email_uses_manual_channel_and_explains_download`, `test_forwarded_package_download_returns_exact_stored_pdf_and_audits_final_download` | SMTP diproses asinkron; kegagalan email tidak membatalkan penerusan |
| 6 | Data master dapat diubah tanpa perubahan kode aplikasi | Terpenuhi | `DesaWorkflowApiTest::test_forward_target_crud_and_used_target_deactivation`, `test_survey_criteria_validate_select_and_preserve_used_labels`, `test_document_requirement_bulk_validates_final_alternative_groups_atomically` | Record terpakai dinonaktifkan, bukan dihapus |
| 7 | Endpoint publik tidak mengekspos data pribadi atau data internal | Terpenuhi dengan catatan | `PublicApplicationApiTest::test_track_response_is_exactly_whitelisted_and_hides_personal_data`, `ApplicationForwardingApiTest::test_dinas_status_updates_only_forwarding_and_public_track_does_not_expose_details` | `POST /api/warga/pengaduan` tetap terdaftar sebagai route terautentikasi di luar PRD |
| 8 | Dokumen memerlukan otorisasi | Terpenuhi dengan catatan | `DocumentDownloadTest::test_download_requires_login`, `test_kasun_cannot_download_from_another_hamlet`; `ApplicationEndToEndWorkflowTest::test_public_endpoints_and_public_storage_never_expose_private_application_data` | `docker/entrypoint.sh` masih membuat `public/storage` melalui `storage:link`; pastikan tidak ada dokumen pribadi di disk `public` |
| 9 | Status diaudit dan notifikasi WhatsApp dicatat | Terpenuhi secara best-effort | Tes workflow end-to-end, `PublicApplicationApiTest::test_whatsapp_failure_does_not_fail_application_submission`, dan implementasi `WhatsAppNotificationService` | Gateway dapat gagal; catatan kegagalan disimpan, sehingga tidak berarti pesan pasti diterima/dibaca |

## Perbedaan/gap yang tidak diperbaiki dalam langkah dokumentasi

1. **Bukti persetujuan belum disimpan.** Formulir memiliki checkbox, tetapi tidak mengirim field persetujuan; backend tidak memiliki `consent_at`.
2. **Penandatangan per penerusan belum dapat dipilih.** PDF membaca `letter.signatory_name` dan `letter.signatory_title` dari setting global; request penerusan tidak menerima pilihan penandatangan.
3. **Legacy database belum dibersihkan.** Tabel lama masih ada dan kolom lama belum dijatuhkan. Semua migration yang diperiksa berstatus `Ran`; penghapusan menunggu Langkah 18 setelah backup dan keputusan atas data.
4. **Route pengaduan/profil masih ada di luar kontrak role warga.** `POST /api/warga/pengaduan` tidak memakai middleware `role:public`, hanya menulis tipe/outcome ke audit log (bukan isi pesan), lalu mengembalikan nomor acak tanpa record pengaduan. `PUT /api/warga/profile` juga tidak memakai middleware role. Keduanya berada di grup yang hanya mensyaratkan login. Keduanya perlu keputusan; tidak diubah pada langkah dokumentasi.
5. **Konfigurasi surat awal berupa placeholder.** Seeder mengisi format nomor surat dan kop dengan placeholder; data harus diisi sebelum menerbitkan PDF produksi. Dinas tujuan awal belum memiliki email, sehingga penerusan awal memakai `MANUAL`.
6. **CI tidak menjalankan PHPUnit.** Workflow `.github/workflows/deploy.yml` menjalankan build frontend dan migration SQLite, tetapi tidak menjalankan `php artisan test`.
7. **Container lama di luar Compose.** Audit terdahulu menemukan container runtime lama yang tidak tercantum pada Compose saat ini. Konfirmasi identitas dan ketergantungannya sebelum menghentikan atau menghapusnya; jangan menghapus volume/data secara spekulatif.
8. **Worker email.** Job mempunyai `$tries = 1`, sedangkan konfigurasi Supervisor memberi `--tries=3`; untuk job ini batas class berlaku. Kegagalan SMTP ditangkap dan mengubah `email_status` menjadi `FAILED`, bukan masuk `failed_jobs`. Resend menggunakan endpoint API; rincian lengkap di [panduan deployment](./07-setup-and-deployment-guide.md).
9. **State frontend akun.** `AuthContext` menyimpan nama dan email akun selama sesi React aktif. Token ada di `sessionStorage`; NIK, KK, alamat, telepon penerima, dan berkas tidak dimasukkan ke context tersebut. Jika larangan context global mencakup nama/email, perlu keputusan apakah metadata ini boleh dipertahankan untuk tampilan akun.
10. **Bundle frontend yang disajikan Laravel belum sinkron dengan source.** `resources/views/spa.blade.php` masih menunjuk bundle lama di `public/assets/`; bundle tersebut memuat teks antarmuka yang tidak lagi sesuai ruang lingkup. `npm run build` hanya menghasilkan `dist/`; sebelum rilis Laravel, jalankan dan tinjau `npm run build:laravel` agar bundle dan halaman Blade diperbarui bersama.
11. **Symlink storage publik masih dibuat saat startup.** `docker/entrypoint.sh` menjalankan `php artisan storage:link --force || true` bila `public/storage` belum ada. Tes mengonfirmasi berkas aplikasi berada di disk privat, tetapi startup tetap menautkan `storage/app/public`; verifikasi isi disk publik dan setujui perubahan kode terpisah sebelum menghapus perilaku ini.

## Daftar siap-produksi

| Item | Kondisi | Tindakan sebelum go-live |
|---|---|---|
| SMTP | Belum ada kredensial produksi di template | Isi `MAIL_*`; uji penerusan ke alamat dinas yang disetujui |
| WhatsApp token | Kosong di template | Isi URL/token gateway resmi; simulasi harus nonaktif |
| Origin frontend | `localhost:3000` untuk dev; production belum ditentukan | Tetapkan domain HTTPS dan samakan `CORS_ALLOWED_ORIGINS` |
| Trusted proxy | Kosong di template | Isi IP/CIDR proxy aktual saja, atau tetap kosong bila tidak ada |
| `APP_KEY` | Kosong pada template | Buat sekali, simpan aman, dan pertahankan saat deploy |
| Retensi data | Belum diputuskan | Tetapkan masa simpan, otorisasi pemulihan, dan jadwal backup |
| Bukti persetujuan (`consent_at`) | Belum direkam server | Putuskan kebutuhan dan implementasi sebelum mengandalkan bukti persetujuan |
| Akun demo | Seeder membatasi demo ke `local`/`testing` | Pastikan tidak ada akun demo/import data demo pada production |
| Backup terjadwal | Belum dikonfigurasi oleh aplikasi | Jadwalkan backup database dan storage privat, enkripsi, uji restore |
| HTTPS | Bergantung konfigurasi server/domain | Aktifkan sertifikat TLS dan verifikasi origin/proxy |
| Master dan surat | Dinas awal tanpa email; beberapa setting surat placeholder | Konfirmasi dinas/checklist/dokumen dan isi settings `letter.*` |
| Legacy database | Tabel/kolom lama masih tersimpan | Backup, inventarisasi, dan setujui migration Langkah 18 |

## Keputusan tambahan

- Tetapkan kebijakan retensi dan siapa yang boleh memulihkan/menghapus soft-deleted application.
- Tentukan apakah akan menambahkan penyimpanan `consent_at` dan pemilihan penandatangan per penerusan.
- Putuskan penghapusan route pengaduan.
- Cadangkan database/storage privat, periksa data legacy, lalu rencanakan migration Langkah 18.
- Isi SMTP, WhatsApp, origin frontend, trusted proxy, APP_KEY, data dinas, checklist, syarat dokumen, serta settings surat.
- Pastikan tidak ada akun demo, backup terjadwal/enkripsi, domain HTTPS, dan pemantauan worker sebelum go-live.
