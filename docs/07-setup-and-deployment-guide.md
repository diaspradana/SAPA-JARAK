# 07. Setup, Deployment, dan Operasi

Panduan ini memakai Docker Compose yang tersedia di repository. Periksa dan sesuaikan `.env` produksi sebelum menjalankan perintah. Jangan salin rahasia ke tiket, chat, atau log.

## 1. Konfigurasi produksi

1. Siapkan server Linux, Docker Engine, dan Docker Compose plugin.
2. Ambil kode/image yang telah ditinjau ke direktori deployment.
3. Buat `.env` dari `.env.docker.example`. Isi nilai nyata secara aman:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain>`, `APP_KEY` yang tetap dan rahasia.
   - `DB_PASSWORD` dan `DB_ROOT_PASSWORD` yang kuat, unik.
   - `CORS_ALLOWED_ORIGINS=https://<origin-frontend>` tanpa wildcard.
   - `TRUSTED_PROXIES` hanya berisi IP/CIDR reverse proxy yang benar-benar dipercaya. Kosongkan jika tidak ada proxy tepercaya.
   - `QUEUE_CONNECTION=database`.
   - `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, dan `MAIL_FROM_NAME`; gunakan TLS dan alamat pengirim resmi.
   - `WHATSAPP_GATEWAY_URL`, `WHATSAPP_API_TOKEN`; `WHATSAPP_SIMULATION_MODE=false`.
4. Batasi akses `.env`, volume database, volume storage, dan direktori backup.
5. Pastikan frontend menggunakan origin yang sama dengan nilai CORS. Vite lokal memakai port 3000; template `.env.example` mengizinkan `http://localhost:3000`.

Build pemeriksaan frontend (`npm run build`) menghasilkan `dist/` dan tidak memperbarui asset yang dilayani Laravel. Untuk deployment Laravel, jalankan `npm run build:laravel`, lalu tinjau dan deploy perubahan `public/assets/` serta `resources/views/spa.blade.php` bersama-sama. Jangan mengandalkan bundle lama yang sudah ada di repository.

### Storage publik

Dokumen pengajuan disimpan privat. `public/storage` tidak boleh ada dan `storage:link` tidak boleh dijalankan. Entrypoint menghapus hanya symlink `public/storage`; jika path itu direktori biasa, startup berhenti tanpa menghapus atau memindahkannya, dengan instruksi pemeriksaan manual.

Uji manual hanya pada container/direktori disposable, jangan pada data produksi atau `storage/app/public`:

1. Pastikan `public/storage` tidak ada; startup harus lanjut tanpa pesan symlink.
2. Buat symlink `public/storage` ke direktori target disposable; startup harus menghapus symlink saja dan target harus tetap ada.
3. Buat direktori biasa `public/storage` dengan satu file uji; startup harus keluar dengan kode bukan nol dan pesan instruksi yang ditetapkan, tanpa mencetak nama/isi file dan tanpa menghapus direktori atau file.

Jangan gunakan `APP_KEY` sementara yang akan berubah ketika container diganti. Jangan menjalankan production dengan konfigurasi simulasi WhatsApp.

## 2. Deploy pertama kali sampai admin aktif

Sebelum langkah ini, pastikan backup kosong/baru, host dan port tidak berbenturan, serta konfigurasi email/gateway aman. Deployment pertama tidak menggunakan seeder demo.

1. Siapkan `.env` seperti bagian 1. Biarkan `AUTORUN_SEED=false`. Sebaiknya gunakan `AUTORUN_MIGRATIONS=false` lalu jalankan migration secara eksplisit.
2. Build dan jalankan stack:

   ```sh
   docker compose build app
   docker compose up -d
   docker compose ps
   ```

3. Terapkan migration dan pastikan tidak ada yang pending:

   ```sh
   docker compose exec app php artisan migrate --force
   docker compose exec app php artisan migrate:status
   ```

4. Jalankan seeder master **satu kali saja** pada production baru:

   ```sh
   docker compose exec app php artisan db:seed --force
   ```

   Seeder mengisi dusun, checklist awal, syarat dokumen, target dinas placeholder, dan settings. Seeder demo hanya dijalankan untuk `local`/`testing`. Jangan jalankan ulang seeder production setelah data master diubah.

5. Isi data master dan setting surat sebelum digunakan: dinas dan email yang sudah dikonfirmasi; checklist; dokumen; `letter.number_format`, `letter.header_name`, `letter.signatory_name`, dan `letter.signatory_title`. Nilai awal beberapa setting adalah placeholder.
6. Buat undangan admin pertama dengan masa berlaku terbatas:

   ```sh
   docker compose exec app php artisan app:issue-staff-invitation admin --expires-in-hours=24
   ```

   Kode plaintext hanya ditampilkan sekali. Sampaikan melalui saluran aman kepada admin yang ditunjuk. Jangan simpan di log atau dokumentasi. Kode disimpan sebagai hash dalam setting database `admin_registration_code`; tidak ada variabel environment `ADMIN_REGISTRATION_CODE`.
7. Admin pertama mendaftar pada halaman pendaftaran petugas (`POST /api/auth/register-staff`) dengan role `admin`, kode undangan, nama, nomor telepon, dan kata sandi. Bila belum ada admin, akun pertama akan aktif dan menerima token. Periksa `GET /api/auth/admin-registration-status` sebelum bootstrap.
8. Admin yang sudah aktif menerbitkan kode Kasun dari panel admin atau perintah:

   ```sh
   docker compose exec app php artisan app:issue-staff-invitation kasun --hamlet-id=<ID_DUSUN> --expires-in-hours=24
   ```

   Pendaftaran petugas berikutnya berstatus `inactive`; admin harus mengaktifkannya dari pengelolaan akun.
9. Verifikasi HTTPS, `/up`, login, worker, SMTP, dan gateway WhatsApp dengan nomor/tujuan uji yang disetujui. Jangan kirim pesan uji ke warga tanpa persetujuan operasional.

## 3. Email, OTP, dan model percobaan ulang

### OTP dan WhatsApp

OTP serta notifikasi status dikirim **sinkron** pada request web melalui `WhatsAppNotificationService` (batas koneksi 5 detik dan timeout 20 detik). OTP tidak dikirim melalui Laravel queue. Status `QUEUED` dapat berarti mode simulasi/non-production, bukan job yang menunggu worker. Production menolak mode simulasi.

### Email dinas

Email menggunakan queue database dan worker Supervisor bernama `queue-worker`:

```text
php /var/www/html/artisan queue:work --sleep=3 --tries=3 --max-time=3600
```

Namun `SendForwardingEmail` memiliki `$tries = 1`, sehingga satu job email memiliki satu attempt meski worker disetel `--tries=3`. Job tidak menetapkan `$timeout`; command Laravel tanpa opsi `--timeout` memakai default 60 detik.

- Forwarding awal menetapkan `email_attempts=1`.
- Maksimum adalah 3 attempt total; petugas dapat meminta resend paling banyak dua kali melalui `POST /api/desa/applications/{id}/forwardings/{forwarding}/resend-email`.
- Error kirim SMTP ditangkap di job, `email_status` menjadi `FAILED`, error dicatat, dan job dianggap selesai oleh queue. Kasus ini biasanya **tidak** muncul di `failed_jobs`.
- Jika exception yang tidak tertangani menggagalkan job, callback `failed()` juga mengubah status `PENDING` menjadi `FAILED`; job akan tercatat di `failed_jobs`.
- Jangan mengandalkan `queue:retry` sebagai tombol kirim ulang email: job lama memeriksa `email_status === PENDING`, sedangkan status gagal sudah `FAILED`. Gunakan endpoint resend agar status dan penghitung percobaan diperbarui dan job baru dibuat.
- Kegagalan email tidak membatalkan penerusan; `application_status` tetap `FORWARDED`.

## 4. Pemeriksaan, restart, dan job gagal

Di container aplikasi:

```sh
docker compose exec app supervisorctl status queue-worker
docker compose exec app supervisorctl restart queue-worker
docker compose exec app php artisan queue:failed
```

Worker normal menunjukkan `queue-worker RUNNING`. Log proses dapat dilihat dengan `docker compose logs app`; jangan menyalin payload atau data pribadi ke tiket. Untuk kegagalan SMTP biasa, periksa `email_status`/`email_error` pada riwayat forwarding lalu gunakan aksi resend bila jumlah attempt masih di bawah tiga. `queue:retry <id>` hanya untuk diagnosis job gagal yang memang dapat dijalankan ulang, bukan pengganti endpoint resend.

Lokal, jalankan worker pada terminal ketiga:

```sh
php artisan queue:work --sleep=3 --tries=3
```

## 5. Backup database dan storage privat

Jadwalkan backup harian, enkripsi sebelum dipindahkan, batasi akses operator, dan uji pemulihan secara berkala. Tidak ada kebijakan retensi yang diputuskan di aplikasi; tetapkan durasi backup bersama pemilik data.

Contoh streaming backup database MySQL ke file:

```sh
mkdir -p backups
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --single-transaction -u "$MYSQL_USER" "$MYSQL_DATABASE"' \
  | gzip > "backups/sapa-db-$(date +%F).sql.gz"
```

Contoh backup berkas privat:

```sh
docker compose exec -T app sh -c 'tar -czf - -C /var/www/html/storage/app private' \
  > "backups/sapa-private-$(date +%F).tar.gz"
```

Kedua arsip memuat data sensitif. Simpan terenkripsi di lokasi terpisah dari host aplikasi. Sebelum migration destruktif Langkah 18, buat backup konsisten database dan `storage/app/private`, verifikasi ukuran/checksum, dan uji restore ke lingkungan terisolasi. Jangan pernah memakai `migrate:fresh` pada database nyata.

## 6. Penyimpanan file dan symlink

Docker entrypoint saat ini menjalankan `php artisan storage:link --force`; symlink `public/storage` mengarah ke storage publik Laravel, bukan disk dokumen privat. Berkas pengajuan/PDF harus tetap berada di `storage/app/private` dan hanya diakses lewat endpoint terotorisasi. Audit isi storage publik sebelum go-live; jangan menaruh salinan dokumen pribadi di sana.

## 7. Health check dan troubleshooting

```sh
docker compose ps
docker compose exec app curl -f http://localhost/up
docker compose exec app php artisan migrate:status
docker compose exec app supervisorctl status
```

`/up` harus mengembalikan HTTP 200. Jika worker tidak `RUNNING`, cek `docker compose logs app`, koneksi database, tabel queue, dan konfigurasi Supervisor sebelum restart. Jangan menghapus volume untuk mengatasi masalah.

## 8. CI/CD yang ada

Workflow `.github/workflows/deploy.yml` membangun frontend, menjalankan migration SQLite, membangun/mendorong image pada push `main`, lalu memperbarui VPS dan menjalankan migration/cache/health check. Workflow saat ini **tidak menjalankan `php artisan test`**; jalankan tes secara terpisah sebelum rilis.
