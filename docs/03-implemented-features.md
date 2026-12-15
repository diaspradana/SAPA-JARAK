# 03. Fitur yang Tersedia

Daftar ini merujuk pada route, controller, resource, dan halaman frontend aktif. Perbedaan yang belum selesai ada di [dokumen gap](./04-unimplemented-and-gap-analysis.md).

## Warga dan publik

- Pengajuan RTLH/Disabilitas dengan OTP WhatsApp, dokumen dinamis, dan opsi mewakili orang lain.
- Form dokumen memuat syarat aktif dari `document_requirements`.
- Pelacakan tiket tanpa login menggunakan resource yang hanya mengirim field yang diizinkan.
- Portal warga, verifikasi telepon, notifikasi metadata, dan profil.
- Pengajuan aktif hanya terlihat pada portal warga bila nomor telepon akun sudah diverifikasi.

## Kasun

- Antrean tersaring per dusun, filter status, dan paginasi.
- Detail pengajuan dan metadata dokumen; file hanya dapat diambil lewat route terotorisasi.
- Survei dinamis dari `survey_criteria`, foto lapangan, GPS, catatan, dan rekomendasi.
- Pelengkapan data/dokumen pada status yang sesuai.
- Ekspor laporan tersedia pada endpoint Kasun dan memuat data internal.

## Pemerintah Desa

- Dashboard dengan rekap per status, jenis, dusun; filter tanggal, status, dusun, jenis, pencarian, dan paginasi.
- Detail dengan survei, dokumen, riwayat status, dan riwayat penerusan.
- Setuju, kembalikan, dan tolak; catatan wajib untuk dua keputusan terakhir.
- Penerusan email/manual dan penerusan ulang ke tujuan berbeda.
- Pratinjau PDF sebelum penerusan dan unduhan final dari PDF tersimpan.
- Pencatatan status tanggapan dinas.
- Pengelolaan dinas tujuan, kriteria survei, syarat dokumen, akun, dusun, settings, undangan, dan audit log.

## Operasional

- Semua migration saat pemeriksaan berstatus `Ran`.
- Health endpoint Laravel tersedia di `/up`.
- Email diproses queue worker; WhatsApp diproses sinkron.
- Akun demo hanya di-seed pada environment `local`/`testing`.

## Bukan fitur aktif

Route lama untuk jadwal survei mengembalikan HTTP 410. Endpoint `POST /api/warga/pengaduan` masih ada di backend tetapi bukan halaman/fitur dalam ruang lingkup aktif. Sisa skema lama dirinci pada [06 — Skema database](./06-database-schema.md).
