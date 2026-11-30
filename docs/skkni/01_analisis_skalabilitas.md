# Analisis Skalabilitas Perangkat Lunak (`J.620100.002.01`)

Skenario pertumbuhan: **12 kendaraan (1 kantor, ~50 karyawan)** -> **100 kendaraan (5 cabang, 500 karyawan aktif, ~48.000 booking/tahun)**.

## 3 Bottleneck Utama & Solusi Teknis
1. **Race Condition & Double Booking (Jam Sibuk 08:00-09:30 WIB)**
   - Solusi: `DB::transaction()` + Pessimistic Row Locking (`Vehicle::where('id', $id)->lockForUpdate()->first()`), composite index `idx_bookings_vehicle_schedule`, dan `Cache::lock()` Redis untuk multi-node.
2. **Query Laporan & Utilisasi Berat**
   - Solusi: Covering index `idx_bookings_division_period (division_id, status, start_time, end_time)`, Redis caching untuk laporan historis (TTL 24 jam), dan MySQL Read Replica untuk query pelaporan.
3. **Beban Sesi User & Stateful Web Server**
   - Solusi: Migrasi `SESSION_DRIVER=redis` & `CACHE_STORE=redis` agar app node stateless dan siap di-scale di belakang Load Balancer.

## Strategi Ekspansi 5 Cabang
Tambahkan tabel `branches` dan FK terindeks `branch_id` pada `users`, `vehicles`, dan `bookings` dengan topologi: Load Balancer -> 2+ Stateless App Nodes -> Redis Cluster -> MySQL Primary + Read Replica.
