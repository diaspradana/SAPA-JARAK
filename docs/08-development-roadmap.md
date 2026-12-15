# 08. Tindak Lanjut

Dokumen ini hanya mencatat gap yang terkonfirmasi pada kode saat review; bukan rencana pengerjaan otomatis.

## Memerlukan keputusan pemilik sistem

1. Tetapkan durasi retensi dan tata cara pemulihan/penghapusan data soft-deleted.
2. Putuskan kebutuhan bukti persetujuan server-side (`consent_at`); saat ini UI meminta persetujuan tetapi request tidak mengirimnya.
3. Putuskan apakah setiap penerusan memerlukan pilihan penandatangan; saat ini PDF memakai setting penandatangan global.
4. Putuskan penghapusan/penonaktifan `POST /api/warga/pengaduan` yang tidak termasuk ruang lingkup.
5. Konfirmasi nama/email dinas, data master checklist/dokumen, serta setting surat yang menggantikan placeholder.
6. Tentukan penanganan data di tabel/kolom legacy sebelum migration Langkah 18.
7. Tetapkan jadwal, enkripsi, lokasi, retensi, dan pengujian restore backup.

## Perbaikan proses rilis yang disarankan

- Tambahkan `php artisan test` ke pipeline CI setelah mendapat persetujuan perubahan workflow.
- Tambahkan pemeriksaan operasional untuk worker, antrean gagal, gateway WhatsApp, dan SMTP.
- Bersihkan container runtime lama bernama `sapa_jarak_ai` hanya setelah memastikan container tersebut bukan bagian dari aplikasi lain dan tidak menyimpan data yang diperlukan.

Tidak ada rencana fitur baru selain keputusan dan gap di atas tanpa persetujuan pemilik.
