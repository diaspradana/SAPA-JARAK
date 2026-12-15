# Panduan Pengguna SAPA-JARAK

Bahasa sederhana untuk Pemerintah Desa, Kasun, dan warga.

## A. Pemerintah Desa

### Masuk dan akun petugas

1. Buka alamat aplikasi resmi dan masuk dengan nomor telepon/email serta kata sandi.
2. Role `admin` ditampilkan sebagai **Pemerintah Desa**.
3. Admin pertama mendaftar tanpa kode undangan bila belum ada akun admin. Pendaftaran admin berikutnya memakai kode undangan dan menunggu aktivasi.
4. Kelola akun melalui menu **Manajemen Akun**: buat/nonaktifkan akun Kasun, kelola akun warga termasuk mengganti password atas permintaan warga, terbitkan kode undangan admin, dan lihat log aktivitas petugas desa.
5. Kasun hanya didaftarkan langsung oleh admin dan dikaitkan dengan dusun. Kode undangan admin ditampilkan satu kali; kirim melalui jalur aman dan jangan menaruhnya di dokumen umum.

### Memeriksa dan memutuskan pengajuan

1. Buka dashboard dan pilih pengajuan yang perlu ditinjau. Filter tersedia untuk status, dusun, jenis, rentang tanggal, pencarian, dan jumlah per halaman.
2. Periksa detail pemohon/penerima, dokumen, hasil survei Kasun, dan riwayat.
3. Pilih **Setujui**, **Kembalikan**, atau **Tolak**. Untuk mengembalikan atau menolak, isi catatan/alasan.
4. Keputusan tidak mengirim data pribadi ke halaman lacak publik.

### Meneruskan ke dinas

1. Hanya status `VERIFIED` atau penerusan ulang dari `FORWARDED` yang dapat diteruskan.
2. Pilih dinas terdaftar atau masukkan nama dinas. Periksa nomor surat dan tujuan email.
3. Jika alamat email tersedia, pilih kirim email. Penerusan dicatat terlebih dahulu; email diproses worker dan dapat berstatus `PENDING`, `SENT`, atau `FAILED`.
4. Jika email tidak tersedia/tidak dipilih, penerusan menggunakan saluran `MANUAL`. Unduh PDF dan kirim lewat saluran resmi di luar aplikasi.
5. Jika email gagal, buka riwayat penerusan dan pilih kirim ulang bila belum mencapai tiga attempt total. Kegagalan email tidak membatalkan pencatatan penerusan.
6. Pratinjau PDF tersedia saat status `VERIFIED`; PDF final tersimpan setelah penerusan. PDF memuat data pribadi, jadi simpan dan kirim hanya ke tujuan resmi.

### Mencatat perkembangan dinas

Pada detail pengajuan, pilih riwayat penerusan yang benar, lalu catat `dinas_status` dan catatan. Status tanggapan tidak mengubah status utama aplikasi.

### Mengubah data master dan surat

- **Dinas Tujuan:** isi nama, jenis yang dilayani, alamat/email/telepon jika tersedia, lalu aktifkan. Alamat email kosong berarti penerusan dapat dicatat manual.
- **Checklist Survei:** atur jenis bantuan, label, tipe (`boolean`, `select`, `text`), opsi untuk select, urutan, dan status aktif.
- **Syarat Dokumen:** atur jenis, label, wajib/tidak, grup alternatif, jumlah file, dan status aktif.
- Item yang sudah digunakan dinonaktifkan, bukan dihapus.
- Atur nomor surat dan kop melalui settings `letter.number_format` dan `letter.header_name`. Format nomor surat membutuhkan placeholder `{number}`. Nama/jabatan penandatangan dibaca dari `letter.signatory_name` dan `letter.signatory_title`; saat ini nilainya berlaku global dan belum dapat dipilih per penerusan.
- Seeder production mengisi placeholder sekali. Jangan jalankan lagi setelah data master diedit.

## B. Kepala Dusun (Kasun)

1. Masuk dengan akun role `kasun`.
2. Antrean hanya menampilkan pengajuan untuk dusun yang terhubung pada akun. Filter yang tersedia hanya status dan paginasi.
3. Buka tiket, periksa data dan metadata dokumen. Untuk melihat berkas gunakan tombol pratinjau/unduh terotorisasi; jangan membagikan file ke pihak yang tidak terkait.
4. Isi checklist aktif, catatan, rekomendasi, lokasi GPS bila tersedia, dan foto lapangan. `LAYAK_DITERUSKAN` memerlukan minimal satu foto; `PERLU_DILENGKAPI` memerlukan catatan.
5. `TIDAK_LAYAK` adalah rekomendasi Kasun, bukan penolakan final. Pemerintah Desa menetapkan keputusan.
6. Jika status `NEEDS_COMPLETION`, lengkapi kolom kosong dan dokumen. Data yang telah terisi tidak ditimpa.
7. Jadwal survei lama tidak tersedia (route mengembalikan 410).

## C. Warga

1. Pilih RTLH atau Disabilitas; baca syarat dokumen yang ditampilkan.
2. Minta OTP pada nomor WhatsApp yang aktif, lalu masukkan enam digit sebelum kedaluwarsa. Jangan bagikan OTP.
3. Isi pemohon dan penerima. Jika mengajukan atas nama orang lain, tandai pilihan tersebut; backend membolehkan NIK/KK dan dokumen KTP/KK kosong.
4. Unggah dokumen yang diminta. Untuk Disabilitas, surat keterangan atau foto kondisi merupakan pilihan alternatif.
5. Periksa ringkasan, setujui penggunaan data, lalu kirim. Nomor tiket dipakai untuk lacak status.
6. Draf formulir berada di halaman browser dan tidak dirancang untuk disimpan permanen. Hindari menggunakan perangkat bersama.
7. Untuk melihat riwayat di portal warga, daftar/masuk lalu verifikasi nomor telepon akun. Pelacakan tiket publik tetap dapat digunakan tanpa login.

## Bantuan dan privasi

Hubungi petugas Desa melalui kontak resmi bila OTP, email, atau berkas bermasalah. Data identitas dan dokumen hanya digunakan untuk memproses pengajuan; dokumen tidak tersedia pada halaman publik.
