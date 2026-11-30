# Laporan Debugging (`J.620100.025.02`)

## Bug #1: Jadwal Berdempetan (10:00-12:00 vs 12:00-14:00) Salah Ditolak
- **Pelacakan:** Aktifkan `DB::enableQueryLog()` + `Log::debug()` serta breakpoint Xdebug di `BookingService::createBooking()`.
- **Akar Masalah:** Operator inklusif `<=` dan `>=` membuat `end_time (12:00) >= req_start (12:00)` bernilai `TRUE`.
- **Perbaikan:** Ubah menjadi operator strict `<` dan `>` (`start_time < $endTime` dan `end_time > $startTime`).

## Bug #2: Status `rejected` Ikut Menghalangi Jadwal Baru
- **Pelacakan:** Breakpoint Xdebug pada `BookingService::getAvailableVehicles()` menunjukkan filter `where('status', '!=', 'cancelled')`.
- **Perbaikan:** Ubah menjadi whitelist `whereIn('status', Booking::ACTIVE_BLOCKING_STATUSES)` (hanya `pending` dan `approved`).
