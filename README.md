# Sistem Peminjaman Kendaraan Operasional Multi-Cabang — PT. Nusantara Logistik

Aplikasi web berbasis **Laravel 11 (PHP 8.2+)** dan **MySQL 8.0 / TiDB Cloud** untuk mengelola armada operasional multi-cabang PT. Nusantara Logistik (5 cabang nasional, persetujuan berjenjang, master driver pool, perawatan preventif, notifikasi real-time, dan analitik Cost per KM).

## Fitur Utama Skala Enterprise
1. **Manajemen Multi-Cabang (`branches` & `branch_id`)**: Scoping otomatis untuk 5 cabang (`JKT`, `BDG`, `SBY`, `SMG`, `MDN`) dan dashboard komparasi lintas cabang khusus `super_admin`.
2. **Persetujuan Berjenjang (`division_head` & `booking_approvals`)**: Durasi `<= 6 jam` di hari yang sama cukup 1 tahap (`admin`), sedangkan `> 6 jam` atau lintas hari wajib melalui `division_head` (`pending_head_approval` -> `pending_admin_approval` -> `approved`).
3. **Master Driver Pool & Portal Pengemudi (`/driver/trips`)**: Validasi SIM (`SIM_A`/`SIM_B1`/`SIM_B2`), masa berlaku SIM, anti-overlap ganda (`vehicle_id` & `driver_id` dengan `lockForUpdate()`), serta alur *check-out* dan *check-in*.
4. **Perawatan Preventif & Masa Berlaku Dokumen**: Peringatan otomatis di Dashboard Admin untuk unit yang melampaui interval servis odometer atau memiliki STNK/KIR/Asuransi jatuh tempo `<= 30 hari`.
5. **Notifikasi & Pengingat Pengembalian**: Lonceng notifikasi `database` di navbar, dukungan `mail` & webhook WhatsApp (`NotificationChannelInterface`), serta Artisan Command terjadwal `php artisan app:send-return-reminders`.
6. **Analitik Cost per KM & Rekomendasi Utilisasi**: Perhitungan biaya operasional + perawatan per KM per unit dan per divisi, dilengkapi badge rekomendasi keputusan otomatis (**Kandidat Tambah Unit**, **Optimal**, **Kandidat Relokasi Cabang**).

## Pemetaan 10 Unit Kompetensi SKKNI
1. `J.620100.002.01` Analisis Skalabilitas -> `docs/skkni/01_analisis_skalabilitas.md`
2. `J.620100.020.02` Menggunakan SQL -> `database/sql/` & `database/migrations/`
3. `J.620100.021.02` Akses Basis Data -> `app/Models/`, `EnsureUserHasRole.php`, `DB::transaction() + lockForUpdate()`
4. `J.620100.022.02` Algoritma Pemrograman -> `app/Services/BookingService.php` & `app/Services/ReportingService.php`
5. `J.620100.023.02` Dokumen Kode Program -> PHPDoc di seluruh class/method & `README.md`
6. `J.620100.025.02` Debugging -> `docs/skkni/06_laporan_debugging.md`
7. `J.620100.031.01` Profiling Program -> `docs/skkni/07_laporan_profiling.md`
8. `J.620100.032.01` Code Review -> `docs/skkni/08_laporan_code_review.md`
9. `J.620100.033.02` Pengujian Unit -> `tests/Unit/`
10. `J.620100.034.02` Pengujian Integrasi -> `tests/Feature/` & `docs/skkni/09_10_matriks_pengujian.md`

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
- **Super Admin (5 Cabang):** `superadmin@nusantaralogistik.co.id`
- **Admin Cabang Jakarta:** `admin@nusantaralogistik.co.id`
- **Admin Cabang Bandung:** `admin.bdg@nusantaralogistik.co.id`
- **Kepala Divisi OPS:** `kadiv.ops@nusantaralogistik.co.id`
- **Pengemudi Pool JKT (SIM B1):** `driver.jkt@nusantaralogistik.co.id`
- **Karyawan OPS JKT:** `rina.wijaya@nusantaralogistik.co.id`
- **Karyawan SLS JKT:** `dimas.pratama@nusantaralogistik.co.id`

## Panduan Menjadikan Online
Lihat langkah lengkap deploy ke Vercel, Railway, Render (Docker), atau cPanel/VPS pada file `DEPLOY_ONLINE.md` dan `PANDUAN_DEPLOY_VERCEL.md`.
