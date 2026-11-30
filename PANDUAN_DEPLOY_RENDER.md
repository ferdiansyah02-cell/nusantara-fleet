# Panduan Hosting Online Gratis: Render.com + MySQL Cloud (TiDB Cloud / Aiven)

Paket ini sudah dikonfigurasi khusus untuk **Render Free Tier** (termasuk port dinamis Apache, HTTPS proxy, sertifikat SSL MySQL, serta migrasi + seeder otomatis 12 kendaraan saat pertama kali menyala tanpa perlu akses Shell).

## Langkah 1 — Buat Database MySQL Gratis (TiDB Cloud Serverless atau Aiven)
1. Daftar gratis di **TiDB Cloud** (`tidbcloud.com`) -> klik **Create Cluster** -> pilih **Serverless (Free)** -> pilih region **Singapore** (terdekat dari Indonesia).
2. Setelah aktif, klik **Connect** -> catat 5 informasi ini:
   - `DB_HOST` (mis. `gateway01.ap-southeast-1.prod.aws.tidbcloud.com`)
   - `DB_PORT` (`4000` untuk TiDB Cloud, atau port dari Aiven)
   - `DB_DATABASE` (buat database bernama `nusantara_fleet` lewat SQL Editor TiDB Cloud, atau pakai default `test`)
   - `DB_USERNAME`
   - `DB_PASSWORD` (klik *Generate Password* dan simpan)

## Langkah 2 — Upload Proyek ke GitHub
1. Ekstrak seluruh isi `nusantara-fleet-render-deploy.zip` ini ke dalam folder `C:\laragon\www\nusantara-fleet` (pilih **Replace / Timpa** saat diminta).
2. Buat repositori baru di GitHub (mis. `nusantara-fleet`), lalu upload/push folder proyek Anda (file `.env` dan `vendor/` tidak perlu di-upload).

## Langkah 3 — Deploy ke Render.com (Gratis)
1. Login ke **Render** (`render.com`) memakai akun GitHub -> klik **New + -> Web Service**.
2. Pilih repositori `nusantara-fleet` Anda:
   - **Language / Runtime:** `Docker`
   - **Region:** `Singapore`
   - **Instance Type:** `Free`
3. Buka bagian **Environment Variables**, lalu tambahkan variabel berikut:
   - `APP_NAME` = `Nusantara Fleet`
   - `APP_ENV` = `production`
   - `APP_DEBUG` = `false`
   - `APP_TIMEZONE` = `Asia/Jakarta`
   - `APP_KEY` = *(salin nilai `APP_KEY=base64:...` dari file `.env` lokal Anda)*
   - `APP_URL` = `https://nusantara-fleet.onrender.com` *(sesuaikan dengan URL Render Anda)*
   - `LOG_CHANNEL` = `stderr`
   - `SESSION_DRIVER` = `cookie`
   - `CACHE_STORE` = `file`
   - `QUEUE_CONNECTION` = `sync`
   - `DB_CONNECTION` = `mysql`
   - `DB_HOST` = *(dari Langkah 1)*
   - `DB_PORT` = *(dari Langkah 1)*
   - `DB_DATABASE` = *(dari Langkah 1)*
   - `DB_USERNAME` = *(dari Langkah 1)*
   - `DB_PASSWORD` = *(dari Langkah 1)*
   - `MYSQL_ATTR_SSL_CA` = `/etc/ssl/certs/ca-certificates.crt`
4. Klik **Deploy Web Service** dan tunggu proses build Docker selesai (~3–5 menit).

## Langkah 4 — Verifikasi Online
Setelah status berubah menjadi **Live**, buka URL publik Anda (`https://<nama-service>.onrender.com`). Skrip `docker/start.sh` sudah otomatis menjalankan migrasi dan mengisi 12 kendaraan beserta akun demo:
- **Admin:** `admin@nusantaralogistik.co.id` / `password123`
- **Karyawan:** `rina.wijaya@nusantaralogistik.co.id` / `password123`

*(Catatan Free Tier Render: server akan sleep setelah 15 menit tidak ada trafik dan butuh ~30–50 detik untuk bangun pada kunjungan pertama — bukalah link Anda 1 menit sebelum presentasi di hadapan asesor.)*
