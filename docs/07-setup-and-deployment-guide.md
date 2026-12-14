# 07. Panduan Penerapan Awal & Kontainerisasi (Initial Deployment & Containerization Guide)

Dokumen ini merupakan panduan operasional komprehensif bagi perekayasa sistem (*system engineer*), administrator infrastruktur (*DevOps*), dan tim teknis Desa Jarak untuk melakukan instalasi awal (*initial deployment*), orkestrasi kontainer berbasis Docker, konfigurasi lingkungan produksi, serta pemeliharaan berkelanjutan sistem **SAPA-JARAK**.

---

## 1. Arsitektur Kontainerisasi (*Container Architecture Overview*)

SAPA-JARAK dikemas menggunakan arsitektur *micro-services & containerized stack* yang memisahkan tanggung jawab komputasi ke dalam kontainer-kontainer terisolasi yang dihubungkan melalui *bridge network* privat (`sapa_network`).

```mermaid
flowchart TD
    subgraph Client ["Klien & Akses Pengguna"]
        Browser["Peramban Web Warga & Pamong Desa<br/>(Desktop / Smartphone)"]
    end

    subgraph Host ["Server VPS Desa Jarak (1 vCPU / 1-2 GB RAM)"]
        ReverseProxy["Nginx Host / Cloudflare<br/>(Port 80/443 SSL Certbot)"]
        
        subgraph DockerNet ["Docker Network: sapa_network (Bridge)"]
            subgraph AppContainer ["Kontainer: sapa_jarak_app (Port 8000 -> 80)"]
                Supervisor["Supervisord (PID 1)"]
                NginxInternal["Nginx Alpine (Port 80)<br/>Web Server & SPA Static Delivery"]
                PHPFPM["PHP 8.4-FPM (Port 9000)<br/>Laravel 11 Core Application"]
                Supervisor --> NginxInternal
                Supervisor --> PHPFPM
                NginxInternal -->|FastCGI| PHPFPM
            end

            subgraph AIContainer ["Kontainer: sapa_jarak_ai (Port 8001)"]
                Uvicorn["Uvicorn ASGI Server"]
                FastAPI["FastAPI Python 3.11 Runtime"]
                YuNet["OpenCV YuNet Deep Learning (232 KB)<br/>Face Blurring & Privacy Sensor"]
                DSS["Scikit-Learn Decision Support Engine"]
                Uvicorn --> FastAPI
                FastAPI --> YuNet
                FastAPI --> DSS
            end

            subgraph DBContainer ["Kontainer: sapa_jarak_db (Port 3306)"]
                MySQL["MySQL 8.0 Engine<br/>InnoDB Buffer Pool Tuned"]
            end

            subgraph PMAContainer ["Kontainer Opsional: sapa_jarak_pma (Port 8081)"]
                PMA["phpMyAdmin Web UI<br/>(Profile: tools)"]
            end
        end

        subgraph PersistentVolumes ["Penyimpanan Persisten (Docker Named Volumes)"]
            VolDB[("sapa_db_data<br/>/var/lib/mysql")]
            VolStorage[("sapa_storage<br/>/var/www/html/storage")]
            VolSQLite[("sapa_sqlite<br/>/var/www/html/database/sqlite")]
        end
    end

    Browser -->|HTTPS :443| ReverseProxy
    ReverseProxy -->|HTTP Proxy :8000| NginxInternal
    PHPFPM -->|Internal HTTP :8001| FastAPI
    PHPFPM -->|TCP :3306| MySQL
    PMA -->|TCP :3306| MySQL
    
    DBContainer --- VolDB
    AppContainer --- VolStorage
    AppContainer --- VolSQLite
```

### Spesifikasi Teknis Setiap Kontainer:

| Kontainer / Layanan | Citra Dasar (*Base Image*) | Tanggung Jawab & Port | Kebutuhan Memori Normal |
|:---|:---|:---|:---|
| **`sapa_jarak_app`** | Multi-stage: `node:20-alpine` ➔ `php:8.4-fpm-alpine` | Web server Nginx, PHP-FPM, kompilasi React SPA Vite, REST API Laravel 11, dan eksekutor PDF/Spreadsheet. Menjalankan supervisord pada port internal `80` (diekspos ke host di port `8000`). | ~120 – 180 MB |
| **`sapa_jarak_ai`** | `python:3.11-slim` | Layanan AI pendukung keputusan (*Decision Support System*) dan penyamaran wajah otomatis (*face blur*) berbasis OpenCV YuNet 232 KB & TV Mosaic. Berjalan pada port `8001`. | ~90 – 140 MB |
| **`sapa_jarak_db`** | `mysql:8.0` | Basis data relasional utama untuk master warga, tiket bantuan, verifikasi lapangan, dan log audit. Port internal `3306`. | ~220 – 350 MB |
| **`sapa_jarak_pma`** | `phpmyadmin:latest` | Antarmuka grafis manajemen basis data. Bersifat *on-demand* melalui profil `tools` pada port `8081`. | ~40 MB (saat aktif) |

---

## 2. Prasyarat Infrastruktur Server (*Server & Infrastructure Requirements*)

### 2.1 Spesifikasi Server yang Direkomendasikan
Sistem ini dirancang khusus dengan efisiensi tingkat tinggi sehingga mampu beroperasi stabil pada peladen berspesifikasi ekonomis (*entry-level Cloud VPS*):
- **CPU**: Minimal 1 vCPU (2.0 GHz+).
- **RAM**: Minimal 1 GB (Sangat disarankan mengaktifkan **2 GB Swap Space**).
- **Penyimpanan**: Minimal 20 GB SSD / NVMe.
- **Sistem Operasi**: Linux Ubuntu 22.04 LTS atau Ubuntu 24.04 LTS (64-bit).
- **Jaringan**: Alamat IP Publik Statis dengan domain terkonfigurasi (misal: `sapa-jarak.desa.id`).

---

### 2.2 Penyiapan Alokasi Swap Memory (Wajib untuk VPS 1 GB RAM)
> [!CAUTION]
> Pada server VPS dengan RAM fisik 1 GB, kegagalan menyediakan ruang swap memory dapat memicu sistem operasi mengaktifkan *Linux Out-of-Memory (OOM) Killer* yang akan mematikan proses kontainer MySQL atau PHP-FPM secara tiba-tiba saat terjadi lonjakan trafik.

Jalankan perintah berikut pada terminal VPS untuk mengaktifkan Swapfile 2 GB:
```bash
# 1. Periksa apakah swap sudah ada
sudo swapon --show

# 2. Buat file swap berukuran 2 Gigabyte
sudo fallocate -l 2G /swapfile

# 3. Kunci izin akses file hanya untuk root demi keamanan
sudo chmod 600 /swapfile

# 4. Inisialisasi format swap dan aktifkan
sudo mkswap /swapfile
sudo swapon /swapfile

# 5. Pasang permanen ke /etc/fstab agar aktif otomatis saat server reboot
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab

# 6. Set nilai swappiness yang ideal untuk database (10 - 20)
sudo sysctl vm.swappiness=15
echo 'vm.swappiness=15' | sudo tee -a /etc/sysctl.conf

# 7. Verifikasi hasil
free -h
```

---

### 2.3 Instalasi Docker Engine & Docker Compose Plugin
Instal Docker versi resmi dari repositori Docker Community:
```bash
# 1. Bersihkan paket bawaan yang berpotensi konflik
sudo apt-get remove -y docker docker-engine docker.io containerd runc

# 2. Perbarui repositori sistem dan pasang dependensi pendukung
sudo apt-get update
sudo apt-get install -y ca-certificates curl gnupg lsb-release

# 3. Tambahkan kunci GPG resmi Docker
sudo install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg | sudo gpg --dearmor -o /etc/apt/keyrings/docker.gpg
sudo chmod a+r /etc/apt/keyrings/docker.gpg

# 4. Daftarkan repositori resmi Docker
echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu \
  $(lsb_release -cs) stable" | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

# 5. Pasang Docker Engine, Containerd, dan Docker Compose Plugin
sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

# 6. Beri hak akses eksekusi Docker pada user non-root (opsional tapi disarankan)
sudo usermod -aG docker $USER

# 7. Verifikasi instalasi
docker --version
docker compose version
```

---

### 2.4 Konfigurasi Firewall Keamanan (UFW)
Lindungi server VPS dengan menutup seluruh port internal dari akses internet publik, dan hanya mengizinkan port protokol resmi:
```bash
# Reset atau aktifkan firewall default
sudo ufw default deny incoming
sudo ufw default allow outgoing

# Izinkan SSH (Pastikan port SSH Anda, default: 22)
sudo ufw allow 22/tcp comment 'SSH Remote Access'

# Izinkan Trafik Web Publik
sudo ufw allow 80/tcp comment 'HTTP Web'
sudo ufw allow 443/tcp comment 'HTTPS Web (SSL)'

# (Opsional) Jika mengakses langsung tanpa reverse proxy host selama pengujian:
sudo ufw allow 8000/tcp comment 'SAPA-JARAK App Dev Direct'

# Aktifkan firewall
sudo ufw enable
sudo ufw status verbose
```
*(Catatan: Port MySQL `3306` dan port AI `8001` **tidak boleh dibuka** di firewall publik karena seluruh komunikasi antar kontainer terjadi di dalam jaringan privat Docker `sapa_network`).*

---

## 3. Konfigurasi Lingkungan (*Environment Configuration*)

### 3.1 Penyiapan Berkas `.env` Produksi
Salin template berkas konfigurasi Docker yang telah disediakan pada repositori:
```bash
# Pindah ke direktori proyek
cd /var/www/sapa-jarak

# Gandakan template konfigurasi Docker
cp .env.docker.example .env
```

### 3.2 Referensi Variabel Lingkungan Kontainer (`.env`)
Sesuaikan isi berkas `.env` dengan kredensial produksi server Desa Jarak:

```ini
# ==========================================
# SAPA-JARAK Docker Deployment Configuration
# ==========================================

# 1. Konfigurasi Aplikasi & Domain Resmi
APP_NAME=SAPA-JARAK
APP_ENV=production
APP_KEY=base64:GENERATE_NANTI_DENGAN_ARTISAN
APP_DEBUG=false
APP_URL=https://sapa-jarak.desa.id
APP_PORT=8000
CORS_ALLOWED_ORIGINS=https://sapa-jarak.desa.id
TRUSTED_PROXIES=

APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=en

LOG_CHANNEL=stack
LOG_LEVEL=warning

# 2. Konfigurasi Basis Data Produksi (MySQL Kontainer)
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=sapa_jarak_prod
DB_USERNAME=sapa_desa_user
DB_PASSWORD=GantiDenganKataSandiBasisDataYangKuatDanAcak!
DB_ROOT_PASSWORD=GantiDenganKataSandiRootMySQLYangSangatKuat!
FORWARD_DB_PORT=3306

# 3. Otomasi Inisialisasi Kontainer
AUTORUN_MIGRATIONS=true
AUTORUN_SEED=false
OPTIMIZE_LARAVEL=true

# 4. Konfigurasi phpMyAdmin (Opsional - Tools Profile)
PMA_PORT=8081

# 5. Layanan Gateway Notifikasi WhatsApp (Fonnte / Provider Resmi)
WHATSAPP_GATEWAY_URL=https://api.fonnte.com/send
WHATSAPP_API_TOKEN=token_resmi_dari_desa_jarak_fonnte
WHATSAPP_SIMULATION_MODE=false

Docker meneruskan ketiga variabel ini ke container aplikasi. Fonnte mengharuskan request `multipart/form-data`, header `Authorization` berisi token langsung (tanpa prefix `Bearer`), dan `countryCode=62`. Pastikan perangkat WhatsApp terhubung di akun Fonnte. Jangan aktifkan mode simulasi di production; aplikasi menolak simulasi di production dan hanya menganggap pesan terkirim setelah respons provider menyatakan `status: true`. Respons sukses berarti gateway menerima permintaan, bukan bukti pesan sudah diterima atau dibaca.

# 6. Konfigurasi Queue Worker & Email SMTP
QUEUE_CONNECTION=database
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_SCHEME=tls
MAIL_FROM_ADDRESS=no-reply@example.com
MAIL_FROM_NAME="${APP_NAME}"
```

`QUEUE_CONNECTION=database` memakai tabel `jobs`, `job_batches`, dan `failed_jobs` (dibuat oleh migrasi `2026_12_15_000001_create_jobs_table.php`). Di dalam kontainer `app`, Supervisor (`docker/supervisor/sapa-jarak.ini`) menjalankan proses `queue-worker` (`php /var/www/html/artisan queue:work --sleep=3 --tries=3 --max-time=3600` sebagai `www-data`) untuk email penerusan dinas. Pengiriman OTP dan notifikasi WhatsApp dilakukan sinkron melalui gateway.

`DB_PASSWORD` dan `DB_ROOT_PASSWORD` wajib diganti dengan nilai kuat dan unik sebelum menjalankan Compose; Compose berhenti bila keduanya kosong. `CORS_ALLOWED_ORIGINS` harus berisi origin frontend yang tepat (pisahkan beberapa origin dengan koma); jangan gunakan wildcard saat kredensial diizinkan. Isi `TRUSTED_PROXIES` hanya dengan alamat IP/CIDR reverse proxy yang benar-benar dipercaya. Seeder demo harus tetap nonaktif pada produksi.

Setelah migrasi pada instalasi production baru, jalankan `php artisan db:seed --force` **satu kali** untuk mengisi data master. Jangan jalankan ulang setelah data master diedit. Dengan `APP_ENV=production`, `DatabaseSeeder` tidak menjalankan akun atau pengajuan demo.

Pendaftaran `/api/auth/register` hanya untuk warga. Akun petugas dibuat melalui `/api/auth/register-staff` menggunakan kode undangan sekali pakai yang terikat ke role dan kedaluwarsa.

Command penerbitan kode:

```bash
php artisan app:issue-staff-invitation {admin|kasun} [--hamlet-id=ID] [--expires-in-hours=JAM]
```

- Argumen `role` wajib `admin` atau `kasun`.
- Opsi `--hamlet-id` wajib untuk role `kasun`, harus ID dusun aktif, dan kode hanya berlaku untuk pendaftaran Kasun di dusun tersebut. Tidak dipakai untuk admin.
- Opsi `--expires-in-hours` bersifat opsional, default 24 jam, rentang 1–168 jam.

Untuk membuat undangan admin pertama pada server baru, jalankan persis:

```bash
docker exec sapa_jarak_app php artisan app:issue-staff-invitation admin --expires-in-hours=24
```

Command menampilkan kode satu kali di output terminal. Salin langsung ke proses pendaftaran `/api/auth/register-staff` dan jangan redirect atau rekam output command di log. Akun admin pertama aktif setelah pendaftaran; akun petugas berikutnya berstatus nonaktif sampai diaktifkan admin. Untuk Kasun, gunakan contoh berikut dengan ID dusun aktif:

```bash
docker exec sapa_jarak_app php artisan app:issue-staff-invitation kasun --hamlet-id=3 --expires-in-hours=24
```

Administrator aktif juga dapat menerbitkan kode melalui `POST /api/admin/invitation-code/regenerate`, dengan body JSON seperti `{"role":"kasun","hamlet_id":3,"expires_in_hours":24}` atau `{"role":"admin","expires_in_hours":24}`. Hash kode disimpan di database, bukan nilai plaintext.

---

## 4. Alur Penerapan Awal (*Initial Deployment Workflow*)

Tersedia dua metode penerapan awal: **Metode A (Citra Pre-built GHCR - Direkomendasikan)** dan **Metode B (Build Lokal Mandiri)**.

### METODE A: Menggunakan Citra Siap Pakai dari GitHub Container Registry (Direkomendasikan untuk VPS 1 vCPU)
Metode ini paling aman untuk VPS berspesifikasi 1 vCPU karena seluruh proses kompilasi Vite dan PHP dilakukan oleh GitHub Actions runner di cloud.

```bash
# 1. Login ke GitHub Container Registry (Gunakan Personal Access Token dengan izin read:packages)
echo "YOUR_GITHUB_PAT" | docker login ghcr.io -u YOUR_GITHUB_USERNAME --password-stdin

# 2. Tentukan nama image pada berkas .env atau environment shell
# PENTING: Nama repositori pada GHCR wajib menggunakan huruf kecil (lowercase)!
export APP_IMAGE="ghcr.io/your-username/sapa-jarak-app:latest"

# 3. Tarik seluruh image siap pakai ke server VPS
docker compose pull

# 4. Nyalakan seluruh stack kontainer di latar belakang
docker compose up -d

# 5. Pantau proses inisialisasi awal
docker compose logs -f app
```

---

### METODE B: Membangun Citra Langsung di Server (*Local Multi-Stage Build*)
Gunakan metode ini jika server memiliki spesifikasi memori yang cukup (RAM >= 2 GB) atau jika Anda melakukan deployment pada lingkungan lokal:

```bash
# 1. Pastikan berkas .env sudah terkonfigurasi dengan benar
cat .env | grep APP_URL

# 2. Bangun seluruh citra Docker secara lokal
docker compose build

# 3. Jalankan seluruh layanan
docker compose up -d

# 4. Periksa apakah seluruh kontainer berjalan sehat
docker compose ps
```

---

## 5. Siklus Hidup & Mekanisme Entrypoint (`docker/entrypoint.sh`)

Saat kontainer `sapa_jarak_app` pertama kali dinyalakan, skrip [`docker/entrypoint.sh`](file:///home/ascension/Projects/SAPA-JARAK/docker/entrypoint.sh) secara cerdas mengeksekusi 10 tahapan inisialisasi berurutan:

```
[Entrypoint Start]
       │
       ├─► 1. Verifikasi Keberadaan Berkas .env (Fallback ke .env.docker / .env.example)
       │
       ├─► 2. Pembuatan Direktori Penyimpanan (storage/framework, logs, database)
       │
       ├─► 3. Penegakan Izin Hak Akses Berkas (chown www-data:www-data, chmod 775)
       │
       ├─► 4. Pengecekan & Pembuatan APP_KEY Laravel jika belum tersedia
       │
       ├─► 5. Polling Sambungan Basis Data MySQL (Mencoba ulang hingga 40x / 80 detik)
       │
       ├─► 6. Eksekusi Migrasi Basis Data Otomatis (`php artisan migrate --force`)
       │
       ├─► 7. Pengecekan Ketersediaan Data Awal (opsional; AUTORUN_SEED=false secara default)
       │       └─► Untuk inisialisasi production, jalankan `php artisan db:seed --force` satu kali setelah migrasi
       │
       ├─► 8. Pembuatan Symlink Direktori Storage (`php artisan storage:link --force`)
       │
       ├─► 9. Pemanasan Cache Produksi (Route, Config, & View Cache jika OPTIMIZE_LARAVEL=true)
       │
       └─► 10. Menjalankan Supervisord sebagai PID 1 (Mengontrol PHP-FPM, Nginx, dan Queue Worker)
```

---

## 6. Verifikasi Penerapan & Uji Kesehatan (*Health Check & Smoke Testing*)

Setelah kontainer dinyalakan, lakukan verifikasi menyeluruh untuk memastikan semua komponen berfungsi optimal.

### 6.1 Memeriksa Status Kontainer
```bash
docker compose ps
```
Pastikan seluruh kontainer berada pada status `Up (healthy)`:
```text
NAME             IMAGE                       COMMAND                  SERVICE        STATUS                    PORTS
sapa_jarak_app   sapa-jarak-app:latest       "/usr/local/bin/dock…"   app            Up (healthy)              0.0.0.0:8000->80/tcp
sapa_jarak_db    mysql:8.0                   "docker-entrypoint.s…"   db             Up (healthy)              0.0.0.0:3306->3306/tcp
```

### 6.2 Uji Endpoint Kesehatan & Queue Worker
```bash
# 1. Uji Health Endpoint Laravel 11 (App Container)
curl -i http://localhost:8000/up
# Respon yang diharapkan: HTTP/1.1 200 OK

# 2. Pastikan Supervisor queue-worker aktif
docker compose exec app supervisorctl status
# Output yang diharapkan: php-fpm RUNNING, nginx RUNNING, queue-worker RUNNING
```

### 6.2.1 Backup Storage Privat (`storage/app/private`)
Seluruh berkas warga terunggah dan paket PDF penerusan dinas disimpan di disk `private_documents` (`storage/app/private`, tidak dilayani publik dan tidak di-commit ke Git). Folder ini berada di dalam volume Docker `sapa_storage` (`/var/www/html/storage`). Lakukan backup berkala bersama database:
```bash
docker run --rm -v sapa_jarak_v2_sapa_storage:/source:ro -v $(pwd)/backups:/backup alpine \
  tar -czf /backup/sapa_storage_$(date +%F).tar.gz -C /source app/private
```

### 6.3 Uji Otentikasi dan Rute Admin
Lakukan verifikasi login akun administrator default dan periksa respon telemetri:
```bash
# Login sebagai Administrator
TOKEN=$(curl -s -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@jarak-kediri.desa.id","password":"password"}' | jq -r '.data.access_token')

echo "Bearer Token: $TOKEN"

# Periksa Endpoint Overview Admin
curl -s -X GET http://localhost:8000/api/admin/overview \
  -H "Authorization: Bearer $TOKEN" | jq .
```

### 6.4 Menjalankan Test Suite di dalam Kontainer Produksi
Pastikan integritas kode 100% valid dengan menjalankan rangkaian pengujian otomatis di dalam kontainer yang sedang berjalan:
```bash
docker exec sapa_jarak_app php artisan test
```
*Hasil yang diharapkan: Seluruh 27 skenario pengujian (160 assertions) lulus dengan status `PASS`.*

---

## 7. Metode Penerbitan Domain Publik & SSL HTTPS (*Domain Binding & Ingress Options*)

Di lingkungan produksi publik, aplikasi SAPA-JARAK memerlukan nama domain resmi (misal: `sapa-jarak.desa.id`) dengan enkripsi sertifikat SSL HTTPS. Tersedia dua pilihan metode arsitektur ingress:
1. **Metode A: Cloudflare Tunnel (`cloudflared`) Terkontainerisasi** (*Modern, Zero-Inbound-Port, & Sangat Disarankan*)
2. **Metode B: Reverse Proxy Nginx Host Tradisional & Certbot Let's Encrypt** (*Metode Konvensional / Host-Level*)

### Matriks Perbandingan Ingress:

| Aspek Evaluasi | Metode A: Cloudflare Tunnel Kontainer | Metode B: Host Nginx & Certbot |
|:---|:---|:---|
| **Port Terbuka Firewall VPS (UFW)** | **0 Port Web Terbuka** (Hanya SSH 22 yang diizinkan) | Port 80 (HTTP) dan 443 (HTTPS) wajib dibuka ke publik |
| **Eksposur Alamat IP Publik VPS** | **Terlindungi 100%** (Disembunyikan di balik Cloudflare Edge) | Terekspos langsung ke internet publik |
| **Ketergantungan Paket Host OS** | **Nol** (Semua komponen berjalan di dalam Docker) | Wajib pasang `nginx`, `certbot`, `python3-certbot-nginx` di Ubuntu |
| **Manajemen Sertifikat SSL** | Otomatis di-handle oleh Cloudflare Edge (*Managed Edge SSL*) | Wajib perpanjangan Certbot berkala via Cron / Systemd Timer |
| **Ketahanan Jaringan (NAT/CGNAT)** | Berjalan stabil meski VPS berada di balik NAT / tanpa IP statis | Wajib memiliki IP Publik Statis ter-binding langsung ke VPS |
| **Beban Memori (*Overhead*)** | `cloudflared` hanya ~25 – 35 MB RAM | Nginx Host master+worker + Certbot ~30 – 50 MB RAM |
| **Perlindungan DDoS & WAF** | Bawaan (*Built-in Cloudflare L3/L4/L7 Mitigation & Bot Fight*) | Bergantung pada konfigurasi manual iptables/fail2ban di host |

---

### 7.1 METODE A: Cloudflare Tunnel dalam Docker Stack (Direkomendasikan)

Cloudflare Tunnel (`cloudflared`) memungkinkan kontainer aplikasi terhubung langsung ke jaringan global Cloudflare Edge melalui koneksi terowongan keluar (*outbound tunnel*) terenkripsi (QUIC/HTTPS). Kontainer bertindak sebagai inisiator koneksi keluar sehingga VPS tidak memerlukan port masuk (*inbound port*) yang terbuka.

```mermaid
flowchart LR
    Citizen["Warga & Pamong Desa<br/>(Peramban / Smartphone)"] -->|HTTPS :443| CFEdge["Cloudflare Edge Network<br/>(DDoS Protection, WAF, Edge SSL)"]
    
    subgraph VPS ["Peladen VPS Desa Jarak (Firewall: Port 80/443 Ditutup Total)"]
        subgraph DockerNet ["Docker Network: sapa_network (Bridge)"]
            CFTunnel["Kontainer: sapa_jarak_tunnel<br/>(cloudflare/cloudflared)"]
            AppCont["Kontainer: sapa_jarak_app<br/>(Nginx Internal :80 / PHP-FPM :9000)"]
        end
    end

    CFTunnel -.->|Koneksi Outbound Terenkripsi<br/>(QUIC / HTTPS Port 7844)| CFEdge
    CFEdge -->|Tunnel Payload Ingress| CFTunnel
    CFTunnel -->|HTTP Internal Docker DNS :80| AppCont
```

#### Langkah-Langkah Penerapan:

##### 1. Pembuatan Tunnel pada Cloudflare Zero Trust Dashboard
1. Buka [Cloudflare Zero Trust Dashboard](https://one.dash.cloudflare.com/) menggunakan akun pengelola domain desa.
2. Navigasikan ke menu **Networks** ➔ **Tunnels** ➔ Klik tombol **Create a tunnel**.
3. Pilih konektor tipe **Cloudflared**, beri nama tunnel (contoh: `sapa-jarak-vps`), lalu klik **Save tunnel**.
4. Pada tahapan *Install and run a connector*, pilih lingkungan **Docker** dan salin nilai token tunnel base64 yang ditampilkan (parameter setelah `--token`).
5. Masuk ke tab **Public Hostnames**, lalu daftarkan domain aplikasi:
   - **Subdomain / Domain**: Masukkan domain desa (misal: `sapa-jarak` pada domain `desa.id`).
   - **Type**: `HTTP`
   - **URL**: `app:80` *(menggunakan nama servis internal Docker `app` pada port internal 80)*
6. *(Opsional - Proteksi phpMyAdmin)*: Anda dapat menambahkan Public Hostname kedua:
   - **Subdomain / Domain**: `pma.sapa-jarak.desa.id`
   - **Type**: `HTTP`
   - **URL**: `phpmyadmin:80`
   - Pasang kebijakan autentikasi email OTP / Zero Trust Access agar panel basis data tidak dapat diakses orang asing.

##### 2. Daftarkan Service `tunnel` pada `docker-compose.yml`
Tambahkan blok layanan `tunnel` di bawah `services` pada berkas `docker-compose.yml`:

```yaml
  tunnel:
    image: cloudflare/cloudflared:latest
    container_name: sapa_jarak_tunnel
    restart: unless-stopped
    command: tunnel run
    environment:
      TUNNEL_TOKEN: "${CLOUDFLARE_TUNNEL_TOKEN:-}"
    networks:
      - sapa_network
    depends_on:
      - app
```

##### 3. Konfigurasi Berkas Lingkungan `.env`
Buka berkas `.env` pada VPS dan cantumkan token yang diperoleh dari Cloudflare, serta sesuaikan `APP_URL`:

```ini
APP_URL=https://sapa-jarak.desa.id
CLOUDFLARE_TUNNEL_TOKEN=eyJhIjoiYmE5Mm...kredensial_token_panjang_dari_cloudflare...
```

##### 4. Penyesuaian Penanganan Trusted Proxies di Laravel 11 (`bootstrap/app.php`)
Karena Cloudflare Tunnel menerima lalu lintas HTTPS dari pengguna lalu meneruskannya ke port HTTP internal `app:80`, Laravel perlu mempercayai header proksi (`X-Forwarded-Proto`, `CF-Connecting-IP`). Hal ini krusial untuk mencegah galat *infinite redirect loop* dan memastikan URL aset, rute API, dan pagination otomatis menggunakan skema `https://`.

Tambahkan baris `$middleware->trustProxies(at: '*');` pada berkas `bootstrap/app.php`:

```php
    ->withMiddleware(function (Middleware $middleware) {
        // Percayai seluruh header proksi Cloudflare Tunnel & Nginx internal
        $middleware->trustProxies(at: '*');

        $middleware->validateCsrfTokens(except: [
            'api/*',
        ]);
        $middleware->redirectGuestsTo(fn (\Illuminate\Http\Request $request) => $request->is('api/*') ? null : '/');
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckUserRole::class,
        ]);
    })
```

##### 5. Pengerasan Firewall Host (UFW Zero Inbound Web Ports)
Setelah Cloudflare Tunnel aktif, Anda dapat menutup port 80, 443, dan 8000 secara total pada firewall host VPS:

```bash
# Hapus aturan izin port web jika sebelumnya aktif
sudo ufw delete allow 80/tcp
sudo ufw delete allow 443/tcp
sudo ufw delete allow 8000/tcp

# Pastikan hanya port SSH yang diizinkan masuk
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow 22/tcp comment 'SSH Remote Access'
sudo ufw reload
sudo ufw status verbose
```

---

#### Analisis Batasan Teknis & Pertimbangan Operasional (*Technical Limitations & Trade-offs*):

Meskipun metode Cloudflare Tunnel sangat disarankan untuk kepraktisan dan keamanannya, tim administrator sistem wajib memperhatikan 7 batasan teknis berikut:

1. **Batas Ukuran Payload Request Body (100 MB Limit di Paket Free/Pro)**:
   - Cloudflare membatasi ukuran unggahan HTTP POST/PUT maksimal **100 MB** untuk akun Free/Pro.
   - *Dampak pada SAPA-JARAK*: Berkas foto bukti verifikasi lapangan (KTP, kondisi fisik rumah/RTLH) pada sistem SAPA-JARAK dibatasi maksimal 20–25 MB sehingga aman. Namun, jika ada kebutuhan mengunggah video dokumentasi berdurasi panjang atau arsip data mentah berukuran > 100 MB, unggahan akan langsung ditolak oleh edge Cloudflare dengan galat `413 Request Entity Too Large`.

2. **Batas Waktu Timeout Respon Origin 100 Detik (HTTP 524 Gateway Timeout)**:
   - Cloudflare memberlakukan batas waktu tunggu maksimal **100 detik** untuk respon dari origin server pada paket gratis tanpa pengecualian.
   - *Dampak pada SAPA-JARAK*: Pada VPS 1 vCPU, proses komputasi sinkron yang berat (seperti pembuatan dokumen PDF DomPDF ratusan halaman sekaligus atau inferensi batch face blurring) wajib selesai dalam tempo < 100 detik. Jika melampaui 100 detik, Cloudflare akan memutuskan sambungan dengan pesan galat `HTTP 524 A Timeout Occurred`.
   - *Mitigasi*: Eksekusi ekspor masif harus menggunakan arsitektur streaming memori rendah ($O(1)$) seperti modul `ExportService` yang telah teruji pada Dokumen 13, atau dipindahkan ke *background queue worker*.

3. **Kewajiban Pengalihan Authoritative Nameserver (DNS Delegation)**:
   - Penggunaan Cloudflare mewajibkan pengelolaan *Authoritative DNS* domain dialihkan ke nameserver Cloudflare (misal: `ns1.cloudflare.com`).
   - *Dampak pada Domain `.desa.id`*: Tim IT Desa Jarak harus memiliki akses administratif ke portal pengelola domain instansi (PANDI / Kominfo / Diskominfo Kabupaten) untuk mengganti NS. Apabila terdapat kebijakan institusional daerah yang mewajibkan nameserver tetap berada di DNS induk Kominfo, maka metode Cloudflare Tunnel tidak dapat diaktifkan dan harus menggunakan Metode B.

4. **Resolusi Real Client IP pada Log Audit & Rate Limiting**:
   - Paket data TCP yang diterima kontainer `sapa_jarak_app` secara fisik berasal dari kontainer `sapa_jarak_tunnel` (alamat IP bridge Docker privat `172.x.x.x`).
   - *Dampak pada SAPA-JARAK*: Jika penyesuaian `trustProxies(at: '*')` di Laravel diabaikan, fitur log audit kepatuhan (FR-020) dan proteksi rate limiting OTP hanya akan mencatat IP internal Docker. IP asli pemohon tersimpan di header `CF-Connecting-IP` atau `X-Forwarded-For`.

5. **Inkompatibilitas Perangkat Keamanan Host-Level (`fail2ban`)**:
   - Karena port 80 dan 443 ditutup di level firewall host, utilitas keamanan tradisional seperti `fail2ban` berbasis `iptables` di host OS tidak akan pernah melihat adanya paket masuk dari penyerang web.
   - *Solusi*: Seluruh mitigasi serangan web, pembatasan laju (*rate limiting*), dan penangkalan bot harus dikonfigurasi melalui menu **WAF & Security Rules** pada dashboard Cloudflare atau middleware Laravel.

6. **Ketiadaan Akses Langsung Jaringan Lokal (*Offline / LAN Isolation*)**:
   - Jika peladen VPS ditempatkan secara fisik di Kantor Desa dan koneksi internet desa mengalami gangguan (down), pamong desa di kantor tidak dapat mengakses sistem melalui domain `sapa-jarak.desa.id` karena lalu lintas harus berputar melewati Cloudflare Edge di internet.
   - *Mitigasi*: Tetap pertahankan binding port internal host (`127.0.0.1:8000:80` atau IP lokal LAN) untuk kebutuhan akses darurat jika server beroperasi secara lokal (*on-premises*).

7. **Ketergantungan Infrastruktur Pihak Ketiga (*Third-Party Vendor Lock-in*)**:
   - Ketersediaan operasional sistem sepenuhnya bergantung pada uptime jaringan tepi dan terowongan Cloudflare. Jika terjadi gangguan jaringan routing internasional atau pemadaman sistem Cloudflare, aplikasi tidak dapat diakses warga dari internet publik.

---

### 7.2 METODE B: Reverse Proxy Nginx Host Tradisional & SSL Certbot (Metode Konvensional)

Metode ini digunakan jika domain desa (`.desa.id`) tidak dapat dialihkan nameserver-nya ke Cloudflare karena regulasi Diskominfo, atau jika sistem memerlukan keterikatan IP publik statis secara langsung.

Kontainer `sapa_jarak_app` (port 8000) diletakkan di belakang Reverse Proxy Nginx pada sistem operasi induk (*host OS*) untuk menangani enkripsi sertifikat SSL HTTPS (Let's Encrypt).

#### 7.2.1 Pasang Nginx dan Certbot pada Host VPS
```bash
sudo apt-get update
sudo apt-get install -y nginx certbot python3-certbot-nginx
```

#### 7.2.2 Buat Konfigurasi Virtual Host Nginx Host
Buat file konfigurasi `/etc/nginx/sites-available/sapa-jarak`:
```nginx
server {
    listen 80;
    listen [::]:80;
    server_name sapa-jarak.desa.id www.sapa-jarak.desa.id;

    # Batasan Ukuran Maksimal Unggah Dokumen (25MB)
    client_max_body_size 25M;

    # Gzip Compression
    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_proxied any;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml;

    location / {
        proxy_pass http://127.0.0.1:8000;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection 'upgrade';
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_cache_bypass $http_upgrade;
        proxy_read_timeout 300s;
        proxy_connect_timeout 60s;
    }
}
```

Aktifkan konfigurasi dan muat ulang Nginx:
```bash
sudo ln -s /etc/nginx/sites-available/sapa-jarak /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

#### 7.2.3 Pasang Sertifikat SSL Gratis (Let's Encrypt)
```bash
sudo certbot --nginx -d sapa-jarak.desa.id -d www.sapa-jarak.desa.id --agree-tos -m admin@jarak-kediri.desa.id --redirect
```
Certbot akan secara otomatis memperbarui file konfigurasi Nginx dengan parameter SSL HTTP/2, sertifikat TLS v1.3, dan pengalihan otomatis HTTP ke HTTPS.

---

## 8. Operasi Pemeliharaan, Cadangan & Pemulihan (*Backup & Disaster Recovery*)

### 8.1 Skrip Pencadangan Otomatis Basis Data (*Database Backup Script*)
Buat skrip cadangan harian pada `/usr/local/bin/backup-sapa-jarak.sh`:
```bash
#!/usr/bin/env bash
set -e

BACKUP_DIR="/var/backups/sapa-jarak"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
mkdir -p "$BACKUP_DIR"

echo "Memulai pencadangan basis data SAPA-JARAK..."
docker exec sapa_jarak_db mysqldump -u sapa_desa_user -pGantiDenganKataSandi sapa_jarak_prod | gzip > "$BACKUP_DIR/db_sapa_jarak_$TIMESTAMP.sql.gz"

echo "Memulai pencadangan berkas lampiran warga (storage)..."
tar -czf "$BACKUP_DIR/storage_sapa_jarak_$TIMESTAMP.tar.gz" -C /var/lib/docker/volumes/sapa-jarak_sapa_storage/_data .

# Hapus cadangan yang lebih lama dari 30 hari
find "$BACKUP_DIR" -type f -name "*.gz" -mtime +30 -delete

echo "Pencadangan tuntas: $TIMESTAMP"
```
Beri izin eksekusi dan pasang di crontab host (`crontab -e`):
```cron
0 2 * * * /usr/local/bin/backup-sapa-jarak.sh > /var/log/sapa_backup.log 2>&1
```

### 8.2 Prosedur Pemulihan Data (*Disaster Recovery*)
Jika terjadi kegagalan server atau kerusakan data:
```bash
# 1. Ekstrak dan pulihkan basis data ke dalam kontainer MySQL
gunzip < /var/backups/sapa-jarak/db_sapa_jarak_TIMESTAMP.sql.gz | docker exec -i sapa_jarak_db mysql -u sapa_desa_user -pGantiDenganKataSandi sapa_jarak_prod

# 2. Pulihkan berkas fisik dokumen ke dalam volume storage
docker run --rm -v sapa-jarak_sapa_storage:/target -v /var/backups/sapa-jarak:/backup alpine tar -xzf /backup/storage_sapa_jarak_TIMESTAMP.tar.gz -C /target

# 3. Bersihkan cache aplikasi agar data langsung tersinkronisasi
docker exec sapa_jarak_app php artisan optimize:clear
```

---

## 9. Panduan Pemecahan Masalah Umum (*Troubleshooting Guide*)

### Masalah 1: *Out of Memory (OOM) Killer* Mematikan Kontainer MySQL
- **Gejala**: Kontainer `sapa_jarak_db` keluar dengan status `Exited (137)`.
- **Penyebab**: Server kehabisan RAM fisik dan tidak memiliki ruang swap.
- **Solusi**:
  1. Periksa alokasi swap dengan `free -h`. Pastikan telah mengikuti [Seksi 2.2](#22-penyiapan-alokasi-swap-memory-wajib-untuk-vps-1-gb-ram) untuk membuat swapfile 2 GB.
  2. Batasi `innodb_buffer_pool_size` MySQL pada command di `docker-compose.yml`:
     ```yaml
     db:
       image: mysql:8.0
       command: --default-authentication-plugin=mysql_native_password --innodb-buffer-pool-size=128M --max-connections=50
     ```

### Masalah 2: Kegagalan *Pull Image* di GHCR Karena Huruf Kapital
- **Gejala**: Pesan error `invalid reference format: repository name must be lowercase`.
- **Penyebab**: Nama akun atau repositori GitHub mengandung huruf kapital (misalnya `ghcr.io/DesaJarak/SAPA-JARAK-app`).
- **Solusi**: Seluruh URL image pada Docker wajib menggunakan huruf kecil:
  ```bash
  # Benar:
  ghcr.io/desajarak/sapa-jarak-app:latest
  ```

### Masalah 3: Masalah Izin Berkas Storage & Log (*Permission Denied*)
- **Gejala**: Laravel menampilkan error `The stream or file "/var/www/html/storage/logs/laravel.log" could not be opened: Failed to open stream: Permission denied`.
- **Penyebab**: Kepemilikan berkas di dalam volume kontainer berubah saat dipasang (*mounted*).
- **Solusi**:
  Jalankan perintah koreksi kepemilikan user `www-data` di dalam kontainer:
  ```bash
  docker exec -u root sapa_jarak_app chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
  docker exec -u root sapa_jarak_app chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache
  ```

### Masalah 4: Perubahan Konfigurasi `.env` Tidak Langsung Aktif
- **Gejala**: Anda telah mengubah nilai di `.env`, namun aplikasi masih membaca nilai lama.
- **Penyebab**: Fitur `OPTIMIZE_LARAVEL=true` mengaktifkan `config:cache` yang disimpan dalam file bootstrap compiled.
- **Solusi**:
  Jalankan perintah pembersihan cache:
  ```bash
  docker exec sapa_jarak_app php artisan optimize:clear
  ```

---

## 10. Panduan Instalasi Alternatif: Pengembangan Non-Docker Lokal (*Bare Metal*)

Bagi pengembang yang ingin menjalankan sistem di komputer lokal tanpa Docker:

```bash
# 1. Kloning & siapkan environment
cp .env.example .env
php artisan key:generate

# 2. Instal dependensi PHP & Node
composer install
npm install

# 3. Inisialisasi basis data SQLite
touch database/database.sqlite
php artisan migrate --seed

# 4. Jalankan server backend (Terminal 1)
php artisan serve --port=8000

# 5. Jalankan server frontend Vite HMR (Terminal 2)
npm run dev

# 6. Jalankan queue worker lokal (Terminal 3)
php artisan queue:work --sleep=3 --tries=3
```
