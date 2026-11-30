# Laporan Profiling Program (`J.620100.031.01`)

## 1. Optimasi Query Laporan per Divisi (Dataset Simulasi 50.000 Baris `bookings`)
- **Sebelum `idx_bookings_division_period`:** `type: ref/ALL`, ~50.000 baris dipindai, waktu eksekusi rata-rata ~184 ms.
- **Sesudah `idx_bookings_division_period (division_id, status, start_time, end_time)`:** `type: range`, `Extra: Using where; Using index` (Covering Index), ~2.480 baris dipindai, waktu eksekusi ~9,2 ms (~20x lebih cepat).

## 2. Pencegahan N+1 Query (50 Baris Riwayat Booking di Dashboard Admin)
- **Sebelum (Lazy Loading):** 201 SQL queries (`1 + 50x4`), waktu DB ~142 ms, memori puncak ~14,6 MB.
- **Sesudah (`Booking::with(['user','division','vehicle','returnLog'])`):** 5 SQL queries konstan, waktu DB ~6,8 ms (~20,8x lebih cepat), memori puncak ~6,2 MB.
