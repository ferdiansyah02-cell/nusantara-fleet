<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BookingDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveBookingRequest;
use App\Http\Requests\RejectBookingRequest;
use App\Http\Requests\StoreVehicleReturnRequest;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingManagementController extends Controller
{
    /** Jumlah transaksi per halaman pada tabel dashboard admin */
    public const BOOKINGS_PER_PAGE = 20;

    /**
     * @param  BookingService  $bookingService  Layanan bisnis peminjaman dan pelaporan.
     */
    public function __construct(private readonly BookingService $bookingService)
    {
    }

    /**
     * Menampilkan dashboard admin: antrean persetujuan, pengembalian odometer,
     * peringatan perawatan & dokumen, analitik Cost per KM, master armada & pengemudi,
     * serta perbandingan utilisasi lintas cabang (khusus super_admin).
     *
     * @param  Request  $request  Request dengan filter bulan (YYYY-MM) dan branch_id opsional.
     * @return View
     */
    public function index(Request $request): View
    {
        $user = $request->user()->loadMissing('branch:id,code,name');
        $selectedMonth = $this->resolveMonthParam($request->query('month'));
        $monthStart = Carbon::createFromFormat('!Y-m-d', $selectedMonth.'-01')->startOfMonth();
        $monthEnd = $monthStart->copy()->addMonth();

        $requestedBranchId = $this->resolveBranchIdParam($request->query('branch_id'));
        $effectiveBranchId = $user->effectiveBranchId($requestedBranchId);

        // Ringkasan jumlah per status via satu query agregat (akurat lintas seluruh halaman)
        $statusCounts = Booking::query()
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $bookingStats = [
            'actionable_pending' => (int) ($statusCounts['pending'] ?? 0) + (int) ($statusCounts['pending_admin_approval'] ?? 0),
            'head_pending' => (int) ($statusCounts['pending_head_approval'] ?? 0),
            'approved' => (int) ($statusCounts['approved'] ?? 0),
            'completed' => (int) ($statusCounts['completed'] ?? 0),
            'total' => (int) $statusCounts->sum(),
        ];

        // Antrean aktif selalu tampil lebih dulu (urutan CASE) dengan pagination agar respons cepat
        $bookings = Booking::query()
            ->select([
                'id', 'booking_code', 'branch_id', 'user_id', 'division_id', 'vehicle_id',
                'driver_id', 'driver_name', 'start_time', 'end_time', 'destination', 'status',
            ])
            ->with([
                'user:id,name',
                'division:id,code,name',
                'vehicle:id,plate_number,name,current_odometer',
                'branch:id,code,city',
                'checkoutLog:id,booking_id,odometer_start',
                'returnLog:id,booking_id,distance_km,fuel_cost,toll_cost,other_cost',
            ])
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->orderByRaw("CASE status
                WHEN 'pending' THEN 1
                WHEN 'pending_admin_approval' THEN 2
                WHEN 'pending_head_approval' THEN 3
                WHEN 'approved' THEN 4
                WHEN 'completed' THEN 5
                WHEN 'rejected' THEN 6
                WHEN 'cancelled' THEN 7
                ELSE 8 END")
            ->orderByDesc('start_time')
            ->paginate(self::BOOKINGS_PER_PAGE)
            ->appends($request->except(['page', 'tab', '_tab']));

        $vehicles = Vehicle::query()
            ->select([
                'id', 'branch_id', 'plate_number', 'name', 'type', 'brand', 'year', 'capacity',
                'status', 'current_odometer', 'last_service_odometer', 'service_interval_km',
                'stnk_expiry', 'kir_expiry', 'insurance_expiry',
            ])
            ->with('branch:id,code,city')
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->orderBy('type')
            ->orderBy('plate_number')
            ->get();

        $drivers = Driver::query()
            ->select(['id', 'user_id', 'branch_id', 'license_number', 'license_type', 'license_expiry', 'status'])
            ->with(['user:id,employee_code,name,email', 'branch:id,code'])
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->orderBy('license_type')
            ->get();

        $branches = Branch::query()->select(['id', 'code', 'name', 'city'])->orderBy('code')->get();
        $divisions = Division::query()->select(['id', 'code', 'name'])->orderBy('name')->get();

        $divisionReport = $this->bookingService->getDivisionUsageReport($monthStart, $monthEnd, $effectiveBranchId);
        $utilizationReport = $this->bookingService->getMonthlyUtilizationReport(
            $monthStart,
            $monthEnd,
            BookingService::MONTHLY_STANDARD_HOURS,
            $effectiveBranchId
        );

        // Gunakan ulang koleksi kendaraan yang sudah dimuat (hemat 1 round-trip ke database)
        $maintenanceAlerts = $this->bookingService->getMaintenanceAndDocumentAlerts(
            $effectiveBranchId,
            null,
            $vehicles
        );

        // Bila super_admin melihat seluruh cabang, laporan utilisasi di atas sudah mencakup
        // semua kendaraan sehingga dapat dipakai ulang untuk perbandingan cabang.
        $branchComparisonReport = $user->isSuperAdmin()
            ? $this->bookingService->getBranchComparisonReport(
                $monthStart,
                $monthEnd,
                BookingService::MONTHLY_STANDARD_HOURS,
                $effectiveBranchId === null ? $utilizationReport : null,
                $branches
            )
            : collect();

        return view('admin.dashboard', [
            'selectedMonth' => $selectedMonth,
            'selectedBranchId' => $effectiveBranchId,
            'branches' => $branches,
            'divisions' => $divisions,
            'bookings' => $bookings,
            'bookingStats' => $bookingStats,
            'vehicles' => $vehicles,
            'drivers' => $drivers,
            'divisionReport' => $divisionReport,
            'utilizationReport' => $utilizationReport,
            'maintenanceAlerts' => $maintenanceAlerts,
            'branchComparisonReport' => $branchComparisonReport,
        ]);
    }

    /**
     * Menyetujui pengajuan peminjaman kendaraan tahap akhir.
     *
     * @param  ApproveBookingRequest  $request  Request tervalidasi.
     * @param  Booking  $booking  Transaksi peminjaman target.
     * @return RedirectResponse
     */
    public function approve(ApproveBookingRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookingService->approveBooking(
                $booking,
                $request->user(),
                $request->validated('notes')
            );

            return back()->with('success', "Pengajuan {$booking->booking_code} telah disetujui.");
        } catch (BookingDomainException $e) {
            return back()->withErrors(['admin' => $e->getMessage()]);
        }
    }

    /**
     * Menolak pengajuan peminjaman kendaraan dengan alasan wajib.
     *
     * @param  RejectBookingRequest  $request  Request tervalidasi berisi rejection_reason.
     * @param  Booking  $booking  Transaksi peminjaman target.
     * @return RedirectResponse
     */
    public function reject(RejectBookingRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookingService->rejectBooking(
                $booking,
                $request->user(),
                $request->validated('rejection_reason')
            );

            return back()->with('success', "Pengajuan {$booking->booking_code} telah ditolak.");
        } catch (BookingDomainException $e) {
            return back()->withErrors(['admin' => $e->getMessage()]);
        }
    }

    /**
     * Mencatat pengembalian kendaraan beserta odometer akhir, kondisi, dan biaya perjalanan.
     *
     * @param  StoreVehicleReturnRequest  $request  Request tervalidasi.
     * @param  Booking  $booking  Transaksi yang diselesaikan.
     * @return RedirectResponse
     */
    public function recordReturn(StoreVehicleReturnRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $log = $this->bookingService->recordReturn($booking, $request->user(), $request->validated());

            return back()->with(
                'success',
                "Pengembalian {$booking->booking_code} tercatat (jarak tempuh {$log->distance_km} km)."
            );
        } catch (BookingDomainException $e) {
            return back()->withErrors(['admin' => $e->getMessage()]);
        }
    }

    private function resolveMonthParam(mixed $rawMonth): string
    {
        if (is_scalar($rawMonth) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $rawMonth) === 1) {
            return (string) $rawMonth;
        }

        return Carbon::now()->format('Y-m');
    }

    private function resolveBranchIdParam(mixed $rawBranchId): ?int
    {
        if (is_scalar($rawBranchId) && ctype_digit((string) $rawBranchId) && (int) $rawBranchId > 0) {
            return (int) $rawBranchId;
        }

        return null;
    }
}
