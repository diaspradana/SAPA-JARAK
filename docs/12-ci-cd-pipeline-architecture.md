# 12. CI/CD yang Tersedia

Sumber pipeline: `.github/workflows/deploy.yml`.

## Pemicu dan tahapan

1. Push ke `main` atau `Alfino-dev`, serta pull request ke `main`.
2. `test-frontend`: Node.js 20, `npm ci`, `npm run build`.
3. `test-backend`: PHP 8.4, Composer install, lalu `php artisan migrate --force` menggunakan SQLite in-memory.
4. Push ke `main`: build Docker image aplikasi dan push ke GHCR menggunakan tag `latest` dan commit SHA.
5. Push ke `main`: SSH ke VPS, pull image, jalankan `docker compose up -d app`, migration, bersihkan/cache Laravel, dan cek `/up`.

## Batasan yang terverifikasi

- Job backend saat ini menjalankan migration, bukan `php artisan test`.
- Deploy otomatis tidak menjalankan seeder; data master production dijalankan satu kali secara terpisah.
- Tidak ada service AI/ML di Compose atau workflow aktif.
- Rollback aplikasi/database tidak dilakukan otomatis oleh workflow. Backup dan prosedur pemulihan harus tersedia sebelum migration.

## Pemeriksaan sebelum rilis

- Pastikan secret GitHub untuk SSH/registry tersedia dan tidak dicetak ke log.
- Pastikan `.env` produksi berada di server dan tidak diganti saat image diperbarui.
- Verifikasi migration, status worker, SMTP, gateway, `/up`, serta HTTPS setelah deploy.
- Jalankan `php artisan test` sebagai pemeriksaan terpisah sampai workflow CI diperbarui.
