# 05. Referensi RESTful API (API Reference)

Dokumentasi ini merinci seluruh endpoint antarmuka pemrograman aplikasi (RESTful API) yang disediakan oleh backend Laravel SAPA-JARAK pada berkas [`routes/api.php`](file:///home/ascension/Projects/SAPA-JARAK/routes/api.php).

---

## 1. Informasi Umum & Header Permintaan

- **Base URL**: `http://localhost:8000/api` (Lingkungan Lokal) atau `https://sapa-jarak.desa.id/api` (Lingkungan Produksi)
- **Header Standar**:
  ```http
  Accept: application/json
  Content-Type: application/json
  ```
- **Format Respon Standar**:
  ```json
  {
    "success": true,
    "message": "Deskripsi pesan status operasi.",
    "data": {}
  }
  ```

---

## 2. Modul Publik & Warga (`/api/public/*`)

### 2.1 Mengambil Daftar Dusun Resmi
Mendapatkan daftar dusun aktif beserta pilihan RT dan RW yang sudah tercatat pada data warga/penerima di dusun tersebut. Nilai RT/RW digunakan bersama oleh formulir registrasi, profil warga, dan formulir pengajuan.

- **Method**: `GET`
- **Endpoint**: `/api/public/hamlets`
- **Autentikasi**: Tidak diperlukan (Publik)
- **Contoh Permintaan cURL**:
  ```bash
  curl -X GET "http://localhost:8000/api/public/hamlets" -H "Accept: application/json"
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 1,
        "name": "Dusun Jarak Lor",
        "code": "JL",
        "head_name": "Putro Dwi S.",
        "head_phone": "081234567801",
        "status": "active",
        "rt_values": ["01"],
        "rw_values": ["01"]
      }
    ]
  }
  ```
`rt_values` dan `rw_values` adalah nilai unik yang tersedia di database untuk dusun tersebut. Jika nilainya belum ada, dusun itu belum dapat dipilih untuk registrasi atau pengajuan. Server juga memvalidasi bahwa pilihan RT/RW cocok dengan `hamlet_id`.

---

### 2.2 Meminta Kode OTP WhatsApp
Menghasilkan kode verifikasi 6 digit yang dikirimkan ke nomor WhatsApp pelapor sebelum mengirimkan formulir bantuan.

- **Method**: `POST`
- **Endpoint**: `/api/public/otp/request`
- **Autentikasi**: Tidak diperlukan
- **Body Permintaan (JSON)**:
  ```json
  {
    "phone": "081234567890",
    "name": "Suryanto"
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "simulated": false,
    "message": "Permintaan pengiriman OTP untuk 081234567890 telah diterima gateway WhatsApp."
  }
  ```
- **Mode Simulasi Lokal (200 OK)**: `simulated` bernilai `true` dan respons menyertakan `simulation_otp`. Kode hanya berlaku untuk simulasi lokal/testing; pesan tidak dikirim ke WhatsApp.
- **Gateway Gagal (502 Bad Gateway)**:
  ```json
  {
    "success": false,
    "message": "Gateway WhatsApp gagal menerima kode. Periksa konfigurasi dan nomor tujuan, lalu coba lagi."
  }
  ```
- **Respon Validasi Gagal (422 Unprocessable Content)**:
  ```json
  {
    "message": "The phone field is required.",
    "errors": {
      "phone": ["The phone field must be at least 9 characters."]
    }
  }
  ```

---

### 2.3 Mengirimkan Formulir Pengajuan Bantuan Sosial
Mendaftarkan permohonan baru, memvalidasi kode OTP, membuat data penerima, menerbitkan nomor tiket unik, dan merekam audit log.

- **Method**: `POST`
- **Endpoint**: `/api/public/applications`
- **Autentikasi**: Tidak diperlukan
- **Body Permintaan (JSON)**:
  ```json
  {
    "beneficiary_name": "Suryanto",
    "nik": "3506121405780001",
    "kk_number": "3506120101150002",
    "beneficiary_phone": "081234567890",
    "hamlet_id": 1,
    "rt": "01",
    "rw": "01",
    "address": "RT 01 / RW 01, Dusun Jarak Lor, Desa Jarak",
    "is_unregistered": false,
    "assistance_type": "RTLH",
    "reporter_name": "Suryanto",
    "reporter_phone": "081234567890",
    "reporter_relationship": "Diri Sendiri",
    "description": "Dinding anyaman bambu rapuh, lantai tanah basah, dan atap bocor parah.",
    "assistance_details": {
      "damaged_components": ["atap", "dinding", "lantai"],
      "damage_location": "Atap ruang dapur dan dinding kamar belakang"
    },
    "otp": "481923"
  }
  ```
Untuk jenis `RTLH`, kirim `damaged_components` (minimal satu dari `atap`, `dinding`, `lantai`, `sanitasi`). Untuk `DISABILITAS`, `assistance_details` harus berisi `disability_type`, `requested_device`, dan `functional_impact`; detail yang tidak sesuai jenis bantuan tidak disimpan.
`hamlet_id`, `rt`, dan `rw` wajib dipilih dari nilai yang dikembalikan oleh `/api/public/hamlets`.
- **Respon Sukses (201 Created)**:
  ```json
  {
    "success": true,
    "message": "Pengajuan bantuan sosial berhasil dibuat.",
    "data": {
      "ticket_number": "#JRK-KLS-2026-004",
      "status": "SUBMITTED",
      "submitted_at": "2026-09-25T13:10:00.000000Z"
    }
  }
  ```
- **Respon OTP Tidak Valid (422 Unprocessable Content)**:
  ```json
  {
    "success": false,
    "message": "Kode OTP tidak valid atau telah kedaluwarsa."
  }
  ```

---

### 2.4 Melacak Detail Tiket Pengajuan
Mengambil rincian tahapan proses, verifikasi survei, alokasi dana, progres pengerjaan, dan audit log berdasarkan nomor tiket.

- **Method**: `GET`
- **Endpoint**: `/api/public/applications/track/{ticket}`
- **Parameter URL**: `ticket` (contoh: `#JRK-KLS-2026-001` atau `JRK-KLS-2026-001`)
- **Autentikasi**: Tidak diperlukan
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "id": 1,
      "ticket_number": "#JRK-KLS-2026-001",
      "assistance_type": "RTLH",
      "status": "COMPLETED",
      "submitted_at": "2026-01-10T08:30:00.000000Z",
      "beneficiary": {
        "id": 1,
        "name": "Bpk. Suryanto",
        "masked_name": "Bpk. S*****",
        "rt": "03",
        "rw": "01",
        "address": "RT 03 / RW 01, Dusun Kalasan"
      },
      "hamlet": {
        "id": 1,
        "name": "Kalasan",
        "code": "KLS"
      },
      "latest_verification": {
        "calculated_score": 92,
        "recommendation": "LAYAK",
        "latitude": -7.904512,
        "longitude": 112.189421,
        "notes": "Struktur rumah sangat rawan roboh. Prioritas penanganan."
      },
      "funding": {
        "source": "APBDES_DANA_DESA",
        "allocated_budget": 15000000,
        "status": "ALLOCATED"
      },
      "procurement": {
        "progress_percentage": 100,
        "total_rab": 15000000
      },
      "handover": {
        "bast_number": "BAST/RTLH/KLS/2026/001",
        "handover_date": "2026-02-20"
      }
    }
  }
  ```
- **Respon Tiket Tidak Ditemukan (404 Not Found)**:
  ```json
  {
    "success": false,
    "message": "Pengajuan dengan nomor tiket #JRK-KLS-999-999 tidak ditemukan dalam sistem."
  }
  ```

---

### 2.5 Mengunduh Bukti Tanda Terima Pendaftaran (Format PDF)
Menghasilkan dan mengunduh berkas fisik PDF resmi (ukuran A4 potret) bukti tanda terima registrasi tiket warga, lengkap dengan kode QR verifikasi status, rincian data pemohon, serta klausul persetujuan pemrosesan data (UU No. 27/2022).

- **Method**: `GET`
- **Endpoint**: `/api/public/applications/{ticket}/pdf`
- **Parameter URL**: `ticket` (contoh: `#JRK-KLS-2026-001` atau `JRK-KLS-2026-001`)
- **Autentikasi**: Tidak diperlukan (Publik)
- **Header Respon Sukses (200 OK)**:
  ```http
  Content-Type: application/pdf
  Content-Disposition: attachment; filename=Tanda_Terima_JRK-KLS-2026-001.pdf
  ```
- **Respon Tiket Tidak Ditemukan (404 Not Found)**:
  ```json
  {
    "success": false,
    "message": "Pengajuan dengan nomor tiket JRK-KLS-999-999 tidak ditemukan."
  }
  ```
- **Contoh Permintaan cURL**:
  ```bash
  curl -X GET "http://localhost:8000/api/public/applications/JRK-KLS-2026-001/pdf" -o "Tanda_Terima.pdf"
  ```

---

### 2.6 Mengambil Metrik Agregat Transparansi Publik
Mendapatkan statistik ringkas untuk kartu KPI dashboard publik.

- **Method**: `GET`
- **Endpoint**: `/api/public/transparency/metrics`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "total_applications": 14,
      "total_completed": 8,
      "total_rtlh": 9,
      "total_disability": 5,
      "total_allocated_budget": 142500000,
      "total_realized_budget": 128000000,
      "completion_rate": 57.1
    }
  }
  ```

---

### 2.7 Mengambil Buku Register Transparansi Terbuka (Open Ledger)
Mendapatkan daftar penerima manfaat yang telah disetujui atau selesai dengan identitas teranomisasi (*privacy masking*).

- **Method**: `GET`
- **Endpoint**: `/api/public/transparency/ledger`
- **Query Parameter (Opsional)**:
  - `hamlet_id`: ID Dusun (integer)
  - `assistance_type`: `RTLH` atau `DISABILITAS`
  - `search`: Kata kunci pencarian nomor tiket
  - `per_page`: Jumlah baris per halaman (default 15)
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 1,
        "ticket_number": "#JRK-KLS-2026-001",
        "masked_beneficiary": "Bpk. S*****",
        "hamlet_name": "Kalasan",
        "rt": "03",
        "assistance_type": "RTLH",
        "status": "COMPLETED",
        "funding_source": "APBDES_DANA_DESA",
        "allocated_budget": 15000000,
        "realized_budget": 15000000,
        "progress": 100,
        "completed_at": "20 Feb 2026"
      }
    ],
    "pagination": {
      "current_page": 1,
      "last_page": 1,
      "total": 1
    }
  }
  ```

---

### 2.8 Mengunduh Rekapitulasi Terbuka Transparansi Publik (Format CSV / Excel)
Menghasilkan dan mengunduh berkas rekapitulasi data transparansi publik bantuan sosial dalam format CSV atau Excel (.xls). Seluruh identitas warga disensor sesuai kepatuhan privasi UU No. 27/2022 (*masked name*).

- **Method**: `GET`
- **Endpoint**: `/api/public/transparency/export`
- **Query Parameter (Opsional)**:
  - `format`: `csv` (default) atau `excel` / `xls`
  - `delimiter`: `,` (default) atau `;` (untuk Excel locale Indonesia)
  - `hamlet_id`: Filter ID dusun
  - `assistance_type`: `RTLH` atau `DISABILITAS`
  - `search`: Kata kunci pencarian nomor tiket
- **Autentikasi**: Tidak diperlukan (Publik)
- **Header Respon Sukses (CSV)**:
  ```http
  Content-Type: text/csv; charset=UTF-8
  Content-Disposition: attachment; filename="Transparansi_Bansos_Desa_Jarak_YYYYMMDD_HHmmss.csv"
  ```
- **Header Respon Sukses (Excel)**:
  ```http
  Content-Type: application/vnd.ms-excel; charset=UTF-8
  Content-Disposition: attachment; filename="Transparansi_Bansos_Desa_Jarak_YYYYMMDD_HHmmss.xls"
  ```
- **Contoh Permintaan cURL**:
  ```bash
  # Unduh format CSV (RFC 4180 dengan UTF-8 BOM)
  curl -X GET "http://localhost:8000/api/public/transparency/export?format=csv" -o "Transparansi_Publik.csv"

  # Unduh format Excel (SpreadsheetML bergaya resmi)
  curl -X GET "http://localhost:8000/api/public/transparency/export?format=excel" -o "Transparansi_Publik.xls"
  ```

---

## 3. Modul Kepala Dusun (`/api/kasun/*`)

### 3.1 Mengambil Antrean Survei Wilayah Kasun
Mendapatkan daftar pengajuan yang perlu disurvei oleh Kepala Dusun setempat.

- **Method**: `GET`
- **Endpoint**: `/api/kasun/queue`
- **Query Parameter**:
  - `hamlet_id`: Filter ID dusun (otomatis terisi jika login sebagai kasun)
  - `status`: Filter status tiket (misal `WAITING_KASUN_VERIFICATION`)
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 2,
        "ticket_number": "#JRK-SGI-2026-002",
        "assistance_type": "DISABILITAS",
        "status": "WAITING_KASUN_VERIFICATION",
        "beneficiary": {
          "name": "Ibu Rumini",
          "rt": "04",
          "rw": "02"
        },
        "hamlet": {
          "name": "Sagi"
        }
      }
    ],
    "counts": {
      "total": 5,
      "waiting_survey": 2,
      "forwarded": 2,
      "returned": 1
    }
  }
  ```

---

### 3.2 Mengirimkan Hasil Survei Lapangan & Scoring Kelayakan
Menyimpan penilaian faktual, koordinat GPS, menghitung skor otomatis, dan menetapkan rekomendasi.

- **Method**: `POST`
- **Endpoint**: `/api/kasun/applications/{id}/survey`
- **Parameter URL**: `id` (ID aplikasi integer)
- **Body Permintaan (JSON)**:
  ```json
  {
    "latitude": -7.908512,
    "longitude": 112.193245,
    "recommendation": "LAYAK",
    "notes": "Kondisi rumah sangat memprihatinkan, atap rawan ambruk saat hujan lebat.",
    "signature_svg": "<svg>...</svg>",
    "parameters": {
      "dinding_rusak": true,
      "lantai_tanah": true,
      "atap_bocor": true,
      "tidak_ada_mck": true
    }
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Hasil verifikasi survei lapangan berhasil disimpan dan disinkronkan.",
    "data": {
      "verification_id": 5,
      "score": 100,
      "status": "FORWARDED_TO_VILLAGE"
    }
  }
  ```

---

### 3.3 Rekomendasi Kecerdasan Buatan (AI Decision Support)
Mengambil probabilitas dan rekomendasi kelayakan bantuan secara real-time dari microservice machine learning FastAPI berbasis Random Forest Classifier.

- **Method**: `POST`
- **Endpoint**: `/api/kasun/ai-recommendation`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Hak Akses Peran**: `kasun`, `admin`
- **Body Permintaan (JSON)**:
  ```json
  {
    "tanggungan_keluarga": 3,
    "usia_kepala_keluarga": 54,
    "ada_disabilitas_lansia": 0,
    "desil_dtks": 1,
    "daya_listrik_va": 450,
    "pendapatan_bulanan": 650000,
    "kondisi_dinding": "gedek",
    "kondisi_lantai": "tanah",
    "kondisi_atap": "rapuh_bocor",
    "sanitasi_mck": "tidak_ada",
    "status_tanah": "milik_sendiri"
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "recommendation": "LAYAK",
      "probability": 0.89,
      "confidence": "HIGH"
    }
  }
  ```

---

### 3.4 Mengunduh Rekapitulasi Antrean Survei Kasun (Format CSV / Excel)
Mengunduh berkas antrean dan hasil verifikasi survei lapangan warga binaan Kepala Dusun. Data otomatis terisolasi pada wilayah kerja dusun masing-masing demi menjaga integritas batas wilayah administratif.

- **Method**: `GET`
- **Endpoint**: `/api/kasun/reports/export`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Hak Akses Peran**: `kasun`, `admin`
- **Query Parameter (Opsional)**:
  - `format`: `csv` (default) atau `excel` / `xls`
  - `delimiter`: `,` (default) atau `;`
  - `status`: Filter status pengajuan (misal `WAITING_KASUN_VERIFICATION`, `SUBMITTED`, dll.)
  - `hamlet_id`: Filter dusun (hanya berlaku jika login sebagai admin desa)
- **Header Respon Sukses (CSV)**:
  ```http
  Content-Type: text/csv; charset=UTF-8
  Content-Disposition: attachment; filename="Antrean_Survei_Kasun_Dusun_Kalasan_YYYYMMDD_HHmmss.csv"
  ```
- **Contoh Permintaan cURL**:
  ```bash
  curl -X GET "http://localhost:8000/api/kasun/reports/export?format=excel" \
    -H "Authorization: Bearer <access_token>" \
    -o "Antrean_Kasun_Kalasan.xls"
  ```

---

## 4. Modul Pemerintah Desa (`/api/desa/*`)

### 4.1 Mengambil Ringkasan Dashboard Tata Kelola Desa
Menampilkan rekapitulasi jumlah pengajuan di setiap tahapan pengerjaan.
Admin Desa menjalankan fungsi administrasi, verifikasi lanjutan, persetujuan bantuan, pengadaan, dan serah terima. Peran lama Kades, Kasi Kesra, dan Sekdes digabung menjadi satu role `admin`; akun yang sudah ada tetap tersimpan dengan nama masing-masing. Akses endpoint memerlukan autentikasi Admin Desa.

- **Method**: `GET`
- **Endpoint**: `/api/desa/dashboard`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": [...],
    "counts": {
      "total": 14,
      "need_validation": 3,
      "in_procurement": 2,
      "ready_handover": 1,
      "completed": 8
    }
  }
  ```

---

### 4.2 Validasi Musdes & Penetapan Sumber Pendanaan
Mencatat hasil keputusan musyawarah desa, mengalokasikan pagu anggaran dan rekening pendanaan.

- **Method**: `POST`
- **Endpoint**: `/api/desa/applications/{id}/validate`
- **Parameter URL**: `id`
- **Body Permintaan (JSON)**:
  ```json
  {
    "decision": "APPROVED",
    "source": "APBDes / Dana Desa Jarak",
    "allocated_budget": 15000000,
    "account_code": "02.01.05 Sub-Bidang RTLH",
    "notes": "Disetujui dalam Musdes anggaran tahun 2026."
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Keputusan validasi dan pendanaan berhasil dicatat.",
    "status": "APPROVED"
  }
  ```

---

### 4.3 Memperbarui Rencana Anggaran Biaya (RAB) & Progres Pengerjaan
Menyimpan rincian material belanja dan memutakhirkan persentase pengerjaan fisik di lapangan.

- **Method**: `POST`
- **Endpoint**: `/api/desa/applications/{id}/procurement`
- **Parameter URL**: `id`
- **Body Permintaan (JSON)**:
  ```json
  {
    "progress_percentage": 50,
    "contractor_or_vendor": "Swakelola Mandiri Dusun Kalasan",
    "field_notes": "Struktur bata dan cor kolom telah selesai 50%.",
    "rab_items": [
      { "item": "Semen Portland (50kg)", "qty": 25, "unit": "sak", "price": 68000, "total": 1700000 },
      { "item": "Pasir Pasang / Cor", "qty": 3, "unit": "m³", "price": 280000, "total": 840000 }
    ]
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Data RAB dan progres pengadaan berhasil disimpan.",
    "data": {
      "progress_percentage": 50,
      "total_rab": 2540000
    },
    "status": "PROCUREMENT_IN_PROGRESS"
  }
  ```

---

### 4.4 Pengesahan Berita Acara Serah Terima (BAST) & Penyelesaian Tiket
Menerbitkan dokumen BAST, menyimpan tanda tangan digital, dan mempublikasikan data ke open ledger.

- **Method**: `POST`
- **Endpoint**: `/api/desa/applications/{id}/handover`
- **Parameter URL**: `id`
- **Body Permintaan (JSON)**:
  ```json
  {
    "bast_number": "BAST/RTLH/KLS/2026/005",
    "handover_date": "2026-09-25",
    "recipient_name": "Bpk. Suryanto",
    "signature_recipient_svg": "<svg>...</svg>",
    "signature_official_svg": "<svg>...</svg>",
    "notes": "Bantuan rehabilitasi rumah telah selesai 100% dan diserahterimakan dalam keadaan baik."
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Berita Acara Serah Terima (BAST) berhasil diterbitkan dan status bantuan telah SELESAI.",
    "status": "COMPLETED"
  }
  ```

---

### 4.5 Mengambil Dataset Laporan Pertanggungjawaban SPJ
Menghasilkan rekapitulasi data bantuan yang telah tuntas untuk audit pertanggungjawaban APBDes.

- **Method**: `GET`
- **Endpoint**: `/api/desa/reports/spj`
- **Query Parameter (Opsional)**:
  - `hamlet_id`: Filter ID dusun
  - `year`: Filter tahun penyelesaian (contoh: `2026`)
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "summary": {
        "total_records": 8,
        "total_expenditure": 128000000
      },
      "records": [
        {
          "no": 1,
          "ticket_number": "#JRK-KLS-2026-001",
          "beneficiary_name": "Bpk. Suryanto",
          "nik": "3506121405780001",
          "hamlet": "Kalasan",
          "assistance_type": "RTLH",
          "funding_source": "APBDES_DANA_DESA",
          "realized_budget": 15000000,
          "bast_number": "BAST/RTLH/KLS/2026/001"
        }
      ]
    }
  }
  ```

---

### 4.6 Mengunduh Dokumen Berita Acara Serah Terima (BAST Format PDF)
Menghasilkan dan mengunduh berkas fisik PDF resmi (ukuran A4 potret) Berita Acara Serah Terima (BAST) untuk pengajuan yang telah diserahterimakan, lengkap dengan identitas penerima manfaat, rincian anggaran APBDes, serta kolom tanda tangan para pihak (Penerima Manfaat, Kasun, Kasi Kesra, dan Kepala Desa).

- **Method**: `GET`
- **Endpoint**: `/api/desa/applications/{id}/bast/pdf`
- **Parameter URL**: `id` (ID permohonan / application)
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Hak Akses Peran**: `admin`
- **Header Respon Sukses (200 OK)**:
  ```http
  Content-Type: application/pdf
  Content-Disposition: attachment; filename=BAST_JRK-KLS-2026-001.pdf
  ```
- **Respon Belum BAST (422 Unprocessable Content)**:
  ```json
  {
    "success": false,
    "message": "Dokumen BAST belum diterbitkan untuk pengajuan ini."
  }
  ```
- **Contoh Permintaan cURL**:
  ```bash
  curl -X GET "http://localhost:8000/api/desa/applications/1/bast/pdf" \
    -H "Authorization: Bearer <access_token>" \
    -o "BAST_Dokumen.pdf"
  ```

---

### 4.7 Mengunduh Laporan Realisasi Anggaran SPJ (Format PDF Lanskap)
Menghasilkan dokumen laporan resmi Laporan Pertanggungjawaban Realisasi Anggaran Bantuan Sosial APBDes (ukuran A4 lanskap) yang memuat tabel rekapitulasi realisasi belanja per dusun, sisa pagu, persentase serapan, dan kolom pengesahan Kepala Desa & Tim Pelaksana Kegiatan (TPK).

- **Method**: `GET`
- **Endpoint**: `/api/desa/reports/spj/pdf`
- **Query Parameter (Opsional)**:
  - `hamlet_id`: Filter ID dusun
  - `year`: Filter tahun realisasi anggaran (default tahun berjalan)
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Hak Akses Peran**: `admin`
- **Header Respon Sukses (200 OK)**:
  ```http
  Content-Type: application/pdf
  Content-Disposition: attachment; filename=Laporan_SPJ_Bansos_Desa_Jarak_2026.pdf
  ```
- **Contoh Permintaan cURL**:
  ```bash
  curl -X GET "http://localhost:8000/api/desa/reports/spj/pdf?year=2026" \
    -H "Authorization: Bearer <access_token>" \
    -o "Laporan_SPJ_2026.pdf"
  ```

---

### 4.8 Mengunduh Laporan SPJ Realisasi APBDes (Format CSV & Excel SpreadsheetML)
Menghasilkan berkas rekapitulasi realisasi belanja bantuan sosial APBDes berstatus tuntas (`COMPLETED`) dengan alokasi memori streaming O(1) yang aman untuk VPS 1-vCPU. Berkas menyertakan kode rekening, sumber pendanaan, nomor BAST, pagu anggaran, realisasi belanja, sisa pagu, serta baris total kalkulasi resmi.

- **Method**: `GET`
- **Endpoint**:
  - `/api/desa/reports/spj/export` (Bebas memilih parameter `?format=csv|excel`)
  - `/api/desa/reports/spj/excel` (Shortcut unduh langsung format Excel `.xls`)
  - `/api/desa/reports/spj/csv` (Shortcut unduh langsung format CSV `.csv`)
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Hak Akses Peran**: `admin`
- **Query Parameter (Opsional)**:
  - `format`: `csv` (default) atau `excel` / `xls`
  - `year`: Filter tahun realisasi (default tahun berjalan, contoh: `2026`)
  - `hamlet_id`: Filter ID dusun
  - `delimiter`: `,` (default) atau `;` (locale Windows Excel Indonesia)
- **Header Respon Sukses (CSV)**:
  ```http
  Content-Type: text/csv; charset=UTF-8
  Content-Disposition: attachment; filename="Laporan_SPJ_Bansos_Desa_Jarak_2026_YYYYMMDD_HHmmss.csv"
  ```
- **Header Respon Sukses (Excel)**:
  ```http
  Content-Type: application/vnd.ms-excel; charset=UTF-8
  Content-Disposition: attachment; filename="Laporan_SPJ_Bansos_Desa_Jarak_2026_YYYYMMDD_HHmmss.xls"
  ```
- **Contoh Permintaan cURL**:
  ```bash
  # Unduh format Excel SpreadsheetML dengan styling tabel resmi
  curl -X GET "http://localhost:8000/api/desa/reports/spj/excel?year=2026" \
    -H "Authorization: Bearer <access_token>" \
    -o "Laporan_SPJ_2026.xls"

  # Unduh format CSV (dengan delimiter titik-koma Excel Indonesia)
  curl -X GET "http://localhost:8000/api/desa/reports/spj/csv?year=2026&delimiter=;" \
    -H "Authorization: Bearer <access_token>" \
    -o "Laporan_SPJ_2026.csv"
  ```

---

### 4.9 Mengunduh Master Register Penerima Bantuan Sosial Desa (Format CSV & Excel)
Menghasilkan master data seluruh usulan dan penerima bantuan sosial untuk kebutuhan arsip internal aparatur desa. Data disajikan secara lengkap (Nama lengkap, NIK, No. KK, No. HP, status DTKS, skor kelayakan, status pengerjaan, dan alokasi dana).

- **Method**: `GET`
- **Endpoint**: `/api/desa/reports/beneficiaries/export`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Hak Akses Peran**: `admin`
- **Query Parameter (Opsional)**:
  - `format`: `csv` (default) atau `excel` / `xls`
  - `delimiter`: `,` (default) atau `;`
  - `status`: Filter status pengajuan (`SUBMITTED`, `APPROVED`, `COMPLETED`, dll.)
  - `assistance_type`: `RTLH` atau `DISABILITAS`
  - `hamlet_id`: Filter ID dusun
  - `year`: Filter tahun pengajuan
- **Header Respon Sukses (CSV)**:
  ```http
  Content-Type: text/csv; charset=UTF-8
  Content-Disposition: attachment; filename="Rekapitulasi_Penerima_Bansos_Desa_Jarak_YYYYMMDD_HHmmss.csv"
  ```
- **Contoh Permintaan cURL**:
  ```bash
  curl -X GET "http://localhost:8000/api/desa/reports/beneficiaries/export?assistance_type=RTLH&format=excel" \
    -H "Authorization: Bearer <access_token>" \
    -o "Master_Penerima_RTLH.xls"
  ```

---

## 5. Modul Autentikasi & Manajemen Sesi (`/api/auth/*`)

### 5.1 Login Resmi Aparatur Desa (Sanctum Token Issuance)
Melakukan verifikasi kredensial email dan kata sandi aparatur desa, serta menerbitkan token akses pribadi (*Personal Access Token*).

- **Method**: `POST`
- **Endpoint**: `/api/auth/login`
- **Autentikasi**: Tidak diperlukan (Publik)
- **Body Permintaan**:
  ```json
  {
    "email": "kades@jarak-kediri.desa.id",
    "password": "password",
    "device_name": "chrome-desktop"
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Autentikasi berhasil. Selamat datang, Bpk. Drs. H. Supriyadi (Kepala Desa Jarak).",
    "data": {
      "token_type": "Bearer",
      "access_token": "1|o0CRz3OTRcEdK6f8m6beZJuZUNN0RBNnA0kTUjM35c7f4c9d",
      "user": {
        "id": 4,
        "name": "Bpk. Drs. H. Supriyadi (Kepala Desa Jarak)",
        "email": "kades@jarak-kediri.desa.id",
        "role": "admin",
        "hamlet_id": null
      }
    }
  }
  ```
- **Respon Gagal (401 Unauthorized)**:
  ```json
  {
    "success": false,
    "message": "Kombinasi email dan kata sandi tidak cocok.",
    "errors": {
      "email": ["Kredensial yang Anda masukkan salah."]
    }
  }
  ```

### 5.2 Profil Pengguna Aktif
Mengambil data identitas, peran, dan wilayah tugas aparatur yang sedang login.

- **Method**: `GET`
- **Endpoint**: `/api/auth/me`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "id": 4,
      "name": "Bpk. Drs. H. Supriyadi (Kepala Desa Jarak)",
      "email": "kades@jarak-kediri.desa.id",
      "role": "admin",
      "hamlet_id": null,
      "status": "active"
    }
  }
  ```

### 5.3 Mengakhiri Sesi (Logout)
Mencabut (*revoke*) token akses aktif dari database `personal_access_tokens`.

- **Method**: `POST`
- **Endpoint**: `/api/auth/logout`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Sesi autentikasi berhasil diakhiri (logout berhasil)."
  }
  ```

### 5.4 Mengambil Daftar Pengguna Demo
- **Method**: `GET`
- **Endpoint**: `/api/auth/users`
- **Deskripsi**: Mengambil daftar seluruh akun aparatur (Kasun, Kades, Kasi Kesra) untuk demonstrasi.

### 5.5 Demo Role Switcher Interaktif
- **Method**: `POST`
- **Endpoint**: `/api/auth/switch-role`
- **Body Permintaan**: `{"role": "kasun"}`
- **Respon**: Mengembalikan profil akun beserta Bearer token yang sah untuk peran terpilih.

---


## 6. Modul Simulasi Kalkulasi Skor Kelayakan (`/api/scoring/*`)
*(Ditambahkan oleh tim di branch `backend-rz`)*

### 6.1 Simulasi Kalkulasi Skor (Dry-Run Preview)
Melakukan simulasi perhitungan skor kelayakan RTLH atau Disabilitas tanpa menyimpan ke database.

- **Method**: `POST`
- **Endpoint**: `/api/scoring/calculate`
- **Autentikasi**: Publik / Kasun
- **Body Permintaan (RTLH)**:
  ```json
  {
    "assistance_type": "RTLH",
    "parameters": {
      "dinding_rusak": true,
      "lantai_tanah": true,
      "atap_bocor": true,
      "tidak_ada_mck": false
    }
  }
  ```
- **Body Permintaan (DISABILITAS)**:
  ```json
  {
    "assistance_type": "DISABILITAS",
    "parameters": {
      "tingkat_disabilitas": 35,
      "kondisi_ekonomi": 25,
      "rekomendasi_nakes": true
    }
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Simulasi perhitungan skor kelayakan berhasil dihitung.",
    "data": {
      "assistance_type": "RTLH",
      "total_score": 75,
      "urgency": "TINGGI",
      "is_eligible": true,
      "breakdown": {
        "dinding_bambu_gedek": 25,
        "lantai_tanah_rusak": 25,
        "atap_rapuh_bocor": 25,
        "sanitasi_mck": 0
      }
    }
  }
  ```
- **Respon Validasi Gagal (422 Unprocessable Content)**:
  ```json
  {
    "success": false,
    "message": "Validasi kriteria penilaian gagal.",
    "errors": {
      "parameters.lantai_tanah": [
        "Parameter kondisi lantai wajib disertakan untuk bantuan RTLH."
      ]
    }
  }
  ```

### 6.2 Simulasi Kalkulasi untuk Tiket Permohonan Eksisting
- **Method**: `POST`
- **Endpoint**: `/api/scoring/calculate/{id}`
- **Parameter URL**: `id` (ID permohonan / application)
- **Deskripsi**: Menghitung simulasi skor berdasarkan tipe bantuan permohonan yang ada di database.

---

## 7. Modul Pengelolaan Berkas & Media Storage (`/api/documents/*`)

### 7.1 Mengunggah Berkas Fisik & Foto Dokumentasi
Mengunggah berkas fisik multi-part (`image/jpeg`, `image/png`, `image/webp`, `application/pdf`) dengan kompresi gambar otomatis sisi server (*Intervention Image*) dan deteksi/penyamaran wajah otomatis (*FastAPI Haar Cascades*) untuk foto dokumentasi warga.

- **Method**: `POST`
- **Endpoint**: `/api/documents/upload`
- **Content-Type**: `multipart/form-data`
- **Autentikasi**: Publik (dapat menyertakan Bearer Token aparatur untuk mencatat `uploaded_by`)
- **Body Permintaan (Form-Data)**:
  - `file` *(Wajib)*: Berkas fisik (maksimal 10MB; format JPG, PNG, WEBP, PDF)
  - `document_type` *(Opsional)*: `FOTO_KONDISI_AWAL`, `FOTO_SURVEI_KASUN`, `FOTO_PROGRES_50`, `FOTO_SELESAI_100`, `KTP_KK`, `SURAT_KETERANGAN_DOKTER`, `BAST_SCAN`, `KUITANSI_SPJ` (default: `FOTO_KONDISI_AWAL`)
  - `application_id` *(Opsional)*: ID permohonan bantuan (jika dikaitkan langsung)
  - `ticket_number` *(Opsional)*: Nomor tiket permohonan (contoh: `#JRK-KLS-2026-001`)
  - `visibility` *(Opsional)*: `PUBLIC_MASKED` atau `INTERNAL_ONLY` (Catatan: tipe `KTP_KK` dan `SURAT_KETERANGAN_DOKTER` secara mutlak dipaksa menjadi `INTERNAL_ONLY`)
  - `description` *(Opsional)*: Keterangan deskriptif foto atau dokumen
- **Respon Sukses (201 Created)**:
  ```json
  {
    "success": true,
    "message": "Berkas berhasil diunggah dan diproses ke penyimpanan media.",
    "data": {
      "id": 1,
      "application_id": 1,
      "document_type": "FOTO_KONDISI_AWAL",
      "original_filename": "rumah_retak.jpg",
      "file_size": 9792,
      "formatted_size": "9.6 KB",
      "mime_type": "image/jpeg",
      "visibility": "PUBLIC_MASKED",
      "is_image": true,
      "public_url": "http://localhost:8000/storage/documents/2026/public_edd8ed99.jpg",
      "has_blurred_public_copy": true,
      "created_at": "2026-09-28T13:32:54.000000Z"
    }
  }
  ```
- **Respon Validasi Gagal (422 Unprocessable Content)**:
  ```json
  {
    "message": "The file field must be a file of type: jpeg, jpg, png, webp, pdf.",
    "errors": {
      "file": ["The file field must be a file of type: jpeg, jpg, png, webp, pdf."]
    }
  }
  ```

---

### 7.2 Mengambil Daftar Riwayat Dokumen
Melihat daftar berkas dokumen yang tersimpan dalam sistem dengan paginasi dan filter. Pengguna publik tanpa login hanya menerima dokumen berstatus `PUBLIC_MASKED`.

- **Method**: `GET`
- **Endpoint**: `/api/documents`
- **Query Parameter (Opsional)**:
  - `application_id`: Filter berdasarkan ID permohonan
  - `document_type`: Filter tipe dokumen
  - `visibility`: Filter visibilitas (`PUBLIC_MASKED` / `INTERNAL_ONLY`, khusus aparatur login)
  - `per_page`: Jumlah baris per halaman (default 20)
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 1,
        "application_id": 1,
        "document_type": "FOTO_KONDISI_AWAL",
        "original_filename": "rumah_retak.jpg",
        "file_size": 9792,
        "formatted_size": "9.6 KB",
        "mime_type": "image/jpeg",
        "visibility": "PUBLIC_MASKED",
        "public_url": "http://localhost:8000/storage/documents/2026/public_edd8ed99.jpg",
        "uploader": null
      }
    ],
    "pagination": {
      "current_page": 1,
      "per_page": 20,
      "total": 1,
      "last_page": 1
    }
  }
  ```

---

### 7.3 Mengambil Rincian Metadata Berkas
Mengambil informasi lengkap berkas, pengunggah, relasi tiket permohonan, dan status URL publik.

- **Method**: `GET`
- **Endpoint**: `/api/documents/{id}`
- **Parameter URL**: `id` (ID dokumen)
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "id": 1,
      "application_id": 1,
      "document_type": "FOTO_KONDISI_AWAL",
      "original_filename": "rumah_retak.jpg",
      "visibility": "PUBLIC_MASKED",
      "file_size": 9792,
      "formatted_size": "9.6 KB",
      "mime_type": "image/jpeg",
      "public_url": "http://localhost:8000/storage/documents/2026/public_edd8ed99.jpg",
      "application": {
        "id": 1,
        "ticket_number": "#JRK-KLS-2026-001",
        "status": "COMPLETED"
      }
    }
  }
  ```
- **Respon Akses Ditolak untuk Dokumen Internal (401 / 403)**:
  ```json
  {
    "success": false,
    "message": "Dokumen bersifat rahasia/internal. Otentikasi aparatur diperlukan."
  }
  ```

---

### 7.4 Mengunduh atau Streaming Berkas Fisik
Mengambil berkas biner langsung dari penyimpanan server.

- **Method**: `GET`
- **Endpoint**: `/api/documents/{id}/file`
- **Parameter URL**: `id` (ID dokumen)
- **Query Parameter (Opsional)**:
  - `version`: `auto` (default), `public` (salinan tersanitasi), atau `original` (berkas asli internal)
- **Aturan Otorisasi**:
  - Salinan publik (`version=public` atau dokumen `PUBLIC_MASKED`) dapat diakses langsung oleh masyarakat.
  - Berkas asli (`version=original`) atau dokumen `INTERNAL_ONLY` (`KTP_KK`) **wajib menyertakan Bearer Token aparatur desa** (`admin`, `kasun`).
- **Respon Sukses (200 OK)**:
  Stream biner berkas dengan `Content-Type` yang sesuai (`image/jpeg`, `application/pdf`, dll).

---

### 7.5 Menghapus Dokumen & Berkas Fisik
Menghapus rekaman database dan secara permanen membersihkan berkas fisik dari storage internal dan storage publik.

- **Method**: `DELETE`
- **Endpoint**: `/api/documents/{id}`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Hak Akses**: Pemilik unggahan dokumen atau aparatur pengelola desa (`admin`).
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Dokumen #1 beserta berkas fisiknya berhasil dihapus."
  }
  ```

---

## 8. Modul Pengaturan Sistem & Administrasi Desa (`/api/admin/*`)

Modul ini mengimplementasikan fungsi administrasi desa sesuai [PRD Seksi 21](PRD_SAPA-JARAK_Laravel.md) dan pengawasan log audit kepatuhan ([FR-020](04-unimplemented-and-gap-analysis.md)). Seluruh endpoint pada modul ini dilindungi secara ketat oleh middleware `auth:sanctum` dan role `admin`.

---

### 8.1 Ringkasan Sistem & Telemetri Administrasi
Mendapatkan statistik ringkasan pengguna aparatur, dusun, berkas pengajuan, log audit, total penyimpanan berkas, dan konfigurasi profil desa aktif.

- **Method**: `GET`
- **Endpoint**: `/api/admin/overview`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Hak Akses**: `admin`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "users": {
        "total": 9,
        "active": 9,
        "inactive": 0,
        "by_role": {
          "admin": 1,
          "kasun": 5,
          "public": 0
        }
      },
      "hamlets": {
        "total": 5,
        "active": 5
      },
      "applications": {
        "total": 12,
        "submitted": 2,
        "approved": 5,
        "completed": 4,
        "rejected": 1
      },
      "audit_logs": {
        "total": 24,
        "today": 3
      },
      "storage": {
        "total_files": 18,
        "total_bytes": 14589200
      },
      "village_profile": {
        "village.name": "Desa Jarak",
        "village.district": "Kecamatan Plosoklaten",
        "village.regency": "Kabupaten Kediri",
        "village.active_budget_year": 2026,
        "village.head_name": "Bpk. Drs. H. Supriyadi"
      },
      "scoring": {
        "scoring.minimum_passing_score": 50,
        "scoring.rtlh_weights": {
          "dinding": 25,
          "lantai": 25,
          "atap": 25,
          "mck": 25
        }
      }
    }
  }
  ```

---

### 8.2 Manajemen Aparatur Desa (`/api/admin/users`)

#### 8.2.1 Mengambil Daftar Akun Aparatur
- **Method**: `GET`
- **Endpoint**: `/api/admin/users`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Query Parameter (Opsional)**:
  - `role`: Filter peran (`admin`, `kasun`, `public`).
  - `hamlet_id`: Filter ID dusun penugasan.
  - `status`: `active` atau `inactive`.
  - `search`: Pencarian nama, email, atau nomor telepon.
  - `per_page`: Jumlah data per halaman (default 15, maks 100).
  - `all`: `true` untuk mendapatkan seluruh daftar tanpa paginasi (keperluan dropdown).
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 5,
        "name": "Bpk. Agus Santoso (Kasun Kalasan)",
        "email": "kasun.kalasan@jarak-kediri.desa.id",
        "phone": "081234567803",
        "role": "kasun",
        "hamlet_id": 1,
        "status": "active",
        "hamlet": {
          "id": 1,
          "name": "Dusun Kalasan",
          "code": "KLS",
          "head_name": "Bpk. Agus Santoso"
        }
      }
    ],
    "pagination": {
      "current_page": 1,
      "last_page": 1,
      "per_page": 15,
      "total": 9
    }
  }
  ```

#### 8.2.2 Menambah Akun Aparatur Baru
- **Method**: `POST`
- **Endpoint**: `/api/admin/users`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Payload Request**:
  ```json
  {
    "name": "Bpk. Subagyo (Staf Kesra)",
    "email": "staf.kesra@jarak-kediri.desa.id",
    "phone": "081234567099",
    "password": "PasswordAman123!",
    "role": "admin",
    "hamlet_id": null,
    "status": "active"
  }
  ```
- **Respon Sukses (201 Created)**:
  ```json
  {
    "success": true,
    "message": "Akun aparatur desa 'Bpk. Subagyo (Staf Kesra)' (admin) berhasil ditambahkan.",
    "data": {
      "id": 10,
      "name": "Bpk. Subagyo (Staf Kesra)",
      "email": "staf.kesra@jarak-kediri.desa.id",
      "phone": "081234567099",
      "role": "admin",
      "status": "active"
    }
  }
  ```
- *Catatan Kepatuhan*: Sistem secara otomatis mencatat entri `USER_CREATED` pada tabel `audit_logs`.

#### 8.2.3 Mengambil Detail Akun Aparatur
- **Method**: `GET`
- **Endpoint**: `/api/admin/users/{id}`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "id": 5,
      "name": "Bpk. Agus Santoso",
      "email": "kasun.kalasan@jarak-kediri.desa.id",
      "phone": "081234567803",
      "role": "kasun",
      "hamlet_id": 1,
      "status": "active",
      "verifications_count": 8,
      "audit_logs_count": 14
    }
  }
  ```

#### 8.2.4 Memperbarui Akun Aparatur
- **Method**: `PUT`
- **Endpoint**: `/api/admin/users/{id}`
- **Payload Request (Parsial / Penuh)**:
  ```json
  {
    "name": "Bpk. Agus Santoso S.Sos",
    "phone": "081234567899",
    "status": "active"
  }
  ```
- **Respon Sukses (200 OK)**: Mengembalikan profil aparatur terbarui dan mencatat mutasi `USER_UPDATED` ke log audit.

#### 8.2.5 Menghapus Akun Aparatur
- **Method**: `DELETE`
- **Endpoint**: `/api/admin/users/{id}`
- **Aturan Keamanan**: Menolak upaya administrator menghapus akun miliknya sendiri yang sedang login (422 Unprocessable Content).
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Akun aparatur 'Bpk. Subagyo' berhasil dihapus dari sistem."
  }
  ```

---

### 8.3 Manajemen Wilayah Dusun (`/api/admin/hamlets`)

#### 8.3.1 Mengambil Daftar Wilayah Dusun
- **Method**: `GET`
- **Endpoint**: `/api/admin/hamlets`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 1,
        "name": "Dusun Kalasan",
        "code": "KLS",
        "head_name": "Bpk. Agus Santoso",
        "head_phone": "081234567803",
        "status": "active",
        "applications_count": 4,
        "beneficiaries_count": 4,
        "users_count": 1
      }
    ]
  }
  ```

#### 8.3.2 Menambah Wilayah Dusun Baru
- **Method**: `POST`
- **Endpoint**: `/api/admin/hamlets`
- **Payload Request**:
  ```json
  {
    "name": "Dusun Krajan Makmur",
    "code": "KM",
    "head_name": "Bpk. Suyanto",
    "head_phone": "081233889900",
    "status": "active"
  }
  ```
- **Respon Sukses (201 Created)**: Mengembalikan entitas dusun baru dan mencatat `HAMLET_CREATED` ke audit log.

#### 8.3.3 Memperbarui Data Wilayah Dusun
- **Method**: `PUT`
- **Endpoint**: `/api/admin/hamlets/{id}`
- **Payload Request**:
  ```json
  {
    "head_name": "Bpk. Drs. Suyanto",
    "head_phone": "081233889911"
  }
  ```
- **Respon Sukses (200 OK)**: Mengembalikan entitas dusun terbarui.

#### 8.3.4 Menghapus Wilayah Dusun
- **Method**: `DELETE`
- **Endpoint**: `/api/admin/hamlets/{id}`
- **Proteksi Integritas**: Ditolak (422) jika terdapat riwayat berkas pengajuan atau data penerima bansos yang terhubung dengan dusun tersebut.

---

### 8.4 Pengaturan Konfigurasi Sistem & Scoring Dinamis (`/api/admin/settings`)

#### 8.4.1 Mengambil Semua Pengaturan
- **Method**: `GET`
- **Endpoint**: `/api/admin/settings`
- **Query Parameter (Opsional)**: `?group=village` atau `?group=scoring`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "grouped": {
      "village": {
        "village.name": "Desa Jarak",
        "village.district": "Kecamatan Plosoklaten",
        "village.regency": "Kabupaten Kediri",
        "village.office_phone": "(0354) 7482910",
        "village.whatsapp_center": "0812-3456-7890",
        "village.active_budget_year": 2026
      },
      "scoring": {
        "scoring.rtlh_weights": {
          "dinding": 25,
          "lantai": 25,
          "atap": 25,
          "mck": 25
        },
        "scoring.disability_weights": {
          "tingkat_disabilitas": 40,
          "kondisi_ekonomi": 30,
          "rekomendasi_nakes": 30
        },
        "scoring.minimum_passing_score": 50,
        "scoring.high_urgency_threshold": 75
      },
      "notification": {
        "notification.whatsapp_enabled": true,
        "notification.simulation_mode": true
      },
      "transparency": {
        "transparency.privacy_masking_enabled": true,
        "transparency.open_ledger_enabled": true
      }
    }
  }
  ```

#### 8.4.2 Memperbarui Pengaturan (*Batch Update*)
Memperbarui satu atau lebih parameter konfigurasi sekaligus. Scoring engine ([`ScoringService.php`](file:///home/ascension/Projects/SAPA-JARAK/app/Services/ScoringService.php)) langsung menerapkan bobot baru tanpa redeploy aplikasi.

- **Method**: `PUT`
- **Endpoint**: `/api/admin/settings`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Payload Request**:
  ```json
  {
    "settings": {
      "village.office_phone": "(0354) 7482910-PST",
      "scoring.rtlh_weights": {
        "dinding": 30,
        "lantai": 30,
        "atap": 20,
        "mck": 20
      },
      "scoring.minimum_passing_score": 55
    }
  }
  ```
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "message": "Konfigurasi pengaturan administrasi dan scoring berhasil diperbarui.",
    "data": { ... }
  }
  ```
- *Catatan Audit*: Perubahan dicatat ke `audit_logs` dengan aksi `SETTINGS_UPDATED` menyertakan komparasi `old_values` dan `new_values`.

#### 8.4.3 Mengambil Pengaturan Berdasarkan Kunci Tunggal
- **Method**: `GET`
- **Endpoint**: `/api/admin/settings/{key}` (Contoh: `/api/admin/settings/village.active_budget_year`)
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "key": "village.active_budget_year",
    "value": 2026
  }
  ```

#### 8.4.4 Memperbarui Pengaturan Kunci Tunggal
- **Method**: `PUT`
- **Endpoint**: `/api/admin/settings/{key}`
- **Payload Request**:
  ```json
  {
    "value": 2027
  }
  ```
- **Respon Sukses (200 OK)**.

---

### 8.5 Pengawasan Log Jejak Audit Kepatuhan ([FR-020](04-unimplemented-and-gap-analysis.md))

Endpoint pemantauan audit bagi Kepala Desa dan Admin untuk menginspeksi seluruh aktivitas mutasi sistem, otentikasi, perizinan, dan alur bansos.

#### 8.5.1 Mengambil Daftar Log Jejak Audit
- **Method**: `GET`
- **Endpoint**: `/api/admin/audit-logs`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Query Parameter (Opsional)**:
  - `action`: Filter aksi (contoh: `STATUS_CHANGED`, `USER_CREATED`, `SETTINGS_UPDATED`, `DOCUMENT_UPLOADED`).
  - `actor_name`: Filter nama aparatur pembuat tindakan.
  - `user_id`: Filter ID pengguna.
  - `entity_type`: Filter kelas entitas (misal: `App\Models\Application`).
  - `date_from`: Tanggal awal pencarian (`YYYY-MM-DD`).
  - `date_to`: Tanggal akhir pencarian (`YYYY-MM-DD`).
  - `search`: Pencarian teks bebas pada nama aksi, aktor, atau alamat IP.
  - `per_page`: Jumlah entri per halaman (default 20, maks 100).
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "stats": {
      "total_logs": 42,
      "today_logs": 8,
      "top_actions": [
        { "action": "STATUS_CHANGED", "count": 20 },
        { "action": "USER_CREATED", "count": 8 },
        { "action": "SETTINGS_UPDATED", "count": 6 }
      ]
    },
    "data": [
      {
        "id": 42,
        "application_id": 1,
        "user_id": 1,
        "actor_name": "Administrator SAPA-JARAK",
        "action": "SETTINGS_UPDATED",
        "entity_type": "App\\Models\\Setting",
        "entity_id": null,
        "old_values": {
          "village.office_phone": "(0354) 7482910"
        },
        "new_values": {
          "village.office_phone": "(0354) 7482910-PST"
        },
        "ip_address": "127.0.0.1",
        "user_agent": "Mozilla/5.0 ...",
        "created_at": "2026-09-29T11:49:36.000000Z",
        "user": {
          "id": 1,
          "name": "Administrator SAPA-JARAK",
          "role": "admin",
          "email": "admin@jarak-kediri.desa.id"
        },
        "application": null
      }
    ],
    "pagination": {
      "current_page": 1,
      "last_page": 3,
      "per_page": 20,
      "total": 42
    }
  }
  ```

#### 8.5.2 Mengambil Detail Log Jejak Audit
- **Method**: `GET`
- **Endpoint**: `/api/admin/audit-logs/{id}`
- **Header Wajib**: `Authorization: Bearer <access_token>`
- **Respon Sukses (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "id": 42,
      "actor_name": "Administrator SAPA-JARAK",
      "action": "SETTINGS_UPDATED",
      "entity_type": "App\\Models\\Setting",
      "old_values": { ... },
      "new_values": { ... },
      "ip_address": "127.0.0.1",
      "user_agent": "Mozilla/5.0 ...",
      "created_at": "2026-09-29T11:49:36.000000Z",
      "user": { ... }
    }
  }
  ```



