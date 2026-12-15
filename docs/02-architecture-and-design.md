# 02. Arsitektur Aplikasi

## Komponen

```text
Browser React/Vite
  └── src/api/apiClient.js (base URL, Bearer token, JSON/FormData, Blob)
        └── Laravel API (/api)
              ├── Request validation dan role middleware
              ├── Controller/resource
              ├── Service domain, database MySQL
              ├── storage privat untuk dokumen dan PDF
              ├── gateway WhatsApp sinkron
              └── database queue → Supervisor queue-worker → email dinas
```

Frontend memakai halaman pada `src/views`, komponen bersama pada `src/components`, serta `apiClient.js` untuk request API.

## Keamanan request

- Endpoint publik dibatasi rate limiter; endpoint petugas memakai Sanctum dan role.
- Kasun dibatasi berdasarkan dusun pada query/policy.
- Request yang memuat berkas menggunakan multipart; endpoint JSON mengirim objek JSON agar boolean tetap boolean.
- Dokumen dan PDF diunduh melalui endpoint terotorisasi. UI membuat URL Blob sementara dan mencabutnya setelah tidak dipakai.
- Resource publik adalah whitelist, bukan serialisasi model database.

## Penyimpanan browser

- Token login: `sessionStorage` melalui `apiClient.js`.
- Preferensi tema dan mode hemat data: `localStorage`.
- State pengajuan/detail halaman disimpan sementara di komponen; daftar global hanya ringkasan tiket/status/jenis/tanggal.
- Context autentikasi menyimpan metadata akun minimum (`id`, nama, email, role, status verifikasi telepon, dan dusun), bukan NIK/KK/alamat/telepon penerima atau berkas.

## Antrean

`QUEUE_CONNECTION=database`; container menjalankan Supervisor dengan program `queue-worker`. Queue digunakan untuk email penerusan, bukan untuk OTP WhatsApp atau notifikasi WhatsApp. Rincian retry, timeout, inspeksi, dan restart terdapat di [panduan deployment](./07-setup-and-deployment-guide.md).

## Eksternal

- WhatsApp: request gateway dilakukan sinkron dan hasilnya disimpan sebagai notification.
- Email: job `SendForwardingEmail` mengirim PDF paket dan lampiran PDF asli.
- PDF: DomPDF membuat pratinjau sementara atau final yang disimpan pada disk privat.
