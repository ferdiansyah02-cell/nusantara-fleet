@echo off
echo ============================================================
echo   Setup Otomatis Nusantara Fleet (Laragon Windows)
echo ============================================================
echo.

if not exist ".env" (
    echo [1/6] Menyalin .env.example menjadi .env ...
    copy .env.example .env >nul
) else (
    echo [1/6] File .env sudah ada, lanjut...
)

echo [2/6] Menginstal dependensi Laravel (composer install)...
call composer install
if errorlevel 1 (
    echo [ERROR] composer install gagal. Pastikan Composer dan internet aktif.
    pause
    exit /b 1
)

echo [3/6] Membuat APP_KEY Laravel...
call php artisan key:generate

echo [4/6] Membuat database MySQL nusantara_fleet (jika belum ada)...
mysql -u root -e "CREATE DATABASE IF NOT EXISTS nusantara_fleet CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>nul

echo [5/6] Menjalankan migrasi dan seeder (12 kendaraan, 4 divisi, 6 akun)...
call php artisan migrate:fresh --seed
if errorlevel 1 (
    echo [PERINGATAN] Migrasi gagal. Pastikan MySQL di Laragon sudah Start dan database 'nusantara_fleet' sudah dibuat.
    pause
    exit /b 1
)

echo [6/6] Menjalankan automated test (PHPUnit)...
call php artisan test --testdox

echo.
echo ============================================================
echo   Setup Selesai! Membuka server di http://127.0.0.1:8000
echo   Admin    : admin@nusantaralogistik.co.id / password123
echo   Karyawan : rina.wijaya@nusantaralogistik.co.id / password123
echo ============================================================
call php artisan serve
