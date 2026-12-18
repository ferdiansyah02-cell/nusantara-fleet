<?php

namespace App\Services;

use App\Exceptions\BookingDomainException;
use App\Models\Booking;
use App\Models\BookingApproval;
use App\Models\Driver;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use App\Notifications\BookingStatusNotification;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class BookingService
{
    /** Jam mulai operasional kantor (07:00 WIB) */
    public const OPERATIONAL_START_HOUR = 7;

    /** Jam selesai operasional kantor (20:00 WIB) */
    public const OPERATIONAL_END_HOUR = 20;

    /** Durasi peminjaman minimal dalam menit */
    public const MIN_DURATION_MINUTES = 30;

    /** Batas durasi maksimal (dalam menit) untuk persetujuan 1 tahap pada hari yang sama (6 jam) */
    public const SINGLE_LEVEL_MAX_MINUTES = 360;

    /** Kapasitas jam operasional standar per bulan (22 hari kerja x 10 jam) */
    public const MONTHLY_STANDARD_HOURS = 220.0;

    private ReportingService $reportingService;

    /**
     * @param  ReportingService|null  $reportingService  Layanan analitik pelaporan & Cost per KM.
     */
    public function __construct(?ReportingService $reportingService = null)
    {
        $this->reportingService = $reportingService ?? new ReportingService();
    }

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
     * Menentukan apakah peminjaman wajib melewati persetujuan Kepala Divisi (2 jenjang):
     * - Durasi <= 6 jam (360 menit) pada hari kalender yang sama -> false (cukup 1 tahap Admin Armada).
     * - Durasi > 6 jam ATAU lintas hari -> true (wajib Kepala Divisi -> Admin Armada).
     *
     * @param  Carbon  $startTime  Waktu mulai peminjaman.
     * @param  Carbon  $endTime  Waktu selesai peminjaman.
     * @return bool
     */
    public function requiresDivisionHeadApproval(Carbon $startTime, Carbon $endTime): bool
    {
        if (! $startTime->isSameDay($endTime)) {
            return true;
        }

        return $startTime->diffInMinutes($endTime) > self::SINGLE_LEVEL_MAX_MINUTES;
    }

    /**
     * Menentukan golongan SIM minimal yang diwajibkan untuk suatu jenis kendaraan.
     * - mobil_dinas: minimal SIM_A
     * - van_logistik: minimal SIM_B1
     *
     * @param  string  $vehicleType  Tipe kendaraan ('mobil_dinas' atau 'van_logistik').
     * @return string
     */
    public function requiredMinimumLicenseForVehicleType(string $vehicleType): string
    {
        return $vehicleType === Vehicle::TYPE_VAN_LOGISTIK
            ? Driver::LICENSE_SIM_B1
            : Driver::LICENSE_SIM_A;
    }

    /**
     * Memeriksa kecocokan golongan SIM pengemudi terhadap tipe kendaraan.
     *
     * @param  string  $licenseType  Golongan SIM pengemudi (SIM_A, SIM_B1, SIM_B2).
     * @param  string  $vehicleType  Tipe kendaraan operasional.
     * @return bool
     */
    public function isDriverLicenseCompatible(string $licenseType, string $vehicleType): bool
    {
        $driverRank = Driver::LICENSE_RANKS[$licenseType] ?? 0;
        $requiredLicense = $this->requiredMinimumLicenseForVehicleType($vehicleType);
        $requiredRank = Driver::LICENSE_RANKS[$requiredLicense] ?? 99;

        return $driverRank >= $requiredRank;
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
        $now = $referenceNow ?? Carbon::now($this->appTimezone());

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

        $startSeconds = ($startTime->hour * 3600) + ($startTime->minute * 60) + $startTime->second;
        $endSeconds = ($endTime->hour * 3600) + ($endTime->minute * 60) + $endTime->second;
        $minOperational = self::OPERATIONAL_START_HOUR * 3600;
        $maxOperational = self::OPERATIONAL_END_HOUR * 3600;

        if ($startSeconds < $minOperational || $startSeconds >= $maxOperational) {
            throw new BookingDomainException(
                'Jam pengambilan kendaraan harus berada dalam jam operasional (07:00 - 20:00).'
            );
        }

        if ($endSeconds < $minOperational || $endSeconds > $maxOperational) {
            throw new BookingDomainException(
                'Jam pengembalian kendaraan harus berada dalam jam operasional (07:00 - 20:00).'
            );
        }
    }

    /**
     * Mengambil daftar kendaraan berstatus 'available' yang bebas dari bentrok
     * pada rentang waktu tertentu, dengan dukungan scoping cabang.
     *
     * @param  Carbon  $startTime  Waktu mulai pencarian.
     * @param  Carbon  $endTime  Waktu selesai pencarian.
     * @param  int|null  $branchId  Filter cabang opsional.
     * @return Collection<int, Vehicle>
     *
     * @throws BookingDomainException Jika rentang waktu pencarian tidak valid.
     */
    public function getAvailableVehicles(
        Carbon $startTime,
        Carbon $endTime,
        ?int $branchId = null
    ): Collection {
        $this->validateScheduleWindow($startTime, $endTime);

        return Vehicle::query()
            ->with('branch')
            ->where('status', Vehicle::STATUS_AVAILABLE)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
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
     * Mengambil daftar pengemudi pool aktif yang memiliki SIM masih berlaku
     * dan tidak memiliki penugasan bentrok pada rentang waktu yang dicari.
     *
     * @param  Carbon  $startTime  Waktu mulai perjalanan.
     * @param  Carbon  $endTime  Waktu selesai perjalanan.
     * @param  int|null  $branchId  Filter cabang opsional.
     * @param  string|null  $vehicleType  Filter tipe kendaraan opsional untuk kecocokan SIM.
     * @return Collection<int, Driver>
     */
    public function getAvailableDrivers(
        Carbon $startTime,
        Carbon $endTime,
        ?int $branchId = null,
        ?string $vehicleType = null
    ): Collection {
        $drivers = Driver::query()
            ->with(['user', 'branch'])
            ->where('status', '!=', Driver::STATUS_INACTIVE)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->whereDate('license_expiry', '>=', $endTime->toDateString())
            ->whereDoesntHave('bookings', function ($query) use ($startTime, $endTime): void {
                $query->whereIn('status', Booking::ACTIVE_BLOCKING_STATUSES)
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime);
            })
            ->orderBy('license_type')
            ->orderBy('id')
            ->get();

        if ($vehicleType !== null) {
            $drivers = $drivers->filter(
                fn (Driver $d): bool => $this->isDriverLicenseCompatible($d->license_type, $vehicleType)
            )->values();
        }

        return new Collection($drivers->all());
    }

    /**
     * Membuat pengajuan peminjaman baru secara atomik dengan pessimistic row locking
     * (SELECT ... FOR UPDATE) pada kendaraan sekaligus pengemudi (bila dipilih),
     * validasi SIM, scoping cabang, serta penentuan otomatis persetujuan berjenjang.
     *
     * @param  User  $employee  Karyawan yang mengajukan peminjaman.
     * @param  array{
     *     vehicle_id: int,
     *     driver_id?: int|null,
     *     driver_name?: string|null,
     *     purpose: string,
     *     destination: string,
     *     start_time: string,
     *     end_time: string
     * }  $payload  Data pengajuan tervalidasi.
     * @return Booking
     *
     * @throws BookingDomainException Jika kendaraan/driver tidak valid, SIM tidak sesuai, atau jadwal bentrok.
     */
    public function createBooking(User $employee, array $payload): Booking
    {
        if (! $employee->is_active) {
            throw new BookingDomainException('Akun Anda sedang tidak aktif dan tidak dapat membuat pengajuan.');
        }

        $timezone = $this->appTimezone();
        $startTime = Carbon::parse($payload['start_time'], $timezone)->setTimezone($timezone);
        $endTime = Carbon::parse($payload['end_time'], $timezone)->setTimezone($timezone);
        $purpose = trim((string) ($payload['purpose'] ?? ''));
        $destination = trim((string) ($payload['destination'] ?? ''));

        if ($purpose === '' || $destination === '') {
            throw new BookingDomainException('Tujuan dan keperluan peminjaman wajib diisi.');
        }

        $this->validateScheduleWindow($startTime, $endTime);

        $booking = DB::transaction(function () use ($employee, $payload, $startTime, $endTime, $purpose, $destination): Booking {
            /** @var Vehicle|null $vehicle */
            $vehicle = Vehicle::query()
                ->where('id', $payload['vehicle_id'])
                ->lockForUpdate()
                ->first();

            if (! $vehicle || $vehicle->status !== Vehicle::STATUS_AVAILABLE) {
                throw new BookingDomainException('Kendaraan tidak ditemukan atau sedang tidak beroperasi.');
            }

            if (
                ! $employee->isSuperAdmin()
                && $employee->branch_id !== null
                && $vehicle->branch_id !== null
                && $employee->branch_id !== $vehicle->branch_id
            ) {
                throw new BookingDomainException('Anda hanya dapat meminjam kendaraan yang terdaftar di cabang Anda.');
            }

            $hasVehicleConflict = Booking::query()
                ->where('vehicle_id', $vehicle->id)
                ->whereIn('status', Booking::ACTIVE_BLOCKING_STATUSES)
                ->where('start_time', '<', $endTime)
                ->where('end_time', '>', $startTime)
                ->exists();

            if ($hasVehicleConflict) {
                throw new BookingDomainException(
                    'Jadwal bentrok: kendaraan ini sudah dipesan pada rentang waktu tersebut.'
                );
            }

            $driverId = ! empty($payload['driver_id']) ? (int) $payload['driver_id'] : null;
            $driverName = trim((string) ($payload['driver_name'] ?? ''));

            if ($driverId !== null) {
                /** @var Driver|null $driver */
                $driver = Driver::query()
                    ->with('user')
                    ->where('id', $driverId)
                    ->lockForUpdate()
                    ->first();

                if (! $driver || $driver->status === Driver::STATUS_INACTIVE || ! $driver->user?->is_active) {
                    throw new BookingDomainException('Pengemudi tidak ditemukan atau berstatus tidak aktif.');
                }

                if (
                    $vehicle->branch_id !== null
                    && $driver->branch_id !== null
                    && $vehicle->branch_id !== $driver->branch_id
                ) {
                    throw new BookingDomainException('Pengemudi harus berasal dari cabang yang sama dengan kendaraan.');
                }

                if (! $driver->license_expiry || $driver->license_expiry->copy()->endOfDay()->lt($endTime)) {
                    throw new BookingDomainException(
                        'SIM pengemudi sudah atau akan kedaluwarsa sebelum jadwal peminjaman berakhir.'
                    );
                }

                if (! $this->isDriverLicenseCompatible($driver->license_type, $vehicle->type)) {
                    $minLicense = $this->requiredMinimumLicenseForVehicleType($vehicle->type);
                    throw new BookingDomainException(
                        "Golongan SIM pengemudi ({$driver->license_type}) tidak memenuhi syarat minimal ({$minLicense}) untuk jenis kendaraan {$vehicle->type}."
                    );
                }

                $hasDriverConflict = Booking::query()
                    ->where('driver_id', $driver->id)
                    ->whereIn('status', Booking::ACTIVE_BLOCKING_STATUSES)
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime)
                    ->exists();

                if ($hasDriverConflict) {
                    throw new BookingDomainException(
                        'Jadwal bentrok: pengemudi ini sudah memiliki penugasan pada rentang waktu tersebut.'
                    );
                }

                // Selalu gunakan nama kanonis pengemudi pool agar tidak dapat dipalsukan dari payload
                $driverName = $driver->user->name;
            }

            if ($driverName === '') {
                throw new BookingDomainException('Nama pengemudi wajib diisi untuk mode kemudi sendiri (self-drive).');
            }

            $initialStatus = $this->requiresDivisionHeadApproval($startTime, $endTime)
                ? Booking::STATUS_PENDING_HEAD_APPROVAL
                : Booking::STATUS_PENDING;

            $booking = Booking::create([
                'booking_code' => $this->generateBookingCode(),
                'branch_id' => $vehicle->branch_id ?? $employee->branch_id,
                'user_id' => $employee->id,
                'vehicle_id' => $vehicle->id,
                'division_id' => $employee->division_id,
                'driver_id' => $driverId,
                'driver_name' => $driverName,
                'purpose' => $purpose,
                'destination' => $destination,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'status' => $initialStatus,
            ]);

            VehicleLog::create([
                'vehicle_id' => $vehicle->id,
                'booking_id' => $booking->id,
                'recorded_by' => $employee->id,
                'log_type' => 'booking_created',
                'notes' => 'Pengajuan peminjaman dibuat oleh '.$employee->name,
                'logged_at' => Carbon::now($this->appTimezone()),
            ]);

            return $booking->load(['vehicle', 'division', 'branch', 'driver.user', 'user']);
        }, 3);

        $this->dispatchCreationNotifications($booking);

        return $booking;
    }

    /**
     * Membatalkan pengajuan peminjaman milik karyawan selama belum disetujui final.
     *
     * @param  Booking  $booking  Transaksi peminjaman yang akan dibatalkan.
     * @param  User  $employee  Karyawan pemilik pengajuan.
     * @return Booking
     *
     * @throws BookingDomainException Jika bukan pemilik atau status sudah final.
     */
    public function cancelBooking(Booking $booking, User $employee): Booking
    {
        if (! $employee->is_active) {
            throw new BookingDomainException('Akun Anda sedang tidak aktif dan tidak dapat membatalkan pengajuan.');
        }

        if ($booking->user_id !== $employee->id) {
            throw new BookingDomainException('Anda hanya dapat membatalkan pengajuan milik sendiri.');
        }

        return DB::transaction(function () use ($booking, $employee): Booking {
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->user_id !== $employee->id) {
                throw new BookingDomainException('Anda hanya dapat membatalkan pengajuan milik sendiri.');
            }

            if (! in_array($locked->status, Booking::CANCELLABLE_STATUSES, true)) {
                throw new BookingDomainException('Hanya pengajuan yang masih menunggu persetujuan yang dapat dibatalkan.');
            }

            $locked->update(['status' => Booking::STATUS_CANCELLED]);

            VehicleLog::create([
                'vehicle_id' => $locked->vehicle_id,
                'booking_id' => $locked->id,
                'recorded_by' => $employee->id,
                'log_type' => 'cancelled',
                'notes' => 'Dibatalkan oleh pemohon sebelum persetujuan final.',
                'logged_at' => Carbon::now($this->appTimezone()),
            ]);

            return $locked;
        });
    }

    /**
     * Menyetujui pengajuan tahap pertama oleh Kepala Divisi (division_head),
     * meneruskan status dari pending_head_approval menjadi pending_admin_approval.
     *
     * @param  Booking  $booking  Pengajuan peminjaman berdurasi > 6 jam / lintas hari.
     * @param  User  $divisionHead  Pejabat Kepala Divisi yang menyetujui.
     * @param  string|null  $notes  Catatan persetujuan opsional.
     * @return Booking
     *
     * @throws BookingDomainException Jika role/divisi tidak sesuai atau status bukan pending_head_approval.
     */
    public function approveByDivisionHead(Booking $booking, User $divisionHead, ?string $notes = null): Booking
    {
        $cleanNotes = $notes !== null ? (trim($notes) !== '' ? trim($notes) : null) : null;

        $updated = DB::transaction(function () use ($booking, $divisionHead, $cleanNotes): Booking {
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();
            $this->assertDivisionHeadAuthority($locked, $divisionHead);

            if ($locked->status !== Booking::STATUS_PENDING_HEAD_APPROVAL) {
                throw new BookingDomainException(
                    'Pengajuan ini tidak sedang menunggu persetujuan Kepala Divisi.'
                );
            }

            $now = Carbon::now($this->appTimezone());

            $locked->update([
                'status' => Booking::STATUS_PENDING_ADMIN_APPROVAL,
                'rejection_reason' => null,
            ]);

            BookingApproval::create([
                'booking_id' => $locked->id,
                'approver_id' => $divisionHead->id,
                'level' => BookingApproval::LEVEL_DIVISION_HEAD,
                'decision' => BookingApproval::DECISION_APPROVED,
                'notes' => $cleanNotes,
                'decided_at' => $now,
            ]);

            VehicleLog::create([
                'vehicle_id' => $locked->vehicle_id,
                'booking_id' => $locked->id,
                'recorded_by' => $divisionHead->id,
                'log_type' => 'approved',
                'notes' => 'Tahap 1 disetujui Kepala Divisi '.$divisionHead->name.($cleanNotes ? " ({$cleanNotes})" : ''),
                'logged_at' => $now,
            ]);

            return $locked->load(['user', 'vehicle', 'division', 'driver.user']);
        });

        $this->dispatchDivisionHeadApprovedNotifications($updated);

        return $updated;
    }

    /**
     * Menolak pengajuan tahap pertama oleh Kepala Divisi beserta alasan penolakan.
     *
     * @param  Booking  $booking  Pengajuan peminjaman yang akan ditolak.
     * @param  User  $divisionHead  Kepala Divisi yang menolak.
     * @param  string  $reason  Alasan penolakan wajib.
     * @return Booking
     *
     * @throws BookingDomainException Jika role/divisi tidak sesuai atau status bukan pending_head_approval.
     */
    public function rejectByDivisionHead(Booking $booking, User $divisionHead, string $reason): Booking
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new BookingDomainException('Alasan penolakan wajib diisi.');
        }

        $updated = DB::transaction(function () use ($booking, $divisionHead, $cleanReason): Booking {
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();
            $this->assertDivisionHeadAuthority($locked, $divisionHead);

            if ($locked->status !== Booking::STATUS_PENDING_HEAD_APPROVAL) {
                throw new BookingDomainException(
                    'Pengajuan ini tidak sedang menunggu persetujuan Kepala Divisi.'
                );
            }

            $now = Carbon::now($this->appTimezone());

            $locked->update([
                'status' => Booking::STATUS_REJECTED,
                'approved_by' => $divisionHead->id,
                'approved_at' => $now,
                'rejection_reason' => $cleanReason,
            ]);

            BookingApproval::create([
                'booking_id' => $locked->id,
                'approver_id' => $divisionHead->id,
                'level' => BookingApproval::LEVEL_DIVISION_HEAD,
                'decision' => BookingApproval::DECISION_REJECTED,
                'notes' => $cleanReason,
                'decided_at' => $now,
            ]);

            VehicleLog::create([
                'vehicle_id' => $locked->vehicle_id,
                'booking_id' => $locked->id,
                'recorded_by' => $divisionHead->id,
                'log_type' => 'rejected',
                'notes' => 'Ditolak Kepala Divisi: '.$cleanReason,
                'logged_at' => $now,
            ]);

            return $locked->load(['user', 'vehicle']);
        });

        $this->notifySafe(
            $updated->user,
            new BookingStatusNotification(
                $updated,
                'rejected',
                'Pengajuan Ditolak Kepala Divisi',
                "Pengajuan {$updated->booking_code} ditolak oleh Kepala Divisi: {$cleanReason}"
            )
        );

        return $updated;
    }

    /**
     * Menyetujui pengajuan peminjaman tahap akhir oleh Administrator Armada.
     *
     * @param  Booking  $booking  Pengajuan yang akan disetujui.
     * @param  User  $admin  Administrator yang memproses.
     * @param  string|null  $notes  Catatan persetujuan opsional.
     * @return Booking
     *
     * @throws BookingDomainException Jika cabang tidak sesuai, belum disetujui Kadiv, atau terdapat bentrok jadwal.
     */
    public function approveBooking(Booking $booking, User $admin, ?string $notes = null): Booking
    {
        $cleanNotes = $notes !== null ? (trim($notes) !== '' ? trim($notes) : null) : null;

        $updated = DB::transaction(function () use ($booking, $admin, $cleanNotes): Booking {
            $vehicle = Vehicle::query()->where('id', $booking->vehicle_id)->lockForUpdate()->firstOrFail();
            $driver = $booking->driver_id !== null
                ? Driver::query()->with('user')->where('id', $booking->driver_id)->lockForUpdate()->first()
                : null;
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->vehicle_id !== $vehicle->id) {
                $vehicle = Vehicle::query()->where('id', $locked->vehicle_id)->lockForUpdate()->firstOrFail();
            }

            if ($locked->driver_id !== null && (! $driver || $driver->id !== $locked->driver_id)) {
                $driver = Driver::query()->with('user')->where('id', $locked->driver_id)->lockForUpdate()->first();
            }

            $this->assertBranchAdminAuthority($locked->branch_id, $admin);

            if ($locked->status === Booking::STATUS_PENDING_HEAD_APPROVAL) {
                throw new BookingDomainException(
                    'Pengajuan ini wajib memperoleh persetujuan Kepala Divisi terlebih dahulu.'
                );
            }

            if (! in_array($locked->status, [Booking::STATUS_PENDING, Booking::STATUS_PENDING_ADMIN_APPROVAL], true)) {
                throw new BookingDomainException('Hanya pengajuan berstatus pending yang dapat disetujui.');
            }

            if ($vehicle->status !== Vehicle::STATUS_AVAILABLE) {
                throw new BookingDomainException('Tidak dapat menyetujui: kendaraan sedang tidak berstatus tersedia (available).');
            }

            $vehicleConflict = Booking::query()
                ->where('vehicle_id', $locked->vehicle_id)
                ->where('id', '!=', $locked->id)
                ->where('status', Booking::STATUS_APPROVED)
                ->where('start_time', '<', $locked->end_time)
                ->where('end_time', '>', $locked->start_time)
                ->exists();

            if ($vehicleConflict) {
                throw new BookingDomainException('Tidak dapat menyetujui: terdapat jadwal approved yang bentrok pada kendaraan.');
            }

            if ($locked->driver_id !== null) {
                if (! $driver || $driver->status === Driver::STATUS_INACTIVE || ! $driver->user?->is_active) {
                    throw new BookingDomainException('Tidak dapat menyetujui: pengemudi sudah tidak aktif atau tidak ditemukan.');
                }

                if (
                    $vehicle->branch_id !== null
                    && $driver->branch_id !== null
                    && $vehicle->branch_id !== $driver->branch_id
                ) {
                    throw new BookingDomainException('Tidak dapat menyetujui: cabang pengemudi tidak sesuai dengan cabang kendaraan.');
                }

                if (! $driver->license_expiry || $driver->license_expiry->copy()->endOfDay()->lt($locked->end_time)) {
                    throw new BookingDomainException(
                        'Tidak dapat menyetujui: SIM pengemudi kedaluwarsa sebelum jadwal peminjaman berakhir.'
                    );
                }

                if (! $this->isDriverLicenseCompatible($driver->license_type, $vehicle->type)) {
                    $minLicense = $this->requiredMinimumLicenseForVehicleType($vehicle->type);
                    throw new BookingDomainException(
                        "Tidak dapat menyetujui: golongan SIM pengemudi ({$driver->license_type}) tidak memenuhi syarat minimal ({$minLicense})."
                    );
                }

                $driverConflict = Booking::query()
                    ->where('driver_id', $locked->driver_id)
                    ->where('id', '!=', $locked->id)
                    ->where('status', Booking::STATUS_APPROVED)
                    ->where('start_time', '<', $locked->end_time)
                    ->where('end_time', '>', $locked->start_time)
                    ->exists();

                if ($driverConflict) {
                    throw new BookingDomainException(
                        'Tidak dapat menyetujui: pengemudi sudah memiliki jadwal approved yang bentrok.'
                    );
                }
            }

            $now = Carbon::now($this->appTimezone());

            $locked->update([
                'status' => Booking::STATUS_APPROVED,
                'approved_by' => $admin->id,
                'approved_at' => $now,
                'rejection_reason' => null,
            ]);

            BookingApproval::create([
                'booking_id' => $locked->id,
                'approver_id' => $admin->id,
                'level' => BookingApproval::LEVEL_ADMIN,
                'decision' => BookingApproval::DECISION_APPROVED,
                'notes' => $cleanNotes,
                'decided_at' => $now,
            ]);

            VehicleLog::create([
                'vehicle_id' => $locked->vehicle_id,
                'booking_id' => $locked->id,
                'recorded_by' => $admin->id,
                'log_type' => 'approved',
                'notes' => 'Disetujui oleh admin '.$admin->name.($cleanNotes ? " ({$cleanNotes})" : ''),
                'logged_at' => $now,
            ]);

            return $locked->load(['user', 'vehicle', 'driver.user']);
        });

        $this->notifySafe(
            $updated->user,
            new BookingStatusNotification(
                $updated,
                'approved',
                'Pengajuan Peminjaman Disetujui',
                "Pengajuan {$updated->booking_code} ({$updated->vehicle?->plate_number}) telah disetujui dan siap digunakan."
            )
        );

        $driverUser = $updated->driver?->user;
        if ($driverUser && $driverUser->id !== $updated->user_id) {
            $this->notifySafe(
                $driverUser,
                new BookingStatusNotification(
                    $updated,
                    'driver_assigned',
                    'Penugasan Perjalanan Baru',
                    "Anda ditugaskan mengemudikan {$updated->vehicle?->plate_number} menuju {$updated->destination} ({$updated->booking_code})."
                )
            );
        }

        return $updated;
    }

    /**
     * Menolak pengajuan peminjaman oleh Administrator beserta alasan penolakan.
     *
     * @param  Booking  $booking  Pengajuan yang akan ditolak.
     * @param  User  $admin  Administrator yang memproses.
     * @param  string  $reason  Alasan penolakan.
     * @return Booking
     *
     * @throws BookingDomainException Jika status tidak valid atau cabang tidak sesuai.
     */
    public function rejectBooking(Booking $booking, User $admin, string $reason): Booking
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new BookingDomainException('Alasan penolakan wajib diisi.');
        }

        $updated = DB::transaction(function () use ($booking, $admin, $cleanReason): Booking {
            $locked = Booking::query()->where('id', $booking->id)->lockForUpdate()->firstOrFail();
            $this->assertBranchAdminAuthority($locked->branch_id, $admin);

            if (! in_array($locked->status, [Booking::STATUS_PENDING, Booking::STATUS_PENDING_ADMIN_APPROVAL], true)) {
                throw new BookingDomainException('Hanya pengajuan berstatus pending yang dapat ditolak oleh Admin.');
            }

            $now = Carbon::now($this->appTimezone());

            $locked->update([
                'status' => Booking::STATUS_REJECTED,
                'approved_by' => $admin->id,
                'approved_at' => $now,
                'rejection_reason' => $cleanReason,
            ]);

            BookingApproval::create([
                'booking_id' => $locked->id,
                'approver_id' => $admin->id,
                'level' => BookingApproval::LEVEL_ADMIN,
                'decision' => BookingApproval::DECISION_REJECTED,
                'notes' => $cleanReason,
                'decided_at' => $now,
            ]);

            VehicleLog::create([
                'vehicle_id' => $locked->vehicle_id,
                'booking_id' => $locked->id,
                'recorded_by' => $admin->id,
                'log_type' => 'rejected',
                'notes' => 'Ditolak: '.$cleanReason,
                'logged_at' => $now,
            ]);

            return $locked->load(['user', 'vehicle']);
        });

        $this->notifySafe(
            $updated->user,
            new BookingStatusNotification(
                $updated,
                'rejected',
                'Pengajuan Peminjaman Ditolak',
                "Pengajuan {$updated->booking_code} ditolak oleh Admin Armada: {$cleanReason}"
            )
        );

        return $updated;
    }

    /**
     * Mencatat keberangkatan (check-out) oleh pengemudi pada Portal Pengemudi (/driver/trips),
     * menyimpan KM awal dan mengubah status pengemudi menjadi on_duty.
     *
     * @param  Booking  $booking  Penugasan perjalanan berstatus approved.
     * @param  User  $driverUser  Akun user pengemudi yang sedang login.
     * @param  array{start_odometer: int, notes?: string|null}  $payload  Data KM awal keberangkatan.
     * @return VehicleLog
     *
     * @throws BookingDomainException Jika bukan penugasan miliknya, status bukan approved, atau KM tidak valid.
     */
    public function checkOutTrip(Booking $booking, User $driverUser, array $payload): VehicleLog
    {
        if (! $driverUser->is_active) {
            throw new BookingDomainException('Akun pengemudi Anda sedang tidak aktif.');
        }

        return DB::transaction(function () use ($booking, $driverUser, $payload): VehicleLog {
            $vehicle = Vehicle::query()->where('id', $booking->vehicle_id)->lockForUpdate()->firstOrFail();
            $locked = Booking::query()->with('checkoutLog')->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->vehicle_id !== $vehicle->id) {
                $vehicle = Vehicle::query()->where('id', $locked->vehicle_id)->lockForUpdate()->firstOrFail();
            }

            if (! $locked->driver_id) {
                throw new BookingDomainException('Transaksi ini tidak menggunakan pengemudi pool.');
            }

            $driver = Driver::query()->where('id', $locked->driver_id)->lockForUpdate()->firstOrFail();

            if ($driver->user_id !== $driverUser->id) {
                throw new BookingDomainException('Anda hanya dapat melakukan check-out pada jadwal penugasan Anda sendiri.');
            }

            if ($driver->status === Driver::STATUS_INACTIVE) {
                throw new BookingDomainException('Profil pengemudi Anda sedang tidak aktif.');
            }

            if (
                $vehicle->branch_id !== null
                && $driver->branch_id !== null
                && $vehicle->branch_id !== $driver->branch_id
            ) {
                throw new BookingDomainException('Cabang pengemudi tidak sesuai dengan cabang kendaraan.');
            }

            if ($locked->status !== Booking::STATUS_APPROVED) {
                throw new BookingDomainException('Hanya jadwal berstatus approved yang dapat di-check-out.');
            }

            if ($vehicle->status !== Vehicle::STATUS_AVAILABLE) {
                throw new BookingDomainException('Kendaraan sedang tidak berstatus tersedia (available) untuk keberangkatan.');
            }

            if (! $driver->license_expiry || $driver->license_expiry->copy()->endOfDay()->lt($locked->end_time)) {
                throw new BookingDomainException('SIM pengemudi sudah atau akan kedaluwarsa sebelum jadwal berakhir.');
            }

            if (! $this->isDriverLicenseCompatible($driver->license_type, $vehicle->type)) {
                $minLicense = $this->requiredMinimumLicenseForVehicleType($vehicle->type);
                throw new BookingDomainException(
                    "Golongan SIM Anda ({$driver->license_type}) tidak memenuhi syarat minimal ({$minLicense}) untuk kendaraan ini."
                );
            }

            if ($locked->checkoutLog !== null) {
                throw new BookingDomainException('Perjalanan ini sudah melakukan check-out sebelumnya.');
            }

            $vehicleInUse = Booking::query()
                ->where('vehicle_id', $vehicle->id)
                ->where('id', '!=', $locked->id)
                ->where('status', Booking::STATUS_APPROVED)
                ->whereHas('checkoutLog')
                ->exists();

            if ($vehicleInUse) {
                throw new BookingDomainException('Kendaraan ini masih digunakan oleh perjalanan aktif lain yang belum check-in.');
            }

            $driverOnTrip = Booking::query()
                ->where('driver_id', $driver->id)
                ->where('id', '!=', $locked->id)
                ->where('status', Booking::STATUS_APPROVED)
                ->whereHas('checkoutLog')
                ->exists();

            if ($driverOnTrip) {
                throw new BookingDomainException('Anda masih memiliki perjalanan aktif lain yang belum di-check-in.');
            }

            $startOdometer = (int) $payload['start_odometer'];
            if ($startOdometer < $vehicle->current_odometer) {
                throw new BookingDomainException(
                    "KM awal ({$startOdometer} km) tidak boleh lebih kecil dari odometer kendaraan saat ini ({$vehicle->current_odometer} km)."
                );
            }

            if ($startOdometer > $vehicle->current_odometer) {
                $vehicle->update(['current_odometer' => $startOdometer]);
            }

            $driver->update(['status' => Driver::STATUS_ON_DUTY]);

            return VehicleLog::create([
                'vehicle_id' => $vehicle->id,
                'booking_id' => $locked->id,
                'recorded_by' => $driverUser->id,
                'log_type' => 'checked_out',
                'odometer_start' => $startOdometer,
                'notes' => isset($payload['notes']) && trim((string) $payload['notes']) !== ''
                    ? trim((string) $payload['notes'])
                    : 'Pengemudi memulai perjalanan (check-out).',
                'logged_at' => Carbon::now($this->appTimezone()),
            ]);
        });
    }

    /**
     * Mencatat penyelesaian perjalanan (check-in) oleh pengemudi melalui Portal Pengemudi,
     * mencatat KM akhir, kondisi kendaraan, biaya operasional, serta menutup transaksi.
     *
     * @param  Booking  $booking  Penugasan perjalanan berstatus approved.
     * @param  User  $driverUser  Akun user pengemudi yang sedang login.
     * @param  array{
     *     end_odometer: int,
     *     fuel_level: string,
     *     condition_status: string,
     *     fuel_cost?: float|int|string|null,
     *     toll_cost?: float|int|string|null,
     *     other_cost?: float|int|string|null,
     *     notes?: string|null
     * }  $payload  Data pengembalian check-in pengemudi.
     * @return VehicleLog
     *
     * @throws BookingDomainException Jika bukan penugasan miliknya atau odometer akhir tidak valid.
     */
    public function checkInTrip(Booking $booking, User $driverUser, array $payload): VehicleLog
    {
        if (! $driverUser->is_active) {
            throw new BookingDomainException('Akun pengemudi Anda sedang tidak aktif.');
        }

        $costs = $this->parseOperationalCosts($payload);

        $log = DB::transaction(function () use ($booking, $driverUser, $payload, $costs): VehicleLog {
            $vehicle = Vehicle::query()->where('id', $booking->vehicle_id)->lockForUpdate()->firstOrFail();
            $locked = Booking::query()->with('checkoutLog')->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->vehicle_id !== $vehicle->id) {
                $vehicle = Vehicle::query()->where('id', $locked->vehicle_id)->lockForUpdate()->firstOrFail();
            }

            if (! $locked->driver_id) {
                throw new BookingDomainException('Transaksi ini tidak menggunakan pengemudi pool.');
            }

            $driver = Driver::query()->where('id', $locked->driver_id)->lockForUpdate()->firstOrFail();

            if ($driver->user_id !== $driverUser->id) {
                throw new BookingDomainException('Anda hanya dapat melakukan check-in pada jadwal penugasan Anda sendiri.');
            }

            if ($locked->status !== Booking::STATUS_APPROVED) {
                throw new BookingDomainException('Hanya perjalanan berstatus approved yang dapat di-check-in.');
            }

            $startOdometer = (int) ($locked->checkoutLog?->odometer_start ?? $vehicle->current_odometer);
            $endOdometer = (int) $payload['end_odometer'];

            if ($endOdometer < $startOdometer) {
                throw new BookingDomainException(
                    "Odometer akhir ({$endOdometer} km) tidak boleh lebih kecil dari odometer awal ({$startOdometer} km)."
                );
            }

            $locked->update(['status' => Booking::STATUS_COMPLETED]);

            $vehicle->update([
                'current_odometer' => max((int) $vehicle->current_odometer, $endOdometer),
                'status' => $payload['condition_status'] === 'major_damage'
                    ? Vehicle::STATUS_MAINTENANCE
                    : $vehicle->status,
            ]);

            $this->releaseDriverAfterTrip($driver, $locked->id);

            return VehicleLog::create([
                'vehicle_id' => $vehicle->id,
                'booking_id' => $locked->id,
                'recorded_by' => $driverUser->id,
                'log_type' => 'returned',
                'odometer_start' => $startOdometer,
                'odometer_end' => $endOdometer,
                'distance_km' => $endOdometer - $startOdometer,
                'fuel_cost' => $costs['fuel_cost'],
                'toll_cost' => $costs['toll_cost'],
                'other_cost' => $costs['other_cost'],
                'fuel_level' => $payload['fuel_level'],
                'condition_status' => $payload['condition_status'],
                'notes' => isset($payload['notes']) && trim((string) $payload['notes']) !== ''
                    ? trim((string) $payload['notes'])
                    : 'Check-in selesai melalui Portal Pengemudi.',
                'logged_at' => Carbon::now($this->appTimezone()),
            ]);
        });

        $this->dispatchReturnNotifications($booking->fresh(['user', 'vehicle']) ?? $booking, $log);

        return $log;
    }

    /**
     * Mencatat pengembalian kendaraan oleh Administrator, memperbarui odometer terakhir
     * dan biaya perjalanan (fuel_cost, toll_cost, other_cost), serta menyelesaikan booking.
     *
     * @param  Booking  $booking  Peminjaman berstatus approved yang dikembalikan.
     * @param  User  $admin  Administrator yang mencatat pengembalian.
     * @param  array{
     *     end_odometer: int,
     *     fuel_level: string,
     *     condition_status: string,
     *     fuel_cost?: float|int|string|null,
     *     toll_cost?: float|int|string|null,
     *     other_cost?: float|int|string|null,
     *     notes?: string|null
     * }  $payload  Data kondisi, odometer, dan biaya perjalanan.
     * @return VehicleLog
     *
     * @throws BookingDomainException Jika status bukan approved, cabang tidak sesuai, atau odometer tidak valid.
     */
    public function recordReturn(Booking $booking, User $admin, array $payload): VehicleLog
    {
        $costs = $this->parseOperationalCosts($payload);

        $log = DB::transaction(function () use ($booking, $admin, $payload, $costs): VehicleLog {
            $vehicle = Vehicle::query()->where('id', $booking->vehicle_id)->lockForUpdate()->firstOrFail();
            $locked = Booking::query()->with('checkoutLog')->where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->vehicle_id !== $vehicle->id) {
                $vehicle = Vehicle::query()->where('id', $locked->vehicle_id)->lockForUpdate()->firstOrFail();
            }

            $this->assertBranchAdminAuthority($locked->branch_id, $admin);

            if ($locked->status !== Booking::STATUS_APPROVED) {
                throw new BookingDomainException('Hanya peminjaman berstatus approved yang dapat dikembalikan.');
            }

            $startOdometer = (int) ($locked->checkoutLog?->odometer_start ?? $vehicle->current_odometer);
            $endOdometer = (int) $payload['end_odometer'];

            if ($endOdometer < $startOdometer) {
                throw new BookingDomainException(
                    "Odometer akhir ({$endOdometer} km) tidak boleh lebih kecil dari odometer awal ({$startOdometer} km)."
                );
            }

            $locked->update(['status' => Booking::STATUS_COMPLETED]);

            $vehicle->update([
                'current_odometer' => max((int) $vehicle->current_odometer, $endOdometer),
                'status' => $payload['condition_status'] === 'major_damage'
                    ? Vehicle::STATUS_MAINTENANCE
                    : $vehicle->status,
            ]);

            if ($locked->driver_id !== null) {
                $driver = Driver::query()->where('id', $locked->driver_id)->lockForUpdate()->first();
                if ($driver) {
                    $this->releaseDriverAfterTrip($driver, $locked->id);
                }
            }

            return VehicleLog::create([
                'vehicle_id' => $vehicle->id,
                'booking_id' => $locked->id,
                'recorded_by' => $admin->id,
                'log_type' => 'returned',
                'odometer_start' => $startOdometer,
                'odometer_end' => $endOdometer,
                'distance_km' => $endOdometer - $startOdometer,
                'fuel_cost' => $costs['fuel_cost'],
                'toll_cost' => $costs['toll_cost'],
                'other_cost' => $costs['other_cost'],
                'fuel_level' => $payload['fuel_level'],
                'condition_status' => $payload['condition_status'],
                'notes' => isset($payload['notes']) && trim((string) $payload['notes']) !== ''
                    ? trim((string) $payload['notes'])
                    : null,
                'logged_at' => Carbon::now($this->appTimezone()),
            ]);
        });

        $this->dispatchReturnNotifications($booking->fresh(['user', 'vehicle']) ?? $booking, $log);

        return $log;
    }

    /**
     * Mencatat riwayat perawatan berkala kendaraan dan memperbarui last_service_odometer.
     *
     * @param  Vehicle  $vehicle  Kendaraan yang diservis.
     * @param  User  $admin  Administrator pencatat.
     * @param  array{
     *     service_date: string,
     *     odometer_at_service: int,
     *     description: string,
     *     cost: float|int|string,
     *     restore_available?: bool
     * }  $payload  Data servis berkala.
     * @return MaintenanceRecord
     *
     * @throws BookingDomainException Jika cabang tidak sesuai atau data odometer tidak valid.
     */
    public function recordMaintenance(Vehicle $vehicle, User $admin, array $payload): MaintenanceRecord
    {
        $description = trim((string) ($payload['description'] ?? ''));
        if ($description === '') {
            throw new BookingDomainException('Rincian pekerjaan servis wajib diisi.');
        }

        $cost = (float) ($payload['cost'] ?? 0);
        if ($cost < 0) {
            throw new BookingDomainException('Biaya servis tidak boleh bernilai negatif.');
        }

        return DB::transaction(function () use ($vehicle, $admin, $payload, $description, $cost): MaintenanceRecord {
            $lockedVehicle = Vehicle::query()->where('id', $vehicle->id)->lockForUpdate()->firstOrFail();
            $this->assertBranchAdminAuthority($lockedVehicle->branch_id, $admin);

            $serviceOdometer = (int) $payload['odometer_at_service'];
            $previousOdometer = (int) $lockedVehicle->current_odometer;

            if ($serviceOdometer < (int) ($lockedVehicle->last_service_odometer ?? 0)) {
                throw new BookingDomainException(
                    'Odometer saat servis tidak boleh lebih kecil dari catatan servis terakhir.'
                );
            }

            $record = MaintenanceRecord::create([
                'vehicle_id' => $lockedVehicle->id,
                'service_date' => $payload['service_date'],
                'odometer_at_service' => $serviceOdometer,
                'description' => $description,
                'cost' => $cost,
                'recorded_by' => $admin->id,
            ]);

            $newOdometer = max($previousOdometer, $serviceOdometer);
            $restoreAvailable = ! empty($payload['restore_available'])
                && $lockedVehicle->status !== Vehicle::STATUS_INACTIVE;

            $lockedVehicle->update([
                'last_service_odometer' => $serviceOdometer,
                'current_odometer' => $newOdometer,
                'status' => $restoreAvailable
                    ? Vehicle::STATUS_AVAILABLE
                    : $lockedVehicle->status,
            ]);

            VehicleLog::create([
                'vehicle_id' => $lockedVehicle->id,
                'booking_id' => null,
                'recorded_by' => $admin->id,
                'log_type' => 'maintenance',
                'odometer_start' => $previousOdometer,
                'odometer_end' => $newOdometer,
                'distance_km' => 0,
                'notes' => 'Servis berkala: '.$description,
                'logged_at' => Carbon::now($this->appTimezone()),
            ]);

            return $record;
        });
    }

    /**
     * Menghitung persentase utilisasi kendaraan berdasarkan total jam terpakai.
     *
     * @param  float  $usedHours  Total jam pemakaian aktual dalam periode.
     * @param  float  $availableHours  Total jam operasional tersedia (default 220 jam/bulan).
     * @return float
     */
    public function calculateUtilizationPercentage(
        float $usedHours,
        float $availableHours = self::MONTHLY_STANDARD_HOURS
    ): float {
        return $this->reportingService->calculateUtilizationPercentage($usedHours, $availableHours);
    }

    /**
     * Menghitung Cost per KM secara presisi.
     *
     * @param  float  $totalCost  Total biaya (Rp).
     * @param  int|float  $totalDistanceKm  Total jarak tempuh (KM).
     * @return float
     */
    public function calculateCostPerKm(float $totalCost, int|float $totalDistanceKm): float
    {
        return $this->reportingService->calculateCostPerKm($totalCost, $totalDistanceKm);
    }

    /**
     * Menentukan badge rekomendasi utilisasi otomatis.
     *
     * @param  float  $utilizationPercent  Persentase utilisasi.
     * @return string
     */
    public function getUtilizationRecommendation(float $utilizationPercent): string
    {
        return $this->reportingService->getUtilizationRecommendation($utilizationPercent);
    }

    /**
     * Menyusun laporan pemakaian dan Cost per KM per divisi.
     *
     * @param  Carbon  $monthStart  Awal bulan laporan.
     * @param  Carbon  $monthEnd  Awal bulan berikutnya (eksklusif).
     * @param  int|null  $branchId  Filter cabang opsional.
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getDivisionUsageReport(
        Carbon $monthStart,
        Carbon $monthEnd,
        ?int $branchId = null
    ): SupportCollection {
        return $this->reportingService->getDivisionUsageReport($monthStart, $monthEnd, $branchId);
    }

    /**
     * Menyusun laporan utilisasi bulanan, Cost per KM, dan rekomendasi per kendaraan.
     *
     * @param  Carbon  $monthStart  Awal bulan laporan.
     * @param  Carbon  $monthEnd  Awal bulan berikutnya (eksklusif).
     * @param  float  $availableHours  Kapasitas jam operasional bulanan.
     * @param  int|null  $branchId  Filter cabang opsional.
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getMonthlyUtilizationReport(
        Carbon $monthStart,
        Carbon $monthEnd,
        float $availableHours = self::MONTHLY_STANDARD_HOURS,
        ?int $branchId = null
    ): SupportCollection {
        return $this->reportingService->getMonthlyUtilizationReport(
            $monthStart,
            $monthEnd,
            $availableHours,
            $branchId
        );
    }

    /**
     * Menyusun laporan perbandingan utilisasi dan biaya lintas cabang untuk super_admin.
     *
     * @param  Carbon  $monthStart  Awal bulan laporan.
     * @param  Carbon  $monthEnd  Awal bulan berikutnya (eksklusif).
     * @param  float  $availableHours  Kapasitas jam operasional bulanan per unit.
     * @param  SupportCollection<int, array<string, mixed>>|null  $precomputedVehicleReport  Laporan utilisasi
     *         seluruh kendaraan yang sudah dihitung (opsional, menghindari query ulang).
     * @param  Collection<int, \App\Models\Branch>|null  $branches  Cabang yang sudah dimuat (opsional).
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getBranchComparisonReport(
        Carbon $monthStart,
        Carbon $monthEnd,
        float $availableHours = self::MONTHLY_STANDARD_HOURS,
        ?SupportCollection $precomputedVehicleReport = null,
        ?Collection $branches = null
    ): SupportCollection {
        return $this->reportingService->getBranchComparisonReport(
            $monthStart,
            $monthEnd,
            $availableHours,
            $precomputedVehicleReport,
            $branches
        );
    }

    /**
     * Mengambil daftar peringatan perawatan preventif odometer & dokumen jatuh tempo.
     *
     * @param  int|null  $branchId  Filter cabang opsional.
     * @param  Carbon|null  $referenceDate  Tanggal acuan pengecekan.
     * @param  Collection<int, Vehicle>|null  $preloadedVehicles  Kendaraan yang sudah dimuat (opsional).
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getMaintenanceAndDocumentAlerts(
        ?int $branchId = null,
        ?Carbon $referenceDate = null,
        ?Collection $preloadedVehicles = null
    ): SupportCollection {
        return $this->reportingService->getMaintenanceAndDocumentAlerts($branchId, $referenceDate, 30, $preloadedVehicles);
    }

    /**
     * Memastikan Kepala Divisi memiliki otoritas atas divisi dan cabang peminjaman.
     *
     * @param  Booking  $booking  Transaksi target.
     * @param  User  $divisionHead  Pejabat yang memproses.
     * @return void
     *
     * @throws BookingDomainException Jika tidak berwenang.
     */
    private function assertDivisionHeadAuthority(Booking $booking, User $divisionHead): void
    {
        if (! $divisionHead->is_active) {
            throw new BookingDomainException('Akun Anda sedang tidak aktif dan tidak berwenang memproses aksi ini.');
        }

        if (! $divisionHead->isDivisionHead() && ! $divisionHead->isSuperAdmin()) {
            throw new BookingDomainException('Hanya Kepala Divisi yang berwenang memproses persetujuan tahap ini.');
        }

        if (! $divisionHead->isSuperAdmin() && $divisionHead->division_id !== $booking->division_id) {
            throw new BookingDomainException('Anda hanya dapat menyetujui pengajuan dari divisi Anda sendiri.');
        }

        if (
            ! $divisionHead->isSuperAdmin()
            && $divisionHead->branch_id !== null
            && $booking->branch_id !== null
            && $divisionHead->branch_id !== $booking->branch_id
        ) {
            throw new BookingDomainException('Anda hanya dapat memproses pengajuan dari cabang Anda sendiri.');
        }
    }

    /**
     * Memastikan Admin Cabang aktif dan hanya memproses entitas di cabangnya sendiri (kecuali Super Admin).
     *
     * @param  int|null  $entityBranchId  ID cabang transaksi atau kendaraan.
     * @param  User  $admin  Administrator yang memproses.
     * @return void
     *
     * @throws BookingDomainException Jika admin tidak aktif atau berasal dari cabang berbeda.
     */
    private function assertBranchAdminAuthority(?int $entityBranchId, User $admin): void
    {
        if (! $admin->is_active) {
            throw new BookingDomainException('Akun Administrator Anda sedang tidak aktif.');
        }

        if (! $admin->isAdmin()) {
            throw new BookingDomainException('Hanya Administrator Armada yang berwenang memproses aksi ini.');
        }

        if (
            ! $admin->isSuperAdmin()
            && $admin->branch_id !== null
            && $entityBranchId !== null
            && $admin->branch_id !== $entityBranchId
        ) {
            throw new BookingDomainException('Anda tidak berwenang memproses data milik cabang lain.');
        }
    }

    /**
     * Mengembalikan status pengemudi ke available hanya bila saat ini on_duty
     * dan tidak memiliki penugasan aktif lain yang sudah check-out.
     */
    private function releaseDriverAfterTrip(Driver $driver, int $completedBookingId): void
    {
        if ($driver->status !== Driver::STATUS_ON_DUTY) {
            return;
        }

        $hasOtherActiveTrip = Booking::query()
            ->where('driver_id', $driver->id)
            ->where('id', '!=', $completedBookingId)
            ->where('status', Booking::STATUS_APPROVED)
            ->whereHas('checkoutLog')
            ->exists();

        if (! $hasOtherActiveTrip) {
            $driver->update(['status' => Driver::STATUS_AVAILABLE]);
        }
    }

    /**
     * Memvalidasi biaya operasional perjalanan agar tidak bernilai negatif.
     *
     * @param  array<string, mixed>  $payload
     * @return array{fuel_cost: float, toll_cost: float, other_cost: float}
     */
    private function parseOperationalCosts(array $payload): array
    {
        $fuelCost = (float) ($payload['fuel_cost'] ?? 0);
        $tollCost = (float) ($payload['toll_cost'] ?? 0);
        $otherCost = (float) ($payload['other_cost'] ?? 0);

        if ($fuelCost < 0 || $tollCost < 0 || $otherCost < 0) {
            throw new BookingDomainException('Biaya operasional perjalanan tidak boleh bernilai negatif.');
        }

        return [
            'fuel_cost' => $fuelCost,
            'toll_cost' => $tollCost,
            'other_cost' => $otherCost,
        ];
    }

    /**
     * Mengembalikan timezone aplikasi secara aman baik di runtime Laravel maupun unit test standalone.
     */
    private function appTimezone(): string
    {
        if (function_exists('app') && app()->bound('config')) {
            return (string) app('config')->get('app.timezone', 'Asia/Jakarta');
        }

        return date_default_timezone_get() ?: 'Asia/Jakarta';
    }

    /**
     * Mengirimkan notifikasi saat pengajuan baru berhasil dibuat (ke Kadiv atau Admin Cabang).
     *
     * @param  Booking  $booking  Transaksi baru.
     * @return void
     */
    private function dispatchCreationNotifications(Booking $booking): void
    {
        if ($booking->status === Booking::STATUS_PENDING_HEAD_APPROVAL) {
            $heads = User::query()
                ->where('role', User::ROLE_DIVISION_HEAD)
                ->where('division_id', $booking->division_id)
                ->where('is_active', true)
                ->when($booking->branch_id !== null, function ($query) use ($booking): void {
                    $query->where(function ($sub) use ($booking): void {
                        $sub->where('branch_id', $booking->branch_id)->orWhereNull('branch_id');
                    });
                })
                ->get();

            foreach ($heads as $head) {
                $this->notifySafe(
                    $head,
                    new BookingStatusNotification(
                        $booking,
                        'awaiting_head',
                        'Menunggu Persetujuan Kepala Divisi',
                        "Pengajuan {$booking->booking_code} oleh {$booking->user?->name} ke {$booking->destination} memerlukan persetujuan tahap 1."
                    )
                );
            }

            return;
        }

        $admins = $this->resolveBranchAdmins($booking->branch_id);
        foreach ($admins as $admin) {
            $this->notifySafe(
                $admin,
                new BookingStatusNotification(
                    $booking,
                    'submitted',
                    'Pengajuan Peminjaman Baru Masuk',
                    "Pengajuan baru {$booking->booking_code} oleh {$booking->user?->name} menunggu persetujuan Admin Armada."
                )
            );
        }
    }

    /**
     * Mengirimkan notifikasi setelah Kepala Divisi menyetujui tahap 1.
     *
     * @param  Booking  $booking  Transaksi yang telah disetujui Kadiv.
     * @return void
     */
    private function dispatchDivisionHeadApprovedNotifications(Booking $booking): void
    {
        $this->notifySafe(
            $booking->user,
            new BookingStatusNotification(
                $booking,
                'head_approved',
                'Disetujui Kepala Divisi',
                "Pengajuan {$booking->booking_code} telah disetujui Kepala Divisi dan diteruskan ke Admin Armada."
            )
        );

        foreach ($this->resolveBranchAdmins($booking->branch_id) as $admin) {
            $this->notifySafe(
                $admin,
                new BookingStatusNotification(
                    $booking,
                    'pending_admin',
                    'Antrean Persetujuan Tahap Akhir',
                    "Pengajuan {$booking->booking_code} telah disetujui Kepala Divisi dan menunggu persetujuan Admin Armada."
                )
            );
        }
    }

    /**
     * Mengirimkan notifikasi ketika kendaraan selesai dikembalikan.
     *
     * @param  Booking  $booking  Transaksi peminjaman yang selesai.
     * @param  VehicleLog  $log  Catatan pengembalian odometer.
     * @return void
     */
    private function dispatchReturnNotifications(Booking $booking, VehicleLog $log): void
    {
        $plate = $booking->vehicle?->plate_number ?? '-';

        $this->notifySafe(
            $booking->user,
            new BookingStatusNotification(
                $booking,
                'returned',
                'Kendaraan Telah Dikembalikan',
                "Pengembalian unit {$plate} ({$booking->booking_code}) tercatat dengan jarak tempuh {$log->distance_km} km."
            )
        );

        foreach ($this->resolveBranchAdmins($booking->branch_id) as $admin) {
            if ($admin->id === $log->recorded_by) {
                continue;
            }

            $this->notifySafe(
                $admin,
                new BookingStatusNotification(
                    $booking,
                    'returned',
                    'Kendaraan Dikembalikan',
                    "Unit {$plate} ({$booking->booking_code}) telah dikembalikan (jarak {$log->distance_km} km)."
                )
            );
        }
    }

    /**
     * Mengambil daftar administrator aktif yang bertanggung jawab atas suatu cabang.
     *
     * @param  int|null  $branchId  ID cabang transaksi.
     * @return Collection<int, User>
     */
    private function resolveBranchAdmins(?int $branchId): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->where(function ($query) use ($branchId): void {
                $query->where('role', User::ROLE_SUPER_ADMIN)
                    ->orWhere(function ($sub) use ($branchId): void {
                        $sub->where('role', User::ROLE_ADMIN);
                        if ($branchId !== null) {
                            $sub->where(function ($b) use ($branchId): void {
                                $b->where('branch_id', $branchId)->orWhereNull('branch_id');
                            });
                        }
                    });
            })
            ->get();
    }

    /**
     * Mengirimkan notifikasi secara aman tanpa menggagalkan transaksi utama bila kanal gagal.
     *
     * @param  User|null  $recipient  Penerima notifikasi.
     * @param  BookingStatusNotification  $notification  Objek notifikasi.
     * @return void
     */
    private function notifySafe(?User $recipient, BookingStatusNotification $notification): void
    {
        if (! $recipient || ! $recipient->is_active) {
            return;
        }

        try {
            $recipient->notify($notification);
        } catch (Throwable) {
            // Jangan gagalkan transaksi yang telah commit apabila terjadi kendala notifikasi
        }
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
