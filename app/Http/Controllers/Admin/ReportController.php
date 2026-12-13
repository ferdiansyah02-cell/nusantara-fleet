<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BookingService;
use App\Services\ReportingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * @param  BookingService  $bookingService  Layanan pelaporan utilisasi armada.
     * @param  ReportingService  $reportingService  Layanan analitik Cost per KM & sanitasi CSV.
     */
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly ReportingService $reportingService
    ) {
    }

    /**
     * Mengekspor laporan pemakaian per divisi, utilisasi armada + Cost per KM,
     * serta perbandingan cabang ke format CSV dengan perlindungan anti CSV Formula Injection.
     *
     * @param  Request  $request  Request berisi parameter bulan (YYYY-MM) dan branch_id opsional.
     * @return StreamedResponse
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $rawMonth = $request->query('month');
        $selectedMonth = Carbon::now()->format('Y-m');
        if (is_string($rawMonth) && preg_match('/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', trim($rawMonth)) === 1) {
            $parsedMonth = Carbon::createFromFormat('!Y-m-d', trim($rawMonth).'-01');
            if ($parsedMonth !== false) {
                $selectedMonth = $parsedMonth->format('Y-m');
            }
        }
        $monthStart = Carbon::createFromFormat('!Y-m-d', $selectedMonth.'-01')->startOfMonth();
        $monthEnd = $monthStart->copy()->addMonth();

        $rawBranchId = $request->query('branch_id');
        $requestedBranchId = (is_scalar($rawBranchId) && preg_match('/^[1-9]\d*$/', trim((string) $rawBranchId)) === 1)
            ? (int) trim((string) $rawBranchId)
            : null;
        $effectiveBranchId = $user->effectiveBranchId($requestedBranchId);

        $divisionReport = $this->bookingService->getDivisionUsageReport($monthStart, $monthEnd, $effectiveBranchId);
        $utilizationReport = $this->bookingService->getMonthlyUtilizationReport(
            $monthStart,
            $monthEnd,
            BookingService::MONTHLY_STANDARD_HOURS,
            $effectiveBranchId
        );
        $branchComparison = ($user->isSuperAdmin() && $effectiveBranchId === null)
            ? $this->bookingService->getBranchComparisonReport(
                $monthStart,
                $monthEnd,
                BookingService::MONTHLY_STANDARD_HOURS,
                $utilizationReport
            )
            : collect();

        return response()->streamDownload(function () use ($divisionReport, $utilizationReport, $branchComparison): void {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['LAPORAN PEMAKAIAN & COST PER KM PER DIVISI']);
            fputcsv($out, [
                'Kode Divisi',
                'Nama Divisi',
                'Total Peminjaman',
                'Total Durasi (Jam)',
                'Total Jarak (KM)',
                'Biaya Operasional (Rp)',
                'Cost per KM (Rp/KM)',
            ]);
            foreach ($divisionReport as $row) {
                fputcsv($out, [
                    $this->reportingService->sanitizeCsvCell($row['division_code']),
                    $this->reportingService->sanitizeCsvCell($row['division_name']),
                    $row['total_bookings'],
                    $row['total_hours'],
                    $row['total_distance_km'],
                    $row['total_operational_cost'],
                    $row['cost_per_km'],
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['LAPORAN UTILISASI ARMADA & COST PER KM']);
            fputcsv($out, [
                'Cabang',
                'No. Polisi',
                'Kendaraan',
                'Jenis',
                'Status',
                'Frekuensi',
                'Jam Terpakai',
                'Utilisasi (%)',
                'Rekomendasi',
                'Jarak (KM)',
                'Biaya Operasional (Rp)',
                'Biaya Servis (Rp)',
                'Total Biaya (Rp)',
                'Cost per KM (Rp/KM)',
            ]);
            foreach ($utilizationReport as $row) {
                fputcsv($out, [
                    $this->reportingService->sanitizeCsvCell($row['branch_code']),
                    $this->reportingService->sanitizeCsvCell($row['plate_number']),
                    $this->reportingService->sanitizeCsvCell($row['vehicle_name']),
                    $this->reportingService->sanitizeCsvCell($row['type']),
                    $this->reportingService->sanitizeCsvCell($row['status']),
                    $row['usage_count'],
                    $row['used_hours'],
                    $row['utilization_percent'],
                    $this->reportingService->sanitizeCsvCell($row['recommendation']),
                    $row['total_distance_km'],
                    $row['operational_cost'],
                    $row['maintenance_cost'],
                    $row['total_cost'],
                    $row['cost_per_km'],
                ]);
            }

            if ($branchComparison->isNotEmpty()) {
                fputcsv($out, []);
                fputcsv($out, ['PERBANDINGAN UTILISASI LINTAS CABANG']);
                fputcsv($out, [
                    'Kode Cabang',
                    'Nama Cabang',
                    'Kota',
                    'Total Unit',
                    'Total Peminjaman',
                    'Jam Terpakai',
                    'Rata-rata Utilisasi (%)',
                    'Cost per KM (Rp/KM)',
                    'Rekomendasi',
                ]);
                foreach ($branchComparison as $bRow) {
                    fputcsv($out, [
                        $this->reportingService->sanitizeCsvCell($bRow['branch_code']),
                        $this->reportingService->sanitizeCsvCell($bRow['branch_name']),
                        $this->reportingService->sanitizeCsvCell($bRow['city']),
                        $bRow['total_vehicles'],
                        $bRow['total_bookings'],
                        $bRow['used_hours'],
                        $bRow['avg_utilization_percent'],
                        $bRow['cost_per_km'],
                        $this->reportingService->sanitizeCsvCell($bRow['recommendation']),
                    ]);
                }
            }

            fclose($out);
        }, "laporan-armada-{$selectedMonth}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
