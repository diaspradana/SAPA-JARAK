# PRD — SAPA-JARAK (Revisi: Sistem Form Pengajuan RTLH & Disabilitas)

| | |
|---|---|
| **Produk** | SAPA-JARAK, Sistem Aspirasi & Pengajuan Bantuan Desa Jarak |
| **Klien** | Pemerintah Desa Jarak, Kec. Plosoklaten, Kab. Kediri |
| **Stack** | Laravel 11, PHP 8.2+, MySQL 8, React 18 + Vite, Tailwind, shadcn/ui |
| **Status** | Revisi setelah koordinasi dengan petugas Desa Jarak |

---

## 1. Latar Belakang & Perubahan Ruang Lingkup

Hasil koordinasi dengan petugas desa menetapkan bahwa sistem ini **hanya** berfungsi sebagai form pendaftaran untuk dua jenis bantuan, yaitu **Rehabilitasi RTLH** dan **Bantuan Disabilitas**. Desa tidak menyalurkan atau mengelola dana. Desa menerima pengajuan warga, memverifikasinya, lalu meneruskannya ke dinas terkait. Informasi dana dari dinas **tidak boleh dibuka** ke publik.

### 1.1 Dihapus dari versi sebelumnya

| Fitur lama | Keterangan |
|---|---|
| Public Open Ledger dan metrik anggaran | Dihapus, termasuk endpoint `/api/public/transparency/*` |
| Multi-Source Funding (APBDes, BKK, Dinsos, BAZNAS, swadaya) | Dihapus, model `Funding` dan `FundingService` |
| RAB, pengadaan material, progres fisik 0-50-100% | Dihapus, model `Procurement` dan `ProcurementService` |
| BAST dan tanda tangan digital | Dihapus, model `Handover` |
| Laporan SPJ APBDes | Dihapus, `ReportingService` |
| Validasi Musdes dan penetapan pos dana | Diganti verifikasi dan penerusan oleh desa |
| Scoring kelayakan otomatis (bobot, urgensi) | Dihapus karena kriteria resmi belum ada, diganti checklist survei yang dapat diubah |
| Decision support ML (`/predict`) dan sensor wajah publik (`ml_service`) | Dilepas: bergantung pada skor, dan tidak ada lagi foto yang tampil ke publik |

### 1.2 Tujuan baru

1. Warga dapat mengajukan RTLH atau Bantuan Disabilitas lewat web, sendiri atau atas nama orang lain.
2. Kasun melakukan survei lapangan terdokumentasi (foto, GPS, checklist, catatan).
3. Desa memverifikasi dan meneruskan paket berkas ke dinas terkait **secara digital**, dengan opsi **ekspor PDF** untuk berkas fisik.
4. Data pribadi warga terlindungi, tanpa tampilan publik yang memuat data pemohon atau dana.

### 1.3 Di luar cakupan (non-goals)

- Pengelolaan, pencatatan, atau penampilan nominal dana dan realisasi anggaran.
- Pengadaan, RAB, dan pemantauan pengerjaan fisik.
- Keputusan kelayakan otomatis (skor atau ranking).
- Integrasi langsung ke sistem dinas (penerusan dilakukan lewat email dan PDF).

---

## 2. Peran Pengguna

| Peran | Akses | Kemampuan |
|---|---|---|
| **Warga / Pelapor** | Form publik tanpa login dengan OTP WhatsApp; portal warga memakai login | Mengajukan dan melacak tiket tanpa login; melihat riwayat serta status pengajuan milik sendiri di portal |
| **Kepala Dusun (Kasun)** | Login, role database `kasun` | Melihat antrean dusunnya, survei, rekomendasi |
| **Pemerintah Desa** (Kades / Kasi Kesra) | Login, role database `admin` (label UI: "Pemerintah Desa") | Verifikasi, pilih dinas, teruskan, ekspor PDF, kelola data master |

Kasun hanya melihat pengajuan dari dusun yang menjadi wilayahnya.
Portal warga hanya menampilkan riwayat dan status pengajuan milik warga yang sedang login; portal tidak menampilkan dana atau dokumen milik pemohon lain.

---

## 3. Alur Bisnis

```
Warga ──► [SUBMITTED] ──► Kasun survei ──► [SURVEYED]
                                │
                    rekomendasi │ "Perlu dilengkapi"
                                ▼
                         [NEEDS_COMPLETION] ◄──────────┐
                                                        │
[SURVEYED] ──► Desa verifikasi ──► [VERIFIED] ──► Desa teruskan ──► [FORWARDED]
                      │
                      └──► [REJECTED]   (dengan alasan)
```

### 3.1 Status Pengajuan

| Status | Arti | Diubah oleh |
|---|---|---|
| `SUBMITTED` | Pengajuan diterima | Sistem (saat warga kirim) |
| `SURVEYED` | Survei Kasun selesai | Kasun |
| `NEEDS_COMPLETION` | Dikembalikan karena data/berkas kurang | Kasun atau Desa |
| `VERIFIED` | Disetujui desa, siap diteruskan | Desa |
| `FORWARDED` | Sudah diteruskan ke dinas | Desa |
| `REJECTED` | Ditolak, wajib mengisi alasan | Desa |

Setiap perubahan status memicu notifikasi WhatsApp ke pemohon dan satu catatan di `audit_logs`.

Perkembangan dari dinas dicatat terpisah pada tabel penerusan (`dinas_status`: `NONE`, `RECEIVED`, `IN_PROCESS`, `APPROVED`, `REJECTED`) sebagai informasi saja dan tidak mengubah status utama.

#### Pemetaan status data lama

Pemetaan berikut digunakan saat migrasi data secara bertahap. `DRAFT` yang belum pernah dikirim (`submitted_at` null) dipertahankan sebagai soft-deleted, bukan dihapus secara fisik.

| Status lama | Status baru | Catatan |
|---|---|---|
| `DRAFT` dengan `submitted_at` null | Soft delete | Data belum pernah diajukan; record tetap dapat dipulihkan |
| `SUBMITTED`, `WAITING_KASUN_VERIFICATION`, `KASUN_VERIFICATION` | `SUBMITTED` | Survei belum tercatat selesai |
| `RETURNED_WITH_NOTES` | `NEEDS_COMPLETION` | |
| `FORWARDED_TO_VILLAGE`, `VILLAGE_REVIEW` | `SURVEYED` | Sudah melewati survei Kasun, belum ada penerusan ke dinas |
| `APPROVED`, `FUNDING_ALLOCATED`, `PROCUREMENT_IN_PROGRESS`, `READY_FOR_HANDOVER`, `COMPLETED` | `VERIFIED` | Isi `status_note` dengan `Data dari alur lama`; jangan menganggap telah diteruskan ke dinas |
| `REJECTED` | `REJECTED` | Pertahankan alasan penolakan bila tersedia |

---

## 4. Kebutuhan Fungsional

### FR-1 Form Pengajuan Warga
- **FR-1.1** Pilih jenis bantuan: `RTLH` atau `DISABILITAS`.
- **FR-1.2** Data pemohon: nama, nomor WhatsApp (diverifikasi OTP), hubungan dengan penerima bila atas nama orang lain.
- **FR-1.3** Data penerima manfaat: nama, NIK, nomor KK, alamat, RT/RW, dusun, titik lokasi (opsional, peta).
- **FR-1.4** Deskripsi kebutuhan atau kondisi (teks bebas).
- **FR-1.5** Unggah dokumen sesuai syarat (lihat FR-2).
- **FR-1.6** Setelah kirim, sistem menerbitkan **nomor tiket** (format `SPJ-YYYY-NNNN`) dan mengirim ke WhatsApp pemohon.
- **FR-1.7** Pengajuan atas nama orang lain atau warga terlantar diperbolehkan. Dalam kasus ini KTP/KK boleh kosong dan Kasun melengkapi saat survei.
- **FR-1.8** Rate limiting pada OTP dan submit untuk mencegah spam.

### FR-2 Dokumen Pengajuan

Syarat dokumen disimpan di tabel `document_requirements` dan **dapat diubah desa**. Konfigurasi awal:

| Jenis | Dokumen | Wajib | Catatan |
|---|---|---|---|
| RTLH | KTP | Ya | |
| RTLH | Kartu Keluarga | Ya | |
| RTLH | Foto rumah | Ya | Minimal 1, maksimal 5 (tampak depan dan bagian rusak) |
| DISABILITAS | KTP | Ya | |
| DISABILITAS | Kartu Keluarga | Ya | |
| DISABILITAS | Surat keterangan disabilitas | Salah satu | Grup alternatif `proof` |
| DISABILITAS | Foto kondisi penyandang disabilitas | Salah satu | Pengganti bila tidak punya surat keterangan |

- **FR-2.1** Dokumen berstatus "salah satu" memakai `alternative_group`: pengajuan valid bila minimal satu dokumen dalam grup terisi.
- **FR-2.2** Format yang diterima: JPG, PNG, PDF. Maksimal 10 MB per file.
- **FR-2.3** Semua file disimpan di **disk privat** (`storage/app/private`), tidak dapat diakses lewat URL publik.
- **FR-2.4** Dokumen lain yang disebut petugas desa ("dan seterusnya") cukup ditambahkan sebagai baris baru di `document_requirements`, tanpa perubahan kode.

### FR-3 Survei Kasun
- **FR-3.1** Antrean pengajuan berstatus `SUBMITTED` / `NEEDS_COMPLETION` pada dusun Kasun.
- **FR-3.2** Form survei dibentuk dari `survey_criteria` aktif sesuai jenis bantuan: checklist ya/tidak, pilihan, atau teks.
- **FR-3.3** Kasun mengunggah foto lapangan, merekam koordinat GPS (geotagging), dan menulis catatan.
- **FR-3.4** Kasun memilih rekomendasi: `LAYAK_DITERUSKAN`, `PERLU_DILENGKAPI`, atau `TIDAK_LAYAK`. Rekomendasi bersifat saran, bukan keputusan.
- **FR-3.5** **Tidak ada skor, bobot, atau urgensi otomatis.**
- **FR-3.6** Kasun dapat melengkapi data penerima (NIK, KK) bila pengajuan dibuat atas nama orang lain.

Contoh awal checklist (placeholder, dapat diganti desa):
- RTLH: kondisi dinding, lantai, atap, sanitasi/MCK, jumlah penghuni.
- Disabilitas: jenis disabilitas, tingkat ketergantungan, kebutuhan alat bantu.

### FR-4 Verifikasi Desa
- **FR-4.1** Dashboard antrean pengajuan `SURVEYED`, dapat difilter per dusun, jenis, dan status.
- **FR-4.2** Halaman detail menampilkan data pemohon, dokumen, hasil survei, peta, dan rekomendasi Kasun.
- **FR-4.3** Aksi: **Setujui** (`VERIFIED`), **Kembalikan** (`NEEDS_COMPLETION`, wajib catatan), **Tolak** (`REJECTED`, wajib alasan).

### FR-5 Penerusan ke Dinas
- **FR-5.1** Desa memilih dinas tujuan dari `forward_targets` atau mengetik nama dinas secara manual (`forwarded_to_name`).
- **FR-5.2** Daftar dinas **belum ditetapkan** oleh petugas desa. Seeder hanya membuat dua data placeholder: "Dinas RTLH (menunggu konfirmasi)" dan "Dinas Disabilitas (menunggu konfirmasi)". Admin desa mengubah atau menambah daftar kapan saja.
- **FR-5.3** Saat meneruskan, sistem:
  1. membuat **paket berkas PDF** (lihat FR-6),
  2. **mengirim email** ke alamat dinas tujuan dengan PDF terlampir (bila email dinas terisi),
  3. mencatat penerusan: dinas, nomor surat, waktu, saluran, petugas pengirim,
  4. mengubah status ke `FORWARDED` dan mengirim notifikasi WhatsApp ke pemohon.
- **FR-5.4** Bila email dinas belum tersedia, penerusan tetap dapat dicatat dan paket PDF diunduh lalu dikirim desa lewat saluran lain (`sent_via = MANUAL`).
- **FR-5.5** Pengajuan dapat diteruskan ulang ke dinas lain. Riwayat penerusan tersimpan lengkap.
- **FR-5.6** Desa dapat mencatat `dinas_status` beserta catatan. Tidak ada kolom nominal dana.
- **FR-5.7** Format nomor surat, kop surat, serta nama dan jabatan penandatangan dikelola melalui tabel `settings` yang sudah ada, pada `group = 'letter'`. Nilai tersebut tidak di-hardcode. Petugas dapat memilih penandatangan dari pengaturan yang tersedia.

### FR-6 Ekspor PDF
- **FR-6.1** Paket berkas PDF A4 memakai kop dan format nomor surat dari `settings` (`group = 'letter'`), berisi urut:
  1. **Surat pengantar** (nomor surat dari format pengaturan, tanggal, dinas tujuan, ringkasan, nama dan jabatan penandatangan yang dipilih petugas),
  2. **Data pemohon dan penerima manfaat**,
  3. **Hasil survei Kasun** (checklist, catatan, rekomendasi, peta/koordinat),
  4. **Lampiran dokumen** (KTP, KK, surat/foto kondisi, foto rumah) dalam format gambar.
- **FR-6.2** Dapat diunduh kapan saja lewat `GET /api/desa/applications/{id}/package.pdf` untuk keperluan berkas fisik.
- **FR-6.3** PDF versi yang terkirim disimpan, agar dokumen yang diterima dinas dapat ditelusuri.

### FR-7 Pelacakan Tiket Publik
- Form publik tanpa login memungkinkan warga mengajukan dan melacak tiket.
- Halaman pelacakan publik menampilkan: nomor tiket, jenis bantuan, tanggal pengajuan, status saat ini, riwayat status (tanggal dan label), serta dinas tujuan bila sudah `FORWARDED`.
- Portal warga dengan login menyediakan riwayat dan status **milik warga yang sedang login saja**.
- Baik pelacakan publik maupun portal warga tidak menampilkan dana. Portal warga tidak boleh menampilkan dokumen milik warga lain.
- Pelacakan publik tidak menampilkan: NIK, KK, alamat lengkap, nomor telepon, atau dokumen. Akses dokumen tetap melalui endpoint terotorisasi.

### FR-8 Data Master (Desa)
- CRUD **Dinas Tujuan**, **Checklist Survei**, dan **Syarat Dokumen**.
- Nonaktifkan, bukan hapus, bila data sudah dipakai pengajuan (soft delete).

### FR-9 Rekap Internal
- Jumlah pengajuan per dusun, jenis, dan status. Hanya untuk petugas desa dan **tidak ada** tampilan publik.

### FR-10 Notifikasi
- WhatsApp: OTP, pengajuan diterima, dikembalikan, ditolak, diverifikasi, diteruskan ke dinas.
- Kegagalan kirim dicatat, dan proses utama tidak boleh terblokir karenanya.

---

## 5. Kebutuhan Non-Fungsional

| Area | Persyaratan |
|---|---|
| **Privasi** | Dokumen di disk privat, akses lewat endpoint terotorisasi atau signed URL berumur pendek. Data pribadi tidak muncul di halaman publik. |
| **Otorisasi** | Middleware `CheckUserRole`. Kasun dibatasi pada dusunnya (policy per `hamlet_id`). |
| **Audit** | Semua aksi petugas (survei, verifikasi, penerusan, unduh dokumen) tercatat di `audit_logs`. |
| **Keamanan** | Sanctum, rate limiting, validasi MIME file, nama file diacak, `.env` tidak dibagikan. |
| **OTP dan tiket** | OTP hanya disimpan sebagai hash, bukan plaintext. Bypass OTP `123456` tidak tersedia kecuali pada environment `testing`. Nomor tiket mengikuti format `SPJ-YYYY-NNNN`. |
| **Kinerja** | Halaman ringan untuk ponsel dengan koneksi terbatas. Kompresi foto di sisi klien sebelum unggah. |
| **Ketersediaan data** | Backup database dan folder storage privat secara berkala. |
| **Aksesibilitas** | Kontras memadai, ukuran tombol nyaman di ponsel, dark/light mode. |
| **Retensi** | Kebijakan penyimpanan dan penghapusan data pemohon ditentukan bersama desa. Lihat bagian 9. |

---

## 6. Model Data

### 6.1 Tabel yang dipertahankan

| Tabel | Catatan |
|---|---|
| `users` | Kolom `role` memakai `kasun` untuk Kepala Dusun dan `admin` untuk Pemerintah Desa (label UI "Pemerintah Desa"); `hamlet_id` untuk Kasun |
| `hamlets` | 5 dusun |
| `beneficiaries` | Penerima manfaat (nama, NIK, no_kk, alamat, rt, rw, hamlet_id) |
| `notifications` | Log notifikasi WhatsApp; OTP disimpan sebagai hash, bukan plaintext |
| `audit_logs` | Jejak aktivitas |
| `settings` | Tetap digunakan; pengaturan surat memakai `group = 'letter'` |

### 6.2 Tabel yang diubah

**`applications`**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| ticket_number | string unique | `SPJ-YYYY-NNNN` |
| assistance_type | enum | `RTLH`, `DISABILITAS` |
| beneficiary_id | FK | |
| hamlet_id | FK | Dusun pengajuan |
| reporter_name | string nullable | Nama pemohon/pelapor |
| reporter_phone | string nullable | Nomor WhatsApp pemohon, diverifikasi OTP |
| reporter_relationship | string | Hubungan pelapor dengan penerima |
| is_on_behalf | boolean | Diajukan atas nama orang lain |
| description | text nullable | Kondisi/kebutuhan |
| needs_description | text nullable | Kebutuhan bantuan |
| assistance_details | json nullable | Detail formulir RTLH atau Disabilitas |
| latitude, longitude | decimal nullable | Lokasi rumah/penerima |
| status | enum | Lihat bagian 3.1 |
| status_note | text nullable | Alasan kembali/tolak |
| submitted_at | timestamp nullable | |
| verified_at | timestamp nullable | Nama kolom yang sudah ada |
| timestamps, deleted_at | | `softDeletes` dipertahankan sampai kebijakan retensi diputuskan |

Kolom lama yang **dihapus**: `priority_score`, `urgency_level`, `approved_at`, dan `completed_at`. Nama kolom yang sudah ada (`assistance_type`, `reporter_name`, `reporter_phone`, `reporter_relationship`, `description`, `needs_description`, `assistance_details`) tetap dipakai. Jangan menambah kolom dana, skor, atau urgensi.

**`verifications`** (survei Kasun)
| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| application_id | FK | |
| verifier_id | FK users nullable | Tetap memakai nama kolom yang sudah ada; Kasun pelaksana survei |
| verification_level | enum | Level Kasun untuk survei |
| latitude, longitude | decimal nullable | Geotagging |
| answers | json nullable | `{criterion_id: nilai}`; menggantikan `parameters_checklist` |
| notes | text nullable | |
| recommendation | enum | `LAYAK_DITERUSKAN`, `PERLU_DILENGKAPI`, `TIDAK_LAYAK` |
| verified_at | timestamp nullable | Tetap memakai nama kolom yang sudah ada |
| timestamps | | |

Kolom `calculated_score` dan `signature_svg` dihapus. `parameters_checklist` diganti menjadi `answers`; tidak ada kolom skor.

**`documents`**
| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| application_id | FK nullable | |
| document_type | string/enum | Kategori dokumen yang ditetapkan konfigurasi |
| file_path | string | Lokasi berkas pada disk privat |
| original_filename | string nullable | |
| file_size | unsigned bigint nullable | |
| mime_type | string nullable | |
| uploaded_by | FK users nullable | Petugas pengunggah jika tersedia |
| description | text nullable | Metadata deskripsi yang sudah tersedia |
| timestamps | | |

Nama kolom `document_type`, `file_path`, `original_filename`, `file_size`, `mime_type`, dan `uploaded_by` dipertahankan. Kolom `visibility`, `public_file_path`, `blur_status`, `faces_detected`, dan `public_file_size` dihapus. Semua dokumen disimpan privat tanpa salinan publik.

### 6.3 Tabel baru

**`survey_criteria`**: checklist survei yang dapat diubah desa
| Kolom | Tipe |
|---|---|
| id | bigint PK |
| type | enum `RTLH`, `DISABILITAS` |
| label | string |
| input_type | enum `boolean`, `select`, `text` |
| options | json nullable |
| sort_order | int |
| is_active | boolean |

**`document_requirements`**: syarat dokumen yang dapat diubah desa
| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| type | enum | `RTLH`, `DISABILITAS` |
| doc_type | string | |
| label | string | Teks untuk warga |
| is_required | boolean | |
| alternative_group | string nullable | Dokumen satu grup saling menggantikan |
| max_files | int | |
| is_active | boolean | |

**`forward_targets`**: daftar dinas tujuan
| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| name | string | |
| serves_type | enum | `RTLH`, `DISABILITAS`, `BOTH` |
| email | string nullable | |
| phone, address | string nullable | |
| is_active | boolean | |

**`application_forwardings`**: riwayat penerusan
| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigint PK | |
| application_id | FK | |
| forward_target_id | FK nullable | Null bila nama diketik manual |
| forwarded_to_name | string | Nama dinas saat dikirim |
| letter_number | string | Nomor surat pengantar |
| sent_via | enum | `EMAIL`, `MANUAL` |
| sent_at | timestamp | |
| sent_by | FK users | |
| package_pdf_path | string | PDF yang terkirim |
| dinas_status | enum | `NONE`, `RECEIVED`, `IN_PROCESS`, `APPROVED`, `REJECTED` |
| dinas_status_note | text nullable | Tanpa data dana |

### 6.4 Tabel yang dihapus

`assistances`, `fundings`, `procurements`, dan `handovers` dihapus seluruhnya setelah data lama dicadangkan. Tabel `assistances` menyimpan barang, biaya, vendor, dan progres penyaluran, bukan jenis bantuan. Jenis bantuan dicatat di `applications.assistance_type`, sedangkan detail formulir berada di `applications.assistance_details`.

Tabel `settings` yang sudah ada tetap digunakan untuk format nomor surat, kop, nama penandatangan, dan jabatan pada `group = 'letter'`.

---

## 7. Spesifikasi API

Seluruh respons berformat JSON. Rute `/api/kasun/*` dan `/api/desa/*` memerlukan autentikasi Sanctum dan peran yang sesuai.

### 7.1 Publik (`/api/public`)

| Method | Endpoint | Deskripsi |
|---|---|---|
| GET | `/hamlets` | Daftar dusun |
| GET | `/form-config?type=RTLH\|DISABILITAS` | Syarat dokumen aktif per jenis |
| POST | `/otp/request` | Body: `phone`. Kirim OTP WhatsApp |
| POST | `/applications` | `multipart/form-data`: data pemohon dan penerima, `otp_code`, `documents[<doc_type>][]` |
| GET | `/applications/track/{ticket}` | Status dan riwayat status |

Validasi `POST /applications`:
- `type` wajib dan valid, `otp_code` valid, `hamlet_id` valid.
- Setiap dokumen berstatus wajib harus ada. Untuk grup alternatif, minimal satu dokumen terisi.
- Bila `is_on_behalf = true`, KTP/KK boleh kosong.
- File: JPG/PNG/PDF, maksimal 10 MB.

### 7.2 Kepala Dusun (`/api/kasun`)

| Method | Endpoint | Deskripsi |
|---|---|---|
| GET | `/queue` | Antrean dusun Kasun, mendukung filter status |
| GET | `/applications/{id}` | Detail beserta dokumen |
| GET | `/survey-criteria?type=` | Checklist aktif |
| POST | `/applications/{id}/survey` | Body: `answers`, `notes`, `latitude`, `longitude`, `recommendation`, `photos[]`. Status menjadi `SURVEYED` (atau `NEEDS_COMPLETION` bila rekomendasi `PERLU_DILENGKAPI`) |
| GET | `/documents/{id}` | Unduh dokumen (terotorisasi) |

### 7.3 Pemerintah Desa (`/api/desa`)

| Method | Endpoint | Deskripsi |
|---|---|---|
| GET | `/dashboard` | Rekap dan antrean, filter `hamlet`, `type`, `status` |
| GET | `/applications/{id}` | Detail lengkap beserta survei dan riwayat |
| POST | `/applications/{id}/verify` | Body: `decision` (`approve`\|`return`\|`reject`), `note` (wajib untuk `return`/`reject`) |
| POST | `/applications/{id}/forward` | Body: `forward_target_id` atau `forwarded_to_name`, `letter_number`, `send_email` (bool), `email_override` (opsional). Hanya untuk status `VERIFIED` |
| GET | `/applications/{id}/package.pdf` | Unduh paket berkas PDF |
| POST | `/applications/{id}/dinas-status` | Body: `forwarding_id`, `dinas_status`, `note` |
| GET | `/documents/{id}` | Unduh dokumen (terotorisasi) |
| GET/POST/PUT/DELETE | `/forward-targets` | Kelola daftar dinas tujuan |
| GET/POST/PUT/DELETE | `/survey-criteria` | Kelola checklist survei |
| GET/POST/PUT/DELETE | `/document-requirements` | Kelola syarat dokumen |
| GET | `/reports/recap` | Rekap internal per dusun, jenis, dan status |

### 7.4 Endpoint yang dihapus

`/api/public/transparency/metrics`, `/api/public/transparency/ledger`, `/api/desa/applications/{id}/validate`, `/procurement`, `/handover`, `/api/desa/reports/spj`, dan endpoint ML `/predict`, `/blur-face`.

---

## 8. Dampak ke Basis Kode

| Area | Tindakan |
|---|---|
| **Services** | Hapus `ScoringService`, `FundingService`, `ProcurementService`, `TransparencyService`, `ReportingService`. Tambah `DocumentService`, `ForwardingService`, `PackagePdfService`. Sesuaikan `ApplicationService` dan `VerificationService`. |
| **Models** | Hapus `Assistance`, `Funding`, `Procurement`, `Handover`. Tambah `SurveyCriterion`, `DocumentRequirement`, `ForwardTarget`, `ApplicationForwarding`. |
| **Controllers** | Hapus `PublicTransparencyController`. Ubah `DesaController`, `KasunController`, `PublicApplicationController`. Tambah `ForwardTargetController`, `CriteriaController`. |
| **Frontend** | Hapus halaman Open Ledger, `ScoreMeter`, BAST modal, halaman RAB/SPJ. Pertahankan portal warga ringkas untuk riwayat/status pengajuan milik sendiri. Tambah form dokumen dinamis, form survei dinamis, halaman penerusan dan ekspor PDF, halaman data master. |
| **Infrastruktur** | Hapus `ml_service`, service FastAPI di Docker Compose, dan perintah `documents:blur-pending`. Tambah paket PDF (dompdf) dan konfigurasi `MAIL_*`. |
| **Dokumentasi** | Perbarui README dan folder `docs/` (termasuk `10-face-blur-privacy-service.md` yang tidak lagi relevan). |

### Urutan migration yang disarankan
1. Tambah tabel baru: `survey_criteria`, `document_requirements`, `forward_targets`, `application_forwardings`.
2. Ubah `applications`, `verifications`, `documents` (hapus kolom skor, dana, dan blur).
3. Ubah enum status pada `applications` dan petakan status lama ke status baru.
4. Seed data awal: syarat dokumen, checklist placeholder, dua dinas placeholder; email dinas kosong sampai dikonfirmasi.
5. Migrasi dilakukan bertahap dengan migration baru, tanpa mengubah migration lama. Kolom lama dibuat nullable terlebih dahulu; penghapusan fisik kolom lama dilakukan pada Langkah 18 setelah backup dan pemetaan data.
6. Hapus tabel `assistances`, `fundings`, `procurements`, dan `handovers` melalui migration setelah data lama dicadangkan.

---

## 9. Pertanyaan Terbuka

| # | Pertanyaan | Dampak |
|---|---|---|
| 1 | Nama resmi dinas tujuan RTLH dan Disabilitas, beserta email penerima | Mengisi `forward_targets`. Sampai terjawab, memakai placeholder |
| 2 | Kriteria resmi survei dari desa atau dinas | Mengisi `survey_criteria`. Sampai terjawab, memakai checklist awal |
| 3 | Dokumen tambahan di luar KTP, KK, surat/foto kondisi, dan foto rumah (misalnya surat keterangan tidak mampu atau bukti kepemilikan tanah untuk RTLH) | Menambah `document_requirements` |
| 4 | Kebijakan retensi: berapa lama data pemohon disimpan dan siapa yang berwenang menghapus | `softDeletes` tetap dipakai; tidak ada penghapusan otomatis sebelum keputusan |

---

## 10. Kriteria Penerimaan

- [ ] Warga dapat mengajukan RTLH dan Disabilitas lewat web dengan dokumen sesuai syarat, termasuk alternatif foto kondisi bila tidak ada surat keterangan disabilitas.
- [ ] Pengajuan atas nama orang lain dapat dikirim tanpa KTP/KK.
- [ ] Kasun hanya melihat dan menyurvei pengajuan dusunnya, tanpa skor otomatis.
- [ ] Desa dapat menyetujui, mengembalikan, atau menolak, dan alasan wajib terisi.
- [ ] Desa dapat meneruskan ke dinas lewat email dengan PDF terlampir, dan dapat mengunduh PDF yang sama untuk berkas fisik.
- [ ] Daftar dinas, checklist survei, dan syarat dokumen dapat diubah desa tanpa mengubah kode.
- [ ] Tidak ada halaman atau endpoint publik yang menampilkan data pribadi atau informasi dana.
- [ ] Dokumen tidak dapat diakses tanpa otorisasi.
- [ ] Setiap perubahan status mengirim notifikasi WhatsApp dan tercatat di audit log.
