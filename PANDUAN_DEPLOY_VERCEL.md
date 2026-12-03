# Panduan Hosting Gratis Tanpa Kartu Kredit: Vercel + TiDB Cloud

## Langkah 1 — Buat Tabel di TiDB Cloud (1 Kali Saja)
1. Buka **TiDB Cloud** -> klik cluster `nusantara-fleet` -> pilih **SQL Editor** di sidebar kiri.
2. Salin seluruh isi file **`TIDB_CREATE_TABLES.sql`**, tempel di SQL Editor, lalu klik **Run**.

## Langkah 2 — Ekstrak & Push ke GitHub
1. Ekstrak seluruh isi `nusantara-fleet-vercel-deploy.zip` ke folder `C:\laragon\www\nusantara-fleet` (pilih **Replace / Timpa**).
2. Buka **Cmder** di `C:\laragon\www\nusantara-fleet` dan jalankan satu per satu:
   ```cmd
   git add .
   git commit -m "Add Vercel deployment config"
   git push
   ```

## Langkah 3 — Deploy di Vercel (Gratis Tanpa Kartu)
1. Buka `vercel.com` -> login dengan akun **GitHub** Anda.
2. Klik **Add New... -> Project** -> klik **Import** pada repo `ferdiansyah02-cell/nusantara-fleet`.
3. Buka bagian **Environment Variables**, lalu tambahkan variabel berikut (tanpa tanda `<` dan `>`):
   - `APP_NAME` = `Nusantara Fleet`
   - `APP_ENV` = `production`
   - `APP_DEBUG` = `false`
   - `APP_TIMEZONE` = `Asia/Jakarta`
   - `APP_KEY` = *(salin nilai `base64:...=` dari `.env` lokal Anda)*
   - `DB_CONNECTION` = `mysql`
   - `DB_HOST` = `gateway01.ap-southeast-1.prod.aws.tidbcloud.com`
   - `DB_PORT` = `4000`
   - `DB_DATABASE` = `nusantara_fleet`
   - `DB_USERNAME` = *(username TiDB Cloud Anda)*
   - `DB_PASSWORD` = *(password TiDB Cloud Anda)*
4. Klik **Deploy** dan tunggu ~1–2 menit hingga selesai.

## Langkah 4 — Buka Aplikasi Online
Buka domain `https://nusantara-fleet.vercel.app` yang diberikan Vercel. Saat halaman login pertama kali dibuka, aplikasi otomatis mengisi 4 divisi, 12 kendaraan operasional, dan 6 akun demo (Password: `password123`).
