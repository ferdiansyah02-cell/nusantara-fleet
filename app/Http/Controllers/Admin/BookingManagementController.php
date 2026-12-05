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
        $user = $request->user()->loadMissing('branch');
        $selectedMonth = $request->query('month', Carbon::now()->format('Y-m'));
        $monthStart = Carbon::createFromFormat('Y-m-d', $selectedMonth.'-01')->startOfMonth();
        $monthEnd = $monthStart->copy()->addMonth();

        $requestedBranchId = $request->filled('branch_id') ? (int) $request->query('branch_id') : null;
        $effectiveBranchId = $user->effectiveBranchId($requestedBranchId);

        $bookings = Booking::query()
            ->with(['user', 'division', 'vehicle', 'branch', 'driver.user', 'approvals.approver', 'returnLog'])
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
            ->get();

        $vehicles = Vehicle::query()
            ->with(['branch', 'maintenanceRecords' => fn ($q) => $q->latest('service_date')->limit(3)])
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->orderBy('type')
            ->orderBy('plate_number')
            ->get();

        $drivers = Driver::query()
            ->with(['user.division', 'branch'])
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->orderBy('license_type')
            ->get();

        $branches = Branch::query()->orderBy('code')->get();
        $divisions = Division::query()->orderBy('name')->get();

        $divisionReport = $this->bookingService->getDivisionUsageReport($monthStart, $monthEnd, $effectiveBranchId);
        $utilizationReport = $this->bookingService->getMonthlyUtilizationReport(
            $monthStart,
            $monthEnd,
            BookingService::MONTHLY_STANDARD_HOURS,
            $effectiveBranchId
        );
        $maintenanceAlerts = $this->bookingService->getMaintenanceAndDocumentAlerts($effectiveBranchId);
        $branchComparisonReport = $user->isSuperAdmin()
            ? $this->bookingService->getBranchComparisonReport($monthStart, $monthEnd)
            : collect();

        return view('admin.dashboard', [
            'selectedMonth' => $selectedMonth,
            'selectedBranchId' => $effectiveBranchId,
            'branches' => $branches,
            'divisions' => $divisions,
            'bookings' => $bookings,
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
}
