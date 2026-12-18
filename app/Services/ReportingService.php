<?php

namespace App\Services;

use App\Exceptions\BookingDomainException;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Division;
use App\Models\MaintenanceRecord;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection as SupportCollection;

class ReportingService
{
    /** Kapasitas jam operasional standar per bulan (22 hari kerja x 10 jam) */
    public const MONTHLY_STANDARD_HOURS = 220.0;

    /** Label rekomendasi keputusan utilisasi otomatis */
    public const RECOMMENDATION_ADD_UNIT = 'Kandidat Tambah Unit';
    public const RECOMMENDATION_OPTIMAL = 'Optimal';
    public const RECOMMENDATION_RELOCATE = 'Kandidat Relokasi Cabang';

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
     * Menghitung rasio Biaya per Kilometer (Cost per KM) secara aman dari pembagian nol.
     *
     * @param  float  $totalCost  Total biaya operasional + perawatan (Rp).
     * @param  int|float  $totalDistanceKm  Total jarak tempuh aktual (KM).
     * @return float  Biaya per kilometer dibulatkan 2 angka desimal.
     *
     * @throws BookingDomainException Jika biaya atau jarak tempuh bernilai negatif.
     */
    public function calculateCostPerKm(float $totalCost, int|float $totalDistanceKm): float
    {
        if ($totalCost < 0) {
            throw new BookingDomainException('Total biaya tidak boleh bernilai negatif.');
        }

        if ($totalDistanceKm < 0) {
            throw new BookingDomainException('Total jarak tempuh tidak boleh bernilai negatif.');
        }

        if ((float) $totalDistanceKm == 0.0) {
            return 0.0;
        }

        return round($totalCost / (float) $totalDistanceKm, 2);
    }

    /**
     * Menentukan rekomendasi keputusan manajemen armada berdasarkan persentase utilisasi:
     * - > 85%: Kandidat Tambah Unit
     * - 25% s.d. 85%: Optimal
     * - < 25%: Kandidat Relokasi Cabang
     *
     * @param  float  $utilizationPercent  Persentase utilisasi bulanan.
     * @return string
     */
    public function getUtilizationRecommendation(float $utilizationPercent): string
    {
        if ($utilizationPercent > 85.0) {
            return self::RECOMMENDATION_ADD_UNIT;
        }

        if ($utilizationPercent >= 25.0) {
            return self::RECOMMENDATION_OPTIMAL;
        }

        return self::RECOMMENDATION_RELOCATE;
    }

    /**
     * Menyusun laporan frekuensi peminjaman, durasi jam, jarak tempuh, dan Cost per KM
     * per divisi (termasuk divisi dengan 0 peminjaman).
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
        $divisions = Division::query()
            ->with(['bookings' => function ($query) use ($monthStart, $monthEnd, $branchId): void {
                $query->whereIn('status', [Booking::STATUS_APPROVED, Booking::STATUS_COMPLETED])
                    ->where('start_time', '>=', $monthStart)
                    ->where('start_time', '<', $monthEnd)
                    ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                    ->with('returnLog');
            }])
            ->orderBy('name')
            ->get();

        return $divisions->map(function (Division $division): array {
            $totalMinutes = $division->bookings->sum(
                fn (Booking $b): int => max(0, (int) $b->start_time->diffInMinutes($b->end_time))
            );
            $totalDistance = $division->bookings->sum(
                fn (Booking $b): int => (int) ($b->returnLog?->distance_km ?? 0)
            );
            $fuelCost = (float) $division->bookings->sum(
                fn (Booking $b): float => (float) ($b->returnLog?->fuel_cost ?? 0)
            );
            $tollCost = (float) $division->bookings->sum(
                fn (Booking $b): float => (float) ($b->returnLog?->toll_cost ?? 0)
            );
            $otherCost = (float) $division->bookings->sum(
                fn (Booking $b): float => (float) ($b->returnLog?->other_cost ?? 0)
            );
            $operationalCost = round($fuelCost + $tollCost + $otherCost, 2);

            return [
                'division_code' => $division->code,
                'division_name' => $division->name,
                'total_bookings' => $division->bookings->count(),
                'total_hours' => round($totalMinutes / 60, 2),
                'total_distance_km' => $totalDistance,
                'fuel_cost' => round($fuelCost, 2),
                'toll_cost' => round($tollCost, 2),
                'other_cost' => round($otherCost, 2),
                'total_operational_cost' => $operationalCost,
                'cost_per_km' => $this->calculateCostPerKm($operationalCost, $totalDistance),
            ];
        })->sortByDesc('total_bookings')->values();
    }

    /**
     * Menyusun laporan utilisasi bulanan per kendaraan, lengkap dengan Cost per KM
     * (biaya operasional perjalanan + perawatan berkala) dan badge rekomendasi keputusan.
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
        $vehicles = Vehicle::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->with([
                'branch',
                'bookings' => function ($query) use ($monthStart, $monthEnd): void {
                    $query->whereIn('status', [Booking::STATUS_APPROVED, Booking::STATUS_COMPLETED])
                        ->where('start_time', '<', $monthEnd)
                        ->where('end_time', '>', $monthStart)
                        ->with('returnLog');
                },
                'maintenanceRecords' => function ($query) use ($monthStart, $monthEnd): void {
                    $query->where('service_date', '>=', $monthStart->toDateString())
                        ->where('service_date', '<', $monthEnd->toDateString());
                },
            ])
            ->orderBy('plate_number')
            ->get();

        return $vehicles->map(function (Vehicle $vehicle) use ($monthStart, $monthEnd, $availableHours): array {
            $totalMinutes = $vehicle->bookings->sum(function (Booking $booking) use ($monthStart, $monthEnd): int {
                $effectiveStart = $booking->start_time->gt($monthStart) ? $booking->start_time : $monthStart;
                $effectiveEnd = $booking->end_time->lt($monthEnd) ? $booking->end_time : $monthEnd;

                return max(0, (int) $effectiveStart->diffInMinutes($effectiveEnd));
            });

            $usedHours = round($totalMinutes / 60, 2);
            $utilizationPercent = $this->calculateUtilizationPercentage($usedHours, $availableHours);

            $totalDistanceKm = (int) $vehicle->bookings->sum(
                fn (Booking $b): int => (int) ($b->returnLog?->distance_km ?? 0)
            );
            $operationalCost = round((float) $vehicle->bookings->sum(
                fn (Booking $b): float => $b->returnLog ? $b->returnLog->totalOperationalCost() : 0.0
            ), 2);
            $maintenanceCost = round((float) $vehicle->maintenanceRecords->sum(
                fn (MaintenanceRecord $m): float => (float) $m->cost
            ), 2);
            $totalCost = round($operationalCost + $maintenanceCost, 2);

            return [
                'vehicle_id' => $vehicle->id,
                'branch_id' => $vehicle->branch_id,
                'branch_code' => $vehicle->branch?->code ?? '-',
                'branch_name' => $vehicle->branch?->name ?? 'Tanpa Cabang',
                'plate_number' => $vehicle->plate_number,
                'vehicle_name' => $vehicle->name,
                'type' => $vehicle->type,
                'status' => $vehicle->status,
                'usage_count' => $vehicle->bookings->count(),
                'used_hours' => $usedHours,
                'utilization_percent' => $utilizationPercent,
                'recommendation' => $this->getUtilizationRecommendation($utilizationPercent),
                'total_distance_km' => $totalDistanceKm,
                'operational_cost' => $operationalCost,
                'maintenance_cost' => $maintenanceCost,
                'total_cost' => $totalCost,
                'cost_per_km' => $this->calculateCostPerKm($totalCost, $totalDistanceKm),
            ];
        })->sortByDesc('utilization_percent')->values();
    }

    /**
     * Menyusun laporan perbandingan kinerja dan utilisasi armada lintas cabang
     * khusus untuk evaluasi manajemen pusat (super_admin).
     *
     * @param  Carbon  $monthStart  Awal bulan laporan.
     * @param  Carbon  $monthEnd  Awal bulan berikutnya (eksklusif).
     * @param  float  $availableHours  Kapasitas jam operasional per unit per bulan.
     * @param  SupportCollection<int, array<string, mixed>>|null  $precomputedVehicleReport  Laporan utilisasi
     *         seluruh kendaraan (tanpa filter cabang) yang sudah dihitung sebelumnya, agar tidak query ulang.
     * @param  EloquentCollection<int, Branch>|null  $branches  Daftar cabang yang sudah dimuat sebelumnya.
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getBranchComparisonReport(
        Carbon $monthStart,
        Carbon $monthEnd,
        float $availableHours = self::MONTHLY_STANDARD_HOURS,
        ?SupportCollection $precomputedVehicleReport = null,
        ?EloquentCollection $branches = null
    ): SupportCollection {
        $branches ??= Branch::query()->orderBy('code')->get();
        $allVehicleReport = $precomputedVehicleReport
            ?? $this->getMonthlyUtilizationReport($monthStart, $monthEnd, $availableHours, null);

        return $branches->map(function (Branch $branch) use ($allVehicleReport): array {
            $branchRows = $allVehicleReport->where('branch_id', $branch->id);
            $vehicleCount = $branchRows->count();
            $avgUtilization = $vehicleCount > 0
                ? round((float) $branchRows->avg('utilization_percent'), 2)
                : 0.0;
            $totalDistance = (int) $branchRows->sum('total_distance_km');
            $totalCost = round((float) $branchRows->sum('total_cost'), 2);

            return [
                'branch_id' => $branch->id,
                'branch_code' => $branch->code,
                'branch_name' => $branch->name,
                'city' => $branch->city,
                'total_vehicles' => $vehicleCount,
                'available_vehicles' => $branchRows->where('status', Vehicle::STATUS_AVAILABLE)->count(),
                'total_bookings' => (int) $branchRows->sum('usage_count'),
                'used_hours' => round((float) $branchRows->sum('used_hours'), 2),
                'total_distance_km' => $totalDistance,
                'total_cost' => $totalCost,
                'cost_per_km' => $this->calculateCostPerKm($totalCost, $totalDistance),
                'avg_utilization_percent' => $avgUtilization,
                'recommendation' => $this->getUtilizationRecommendation($avgUtilization),
            ];
        })->sortByDesc('avg_utilization_percent')->values();
    }

    /**
     * Mengambil daftar peringatan perawatan preventif berbasis odometer serta masa berlaku
     * dokumen (STNK, KIR, Asuransi <= 30 hari) untuk ditampilkan di Dashboard Admin.
     *
     * @param  int|null  $branchId  Filter cabang opsional.
     * @param  Carbon|null  $referenceDate  Tanggal referensi pengecekan.
     * @param  int  $withinDays  Ambang hari peringatan dokumen (default 30 hari).
     * @param  EloquentCollection<int, Vehicle>|null  $preloadedVehicles  Kendaraan (beserta relasi branch)
     *         yang sudah dimuat sebelumnya dengan filter cabang yang sama, agar tidak query ulang.
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function getMaintenanceAndDocumentAlerts(
        ?int $branchId = null,
        ?Carbon $referenceDate = null,
        int $withinDays = 30,
        ?EloquentCollection $preloadedVehicles = null
    ): SupportCollection {
        $vehicles = $preloadedVehicles !== null
            ? $preloadedVehicles->sortBy('plate_number')->values()
            : Vehicle::query()
                ->with('branch')
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->orderBy('plate_number')
                ->get();

        $alerts = [];

        foreach ($vehicles as $vehicle) {
            $isServiceDue = $vehicle->isServiceDue();
            $expiringDocs = $vehicle->expiringDocuments($referenceDate, $withinDays);

            if (! $isServiceDue && empty($expiringDocs)) {
                continue;
            }

            $hasExpiredDoc = collect($expiringDocs)->contains(fn (array $d): bool => $d['is_expired']);
            $severity = ($hasExpiredDoc || $isServiceDue) ? 'critical' : 'warning';

            $alerts[] = [
                'vehicle_id' => $vehicle->id,
                'plate_number' => $vehicle->plate_number,
                'vehicle_name' => $vehicle->name,
                'type' => $vehicle->type,
                'status' => $vehicle->status,
                'branch_code' => $vehicle->branch?->code ?? '-',
                'current_odometer' => $vehicle->current_odometer,
                'last_service_odometer' => $vehicle->last_service_odometer ?? 0,
                'service_interval_km' => $vehicle->service_interval_km ?: 10000,
                'km_since_service' => $vehicle->kmSinceLastService(),
                'is_service_due' => $isServiceDue,
                'expiring_documents' => $expiringDocs,
                'severity' => $severity,
            ];
        }

        return collect($alerts);
    }

    /**
     * Menetralkan karakter pemicu formula spreadsheet (CSV Formula Injection).
     *
     * @param  mixed  $value  Nilai sel yang akan ditulis ke CSV.
     * @return string
     */
    public function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) $value;

        if ($str === '') {
            return '';
        }

        if (in_array($str[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            return "'".$str;
        }

        $trimmed = ltrim($str, " \t\r\n");
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'".$str;
        }

        return $str;
    }
}
