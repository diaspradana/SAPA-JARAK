# 13. Pengujian Otomatis

Tes backend memakai PHPUnit/Laravel; lingkungan tes dapat menggunakan SQLite in-memory. Tes membuktikan kontrak API dan alur, bukan pengiriman nyata ke gateway WhatsApp atau SMTP.

## Kelompok tes penting

| Tujuan | Bukti tes |
|---|---|
| Form publik, dokumen alternatif, on-behalf, OTP, rate limit, whitelist tracking | `tests/Feature/PublicApplicationApiTest.php` |
| Antrean Kasun, otorisasi dusun, validasi survei, pelengkapan, koordinat | `tests/Feature/KasunSurveyApiTest.php` |
| Dashboard, verifikasi, rekap, dan CRUD data master | `tests/Feature/DesaWorkflowApiTest.php` |
| PDF pratinjau/final, email fake, manual, resend, penerusan ulang, status dinas | `tests/Feature/ApplicationForwardingApiTest.php` |
| Dokumen privat, autentikasi, pembatasan dusun | `tests/Feature/DocumentDownloadTest.php` |
| Alur RTLH/Disabilitas dan cabang dari awal sampai tracking | `tests/Feature/ApplicationEndToEndWorkflowTest.php` |
| Token, proxy, rate limit, header keamanan | `tests/Feature/SecurityHardeningTest.php` |

## Menjalankan

```sh
php artisan test
npm run build
```

Contoh satu file:

```sh
php artisan test --filter=ApplicationEndToEndWorkflowTest
```

Jangan gunakan `migrate:fresh` pada database selain database test yang telah dipastikan terisolasi. Workflow GitHub Actions saat ini belum menjalankan PHPUnit; lihat [CI/CD](./12-ci-cd-pipeline-architecture.md).

Hasil terakhir yang dilaporkan setelah Langkah 16: 178 passed, 1 skipped, 1.773 assertions. Ulangi test suite sebelum rilis dan jadikan hasil terbaru sebagai bukti rilis.
