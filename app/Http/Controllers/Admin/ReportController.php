<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * @param  BookingService  $bookingService  Layanan pelaporan utilisasi armada.
     */
    public function __construct(private readonly BookingService $bookingService)
    {
    }

    /**
     * Mengekspor laporan pemakaian per divisi dan utilisasi armada ke format CSV
     * dengan perlindungan anti CSV Formula Injection.
     *
     * @param  Request  $request  Request berisi parameter bulan (YYYY-MM).
     * @return StreamedResponse
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $selectedMonth = $request->query('month', Carbon::now()->format('Y-m'));
        $monthStart = Carbon::createFromFormat('Y-m-d', $selectedMonth.'-01')->startOfMonth();
        $monthEnd = $monthStart->copy()->addMonth();

        $divisionReport = $this->bookingService->getDivisionUsageReport($monthStart, $monthEnd);
        $utilizationReport = $this->bookingService->getMonthlyUtilizationReport($monthStart, $monthEnd);

        return response()->streamDownload(function () use ($divisionReport, $utilizationReport): void {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['LAPORAN PEMAKAIAN PER DIVISI']);
            fputcsv($out, ['Kode Divisi', 'Nama Divisi', 'Total Peminjaman', 'Total Durasi (Jam)', 'Total Jarak (KM)']);
            foreach ($divisionReport as $row) {
                fputcsv($out, [
                    $this->sanitizeCsvCell($row['division_code']),
                    $this->sanitizeCsvCell($row['division_name']),
                    $row['total_bookings'],
                    $row['total_hours'],
                    $row['total_distance_km'],
                ]);
            }

            fputcsv($out, []);
            fputcsv($out, ['LAPORAN UTILISASI ARMADA']);
            fputcsv($out, ['No. Polisi', 'Kendaraan', 'Jenis', 'Status', 'Frekuensi', 'Jam Terpakai', 'Utilisasi (%)']);
            foreach ($utilizationReport as $row) {
                fputcsv($out, [
                    $this->sanitizeCsvCell($row['plate_number']),
                    $this->sanitizeCsvCell($row['vehicle_name']),
                    $this->sanitizeCsvCell($row['type']),
                    $this->sanitizeCsvCell($row['status']),
                    $row['usage_count'],
                    $row['used_hours'],
                    $row['utilization_percent'],
                ]);
            }

            fclose($out);
        }, "laporan-armada-{$selectedMonth}.csv", ['Content-Type' => 'text/csv']);
    }

    /**
     * Menetralkan karakter pemicu formula spreadsheet (CSV Formula Injection).
     *
     * @param  mixed  $value  Nilai sel yang akan ditulis ke CSV.
     * @return string
     */
    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) $value;

        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@'], true)) {
            return "'".$str;
        }

        return $str;
    }
}
