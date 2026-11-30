<?php

namespace App\Services;

use App\Exceptions\BookingDomainException;
use App\Models\Booking;
use App\Models\Division;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingService
{
    /** Jam mulai operasional kantor (07:00 WIB) */
    public const OPERATIONAL_START_HOUR = 7;

    /** Jam selesai operasional kantor (20:00 WIB) */
    public const OPERATIONAL_END_HOUR = 20;

    /** Durasi peminjaman minimal dalam menit */
    public const MIN_DURATION_MINUTES = 30;

    /** Kapasitas jam operasional standar per bulan (22 hari kerja x 10 jam) */
    public const MONTHLY_STANDARD_HOURS = 220.0;

    /**
     * Memeriksa apakah dua rentang waktu saling beririsan (anti-double booking).
     * Rumus: (start_baru < end_lama) AND (end_baru > start_lama).
     * Peminjaman back-to-back (end_lama == start_baru) diperbolehkan.
     *
     * @param  Carbon  $newStart  Waktu mulai pengajuan baru.
     * @param  Carbon  $newEnd  Waktu selesai pengajuan baru.
     * @param  Carbon  $existingStart  Waktu mulai jadwal yang sudah ada.
     * @param  Carbon  $existingEnd  Waktu selesai jadwal yang sudah ada.
     * @return bool  True jika terjadi bentrok jadwal, false jika aman.
     */
    public function hasTimeOverlap(
        Carbon $newStart,
        Carbon $newEnd,
        Carbon $existingStart,
        Carbon $existingEnd
    ): bool {
        return $newStart->lt($existingEnd) && $newEnd->gt($existingStart);
    }

    /**
     * Memvalidasi aturan rentang waktu: tidak boleh tanggal mundur, waktu selesai
     * harus lebih besar dari waktu mulai, durasi minimal terpenuhi, serta jam mulai
     * dan selesai berada dalam jam operasional (07:00-20:00).
     *
     * @param  Carbon  $startTime  Waktu mulai peminjaman.
     * @param  Carbon  $endTime  Waktu selesai peminjaman.
     * @param  Carbon|null  $referenceNow  Waktu referensi saat ini (untuk kebutuhan unit test).
     * @return void
     *
     * @throws BookingDomainException Jika salah satu aturan waktu dilanggar.
     */
    public function validateScheduleWindow(
        Carbon $startTime,
        Carbon $endTime,
        ?Carbon $referenceNow = null
    ): void {
        $now = $referenceNow ?? Carbon::now();

        if ($startTime->lt($now)) {
            throw new BookingDomainException('Waktu mulai peminjaman tidak boleh di masa lalu.');
        }

        if ($endTime->lte($startTime)) {
            throw new BookingDomainException('Waktu selesai peminjaman harus lebih akhir dari waktu mulai.');
        }

        if ($startTime->diffInMinutes($endTime) < self::MIN_DURATION_MINUTES) {
            throw new BookingDomainException(
                'Durasi peminjaman minimal adalah '.self::MIN_DURATION_MINUTES.' menit.'
            );
        }

        $startMinutes = ($startTime->hour * 60) + $startTime->minute;
        $endMinutes = ($endTime->hour * 60) + $endTime->minute;
        $minOperational = self::OPERATIONAL_START_HOUR * 60;
        $maxOperational = self::OPERATIONAL_END_HOUR * 60;

        if ($startMinutes < $minOperational || $startMinutes >= $maxOperational) {
            throw new BookingDomainException(
                'Jam pengambilan kendaraan harus berada dalam jam operasional (07:00 - 20:00).'
            );
        }

        if ($endMinutes < $minOperational || $endMinutes > $maxOperational) {
            throw new BookingDomainException(
                'Jam pengembalian kendaraan harus berada dalam jam operasional (07:00 - 20:00).'
            );
        }
    }

    /**
     * Mengambil daftar kendaraan berstatus 'available' yang bebas dari bentrok
     * pada rentang waktu tertentu.
     *
     * @param  Carbon  $startTime  Waktu mulai pencarian.
     * @param  Carbon  $endTime  Waktu selesai pencarian.
     * @return Collection<int, Vehicle>
     *
     * @throws BookingDomainException Jika rentang waktu pencarian tidak valid.
     */
    public function getAvailableVehicles(Carbon $startTime, Carbon $endTime): Collection
    {
        $this->validateScheduleWindow($startTime, $endTime);

        return Vehicle::query()
            ->where('status', Vehicle::STATUS_AVAILABLE)
            ->whereDoesntHave('bookings', function ($query) use ($startTime, $endTime): void {
                $query->whereIn('status', Booking::ACTIVE_BLOCKING_STATUSES)
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime);
            })
            ->orderBy('type')
            ->orderBy('name')
            ->get();
    }

    /**
     * Membuat pengajuan peminjaman baru secara atomik dengan pessimistic row locking
     * (SELECT ... FOR UPDATE) pada record kendaraan untuk mencegah race condition.
     *
     * @param  User  $employee  Karyawan yang mengajukan peminjaman.
     * @param  array{
     *     vehicle_id: int,
     *     driver_name: string,
     *     purpose: string,
     *     destination: string,
     *     start_time: string,
     *     end_time: string
     * }  $payload  Data pengajuan tervalidasi.
     * @return Booking
     *
     * @throws BookingDomainException Jika kendaraan tidak aktif, jadwal tidak valid, atau bentrok.
     */
    public function createBooking(User $employee, array $payload): Booking
    {
        $startTime = Carbon::parse($payload['start_time']);
        $endTime = Carbon::parse($payload['end_time']);

        $this->validateScheduleWindow($startTime, $endTime);

        return DB::transaction(function () use ($employee, $payload, $startTime, $endTime): Booking {
            /** @var Vehicle|null $vehicle */
            $vehicle = Vehicle::query()
                ->where('id', $payload['vehicle_id'])
                ->lockForUpdate()
                ->first();

            if (! $vehicle || $vehicle->status !== Vehicle::STATUS_AVAILABLE) {
                throw new BookingDomainException('Kendaraan tidak ditemukan atau sedang tidak beroperasi.');
            }

            $hasConflict = Booking::query()
                ->where('vehicle_id', $vehicle->id)
                ->whereIn('status', Booking::ACTIVE_BLOCKING_STATUSES)
                ->where('start_time', '<', $endTime)
                ->where('end_time', '>', $startTime)
                ->exists();

            if ($hasConflict) {
                throw new BookingDomainException(
                    'Jadwal bentrok: kendaraan ini sudah dipesan pada rentang waktu tersebut.'
                );
            }

            $booking = Booking::create([
                'booking_code' => $this->generateBookingCode(),
                'user_id' => $employee->id,
                'vehicle_id' => $vehicle->id,
                'division_id' => $employee->division_id,
                'driver_name' => $payload['driver_name'],
                'purpose' => $payload['purpose'],
                'destination' => $payload['destination'],
                'start_time' => $startTime,
                'end_time' => $endTime,
                'status' => Booking::STATUS_PENDING,
            ]);

            VehicleLog::create([
                'vehicle_id' => $vehicle->id,
                'booking_id' => $booking->id,
                'recorded_by' => $employee->id,
                'log_type' => 'booking_created',
                'notes' => 'Pengajuan peminjaman dibuat oleh '.$employee->name,
                'logged_at' => Carbon::now(),
            ]);

            return $booking->load(['vehicle', 'division']);
        }, 3);
    }

    /**
     * Membatalkan pengajuan peminjaman milik karyawan selama status masih pending.
     *
     * @param  Booking  $booking  Transaksi peminjaman yang akan dibatalkan.
     * @param  User  $employee  Karyawan pemilik pengajuan.
     * @return Booking
     *
     * @throws BookingDomainException Jika bukan pemilik atau status bukan pending.
     */
    public function cancelBooking(Booking $booking, User $employee): Booking
    {
        if ($booking->user_id !== $employee->id) {
            throw new BookingDomainException('Anda hanya dapat membatalkan pengajuan milik sendiri.');
        }

        return DB::transaction(function () use ($booking, $employee): Booking {
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Booking::STATUS_PENDING) {
                throw new BookingDomainException('Hanya pengajuan berstatus pending yang dapat dibatalkan.');
            }

            $locked->update(['status' => Booking::STATUS_CANCELLED]);

            VehicleLog::create([
                'vehicle_id' => $locked->vehicle_id,
                'booking_id' => $locked->id,
                'recorded_by' => $employee->id,
                'log_type' => 'cancelled',
                'notes' => 'Dibatalkan oleh pemohon sebelum persetujuan.',
                'logged_at' => Carbon::now(),
            ]);

            return $locked;
        });
    }

    /**
     * Menyetujui pengajuan peminjaman oleh Administrator.
     *
     * @param  Booking  $booking  Pengajuan yang akan disetujui.
     * @param  User  $admin  Administrator yang memproses.
     * @return Booking
     *
     * @throws BookingDomainException Jika status tidak pending atau terdapat bentrok jadwal.
     */
    public function approveBooking(Booking $booking, User $admin): Booking
    {
        return DB::transaction(function () use ($booking, $admin): Booking {
            Vehicle::query()->where('id', $booking->vehicle_id)->lockForUpdate()->firstOrFail();
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Booking::STATUS_PENDING) {
                throw new BookingDomainException('Hanya pengajuan berstatus pending yang dapat disetujui.');
            }

            $conflict = Booking::query()
                ->where('vehicle_id', $locked->vehicle_id)
                ->where('id', '!=', $locked->id)
                ->where('status', Booking::STATUS_APPROVED)
                ->where('start_time', '<', $locked->end_time)
                ->where('end_time', '>', $locked->start_time)
                ->exists();

            if ($conflict) {
                throw new BookingDomainException('Tidak dapat menyetujui: terdapat jadwal approved yang bentrok.');
            }

            $locked->update([
                'status' => Booking::STATUS_APPROVED,
                'approved_by' => $admin->id,
                'approved_at' => Carbon::now(),
                'rejection_reason' => null,
            ]);

            VehicleLog::create([
                'vehicle_id' => $locked->vehicle_id,
                'booking_id' => $locked->id,
                'recorded_by' => $admin->id,
                'log_type' => 'approved',
                'notes' => 'Disetujui oleh admin '.$admin->name,
                'logged_at' => Carbon::now(),
            ]);

            return $locked;
        });
    }

    /**
     * Menolak pengajuan peminjaman oleh Administrator beserta alasan penolakan.
     *
     * @param  Booking  $booking  Pengajuan yang akan ditolak.
     * @param  User  $admin  Administrator yang memproses.
     * @param  string  $reason  Alasan penolakan.
     * @return Booking
     *
     * @throws BookingDomainException Jika status tidak pending.
     */
    public function rejectBooking(Booking $booking, User $admin, string $reason): Booking
    {
        return DB::transaction(function () use ($booking, $admin, $reason): Booking {
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Booking::STATUS_PENDING) {
                throw new BookingDomainException('Hanya pengajuan berstatus pending yang dapat ditolak.');
            }

            $locked->update([
                'status' => Booking::STATUS_REJECTED,
                'approved_by' => $admin->id,
                'approved_at' => Carbon::now(),
                'rejection_reason' => $reason,
            ]);

            VehicleLog::create([
                'vehicle_id' => $locked->vehicle_id,
                'booking_id' => $locked->id,
                'recorded_by' => $admin->id,
                'log_type' => 'rejected',
                'notes' => 'Ditolak: '.$reason,
                'logged_at' => Carbon::now(),
            ]);

            return $locked;
        });
    }

    /**
     * Mencatat pengembalian kendaraan, memperbarui odometer terakhir pada master kendaraan,
     * dan mengubah status transaksi menjadi completed.
     *
     * @param  Booking  $booking  Peminjaman berstatus approved yang dikembalikan.
     * @param  User  $admin  Administrator yang mencatat pengembalian.
     * @param  array{
     *     end_odometer: int,
     *     fuel_level: string,
     *     condition_status: string,
     *     notes?: string|null
     * }  $payload  Data kondisi dan odometer pengembalian.
     * @return VehicleLog
     *
     * @throws BookingDomainException Jika status bukan approved atau odometer akhir lebih kecil dari awal.
     */
    public function recordReturn(Booking $booking, User $admin, array $payload): VehicleLog
    {
        return DB::transaction(function () use ($booking, $admin, $payload): VehicleLog {
            $vehicle = Vehicle::query()->where('id', $booking->vehicle_id)->lockForUpdate()->firstOrFail();
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Booking::STATUS_APPROVED) {
                throw new BookingDomainException('Hanya peminjaman berstatus approved yang dapat dikembalikan.');
            }

            $startOdometer = $vehicle->current_odometer;
            $endOdometer = (int) $payload['end_odometer'];

            if ($endOdometer < $startOdometer) {
                throw new BookingDomainException(
                    "Odometer akhir ({$endOdometer} km) tidak boleh lebih kecil dari odometer awal ({$startOdometer} km)."
                );
            }

            $locked->update(['status' => Booking::STATUS_COMPLETED]);

            $vehicle->update([
                'current_odometer' => $endOdometer,
                'status' => $payload['condition_status'] === 'major_damage'
                    ? Vehicle::STATUS_MAINTENANCE
                    : $vehicle->status,
            ]);

            return VehicleLog::create([
                'vehicle_id' => $vehicle->id,
                'booking_id' => $locked->id,
                'recorded_by' => $admin->id,
                'log_type' => 'returned',
                'odometer_start' => $startOdometer,
                'odometer_end' => $endOdometer,
                'distance_km' => $endOdometer - $startOdometer,
                'fuel_level' => $payload['fuel_level'],
                'condition_status' => $payload['condition_status'],
                'notes' => $payload['notes'] ?? null,
                'logged_at' => Carbon::now(),
            ]);
        });
    }

    /**
     * Menghitung persentase utilisasi kendaraan berdasarkan total jam terpakai
     * terhadap kapasitas jam operasional standar.
     *
     * @param  float  $usedHours  Total jam pemakaian aktual dalam periode.
     * @param  float  $availableHours  Total jam operasional tersedia (default 220 jam/bulan).
     * @return float  Persentase utilisasi dibulatkan 2 angka desimal.
     *
     * @throws BookingDomainException Jika jam terpakai negatif atau kapasitas <= 0.
     */
    public function calculateUtilizationPercentage(
        float $usedHours,
        float $availableHours = self::MONTHLY_STANDARD_HOURS
    ): float {
        if ($usedHours < 0) {
            throw new BookingDomainException('Total jam pemakaian tidak boleh bernilai negatif.');
        }

        if ($availableHours <= 0) {
            throw new BookingDomainException('Kapasitas jam operasional harus lebih besar dari nol.');
        }

        return round(($usedHours / $availableHours) * 100, 2);
    }

    /**
     * Menyusun laporan frekuensi peminjaman, total durasi jam, dan jarak tempuh per divisi
     * termasuk divisi dengan 0 peminjaman pada bulan terpilih.
     *
     * @param  Carbon  $monthStart  Awal bulan (mis. 2026-11-01 00:00:00).
     * @param  Carbon  $monthEnd  Awal bulan berikutnya (eksklusif).
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getDivisionUsageReport(Carbon $monthStart, Carbon $monthEnd): SupportCollection
    {
        $divisions = Division::query()
            ->with(['bookings' => function ($query) use ($monthStart, $monthEnd): void {
                $query->whereIn('status', [Booking::STATUS_APPROVED, Booking::STATUS_COMPLETED])
                    ->where('start_time', '>=', $monthStart)
                    ->where('start_time', '<', $monthEnd)
                    ->with('returnLog');
            }])
            ->orderBy('name')
            ->get();

        return $divisions->map(function (Division $division): array {
            $totalMinutes = $division->bookings->sum(
                fn (Booking $b): int => (int) $b->start_time->diffInMinutes($b->end_time)
            );
            $totalDistance = $division->bookings->sum(
                fn (Booking $b): int => (int) ($b->returnLog?->distance_km ?? 0)
            );

            return [
                'division_code' => $division->code,
                'division_name' => $division->name,
                'total_bookings' => $division->bookings->count(),
                'total_hours' => round($totalMinutes / 60, 2),
                'total_distance_km' => $totalDistance,
            ];
        })->sortByDesc('total_bookings')->values();
    }

    /**
     * Menyusun laporan utilisasi bulanan per kendaraan dengan pemotongan durasi
     * tepat pada batas awal dan akhir bulan.
     *
     * @param  Carbon  $monthStart  Awal bulan laporan.
     * @param  Carbon  $monthEnd  Awal bulan berikutnya (eksklusif).
     * @param  float  $availableHours  Kapasitas jam operasional bulanan.
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getMonthlyUtilizationReport(
        Carbon $monthStart,
        Carbon $monthEnd,
        float $availableHours = self::MONTHLY_STANDARD_HOURS
    ): SupportCollection {
        $vehicles = Vehicle::query()
            ->with(['bookings' => function ($query) use ($monthStart, $monthEnd): void {
                $query->whereIn('status', [Booking::STATUS_APPROVED, Booking::STATUS_COMPLETED])
                    ->where('start_time', '<', $monthEnd)
                    ->where('end_time', '>', $monthStart);
            }])
            ->orderBy('plate_number')
            ->get();

        return $vehicles->map(function (Vehicle $vehicle) use ($monthStart, $monthEnd, $availableHours): array {
            $totalMinutes = $vehicle->bookings->sum(function (Booking $booking) use ($monthStart, $monthEnd): int {
                $effectiveStart = $booking->start_time->gt($monthStart) ? $booking->start_time : $monthStart;
                $effectiveEnd = $booking->end_time->lt($monthEnd) ? $booking->end_time : $monthEnd;

                return (int) $effectiveStart->diffInMinutes($effectiveEnd);
            });

            $usedHours = round($totalMinutes / 60, 2);

            return [
                'plate_number' => $vehicle->plate_number,
                'vehicle_name' => $vehicle->name,
                'type' => $vehicle->type,
                'status' => $vehicle->status,
                'usage_count' => $vehicle->bookings->count(),
                'used_hours' => $usedHours,
                'utilization_percent' => $this->calculateUtilizationPercentage($usedHours, $availableHours),
            ];
        })->sortByDesc('utilization_percent')->values();
    }

    /**
     * Menghasilkan kode transaksi booking unik berformat BK-YYYYMM-XXXXXX.
     *
     * @return string
     */
    private function generateBookingCode(): string
    {
        return 'BK-'.Carbon::now()->format('Ym').'-'.Str::upper(Str::random(6));
    }
}
