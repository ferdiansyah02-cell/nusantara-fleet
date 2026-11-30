# Sistem Peminjaman Kendaraan Operasional — PT. Nusantara Logistik

Aplikasi web berbasis **Laravel 11 (PHP 8.2+)** dan **MySQL 8.0** untuk mengelola 12 unit kendaraan operasional PT. Nusantara Logistik, dirancang memenuhi **10 Unit Kompetensi SKKNI Analis Program**.

## Pemetaan 10 Unit Kompetensi SKKNI
1. `J.620100.002.01` Analisis Skalabilitas -> `docs/skkni/01_analisis_skalabilitas.md`
2. `J.620100.020.02` Menggunakan SQL -> `database/sql/` & `database/migrations/`
3. `J.620100.021.02` Akses Basis Data -> `app/Models/`, `EnsureUserHasRole.php`, `DB::transaction() + lockForUpdate()`
4. `J.620100.022.02` Algoritma Pemrograman -> `app/Services/BookingService.php`
5. `J.620100.023.02` Dokumen Kode Program -> PHPDoc di seluruh class/method & `README.md`
6. `J.620100.025.02` Debugging -> `docs/skkni/06_laporan_debugging.md`
7. `J.620100.031.01` Profiling Program -> `docs/skkni/07_laporan_profiling.md`
8. `J.620100.032.01` Code Review -> `docs/skkni/08_laporan_code_review.md`
9. `J.620100.033.02` Pengujian Unit -> `tests/Unit/BookingServiceTest.php`
10. `J.620100.034.02` Pengujian Integrasi -> `tests/Feature/BookingLifecycleTest.php` & `docs/skkni/09_10_matriks_pengujian.md`

## Instalasi Lokal Cepat
```bash
composer install
cp .env.example .env
php artisan key:generate
# Sesuaikan DB_DATABASE, DB_USERNAME, DB_PASSWORD di .env
php artisan migrate --seed
php artisan test --testdox
php artisan serve
```

## Akun Uji Default (Password: `password123`)
- **Admin:** `admin@nusantaralogistik.co.id`
- **Karyawan OPS:** `rina.wijaya@nusantaralogistik.co.id`
- **Karyawan SLS:** `dimas.pratama@nusantaralogistik.co.id`

## Panduan Menjadikan Online
Lihat langkah lengkap deploy ke Railway, Render (Docker), atau cPanel/VPS pada file `DEPLOY_ONLINE.md`.
