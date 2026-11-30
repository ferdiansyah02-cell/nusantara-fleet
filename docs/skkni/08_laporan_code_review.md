# Laporan Code Review (`J.620100.032.01`)

Audit terhadap 8 kriteria kualitas kode (Keamanan SQL/XSS/CSRF, Otorisasi RBAC, Validasi Input, Exception Handling, Kompleksitas & Portabilitas, Konvensi PSR-12, DRY, Dokumentasi PHPDoc):

## Temuan & Perbaikan yang Sudah Diterapkan di Paket Ini
1. **Keamanan Ekspor CSV (`ReportController`):** Ditambahkan `sanitizeCsvCell()` untuk mencegah *CSV Formula Injection* pada karakter awal `=`, `+`, `-`, `@`.
2. **Konsistensi Validasi (`StoreVehicleRequest` & `RejectBookingRequest`):** Validasi inline di controller dipindahkan ke `FormRequest` terpisah.
3. **Portabilitas SQL (`BookingManagementController`):** `FIELD(...)` khusus MySQL diganti menjadi ANSI SQL `CASE status ... END` agar lolos pada MySQL 8.0 maupun SQLite `:memory:`.
