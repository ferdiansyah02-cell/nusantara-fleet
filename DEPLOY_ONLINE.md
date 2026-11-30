# Panduan Deploy Online (Railway / Render / VPS)

Paket ini sudah menyertakan `Dockerfile`, `docker-compose.yml`, dan `Procfile` agar Anda dapat langsung men-deploy aplikasi menjadi URL publik (HTTPS).

## Opsi 1: Railway.app (Paling Cepat, Database MySQL Terkelola)
1. Push folder proyek ini ke repositori GitHub Anda.
2. Buat akun di Railway -> klik **New Project -> Deploy from GitHub Repo** -> pilih repo proyek ini.
3. Klik **+ New -> Database -> Add MySQL**.
4. Pada layanan aplikasi Laravel, buka tab **Variables** dan tambahkan:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_KEY=` (jalankan `php artisan key:generate --show` di lokal atau generate base64 key)
   - `DB_CONNECTION=mysql`
   - `DB_HOST=${{MySQL.MYSQLHOST}}`
   - `DB_PORT=${{MySQL.MYSQLPORT}}`
   - `DB_DATABASE=${{MySQL.MYSQLDATABASE}}`
   - `DB_USERNAME=${{MySQL.MYSQLUSER}}`
   - `DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}`
   - `SESSION_DRIVER=database`
5. Railway otomatis membangun image dari `Dockerfile` dan memberikan domain publik `https://<nama-app>.up.railway.app`.
6. Buka Railway Shell / CLI dan jalankan seeder pertama kali:
   ```bash
   php artisan migrate --seed --force
   ```

## Opsi 2: VPS Ubuntu / Cloud Server (Docker Compose)
1. Salin folder proyek ke VPS dan buat `.env` dari `.env.example` (sesuaikan `DB_HOST=mysql` dan `DB_PASSWORD=secretpassword`).
2. Jalankan stack aplikasi + MySQL + Redis dalam satu perintah:
   ```bash
   docker compose up -d --build
   docker compose exec app php artisan key:generate --force
   docker compose exec app php artisan migrate --seed --force
   ```
3. Pasang Nginx Reverse Proxy + Certbot (Let's Encrypt) mengarah ke `127.0.0.1:8000` agar aktif dengan HTTPS.
