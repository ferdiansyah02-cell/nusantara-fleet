<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BookingDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\RejectBookingRequest;
use App\Http\Requests\StoreVehicleReturnRequest;
use App\Models\Booking;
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
     * Menampilkan dashboard admin: daftar persetujuan, manajemen armada, dan laporan bulanan.
     * Menggunakan ANSI SQL CASE WHEN agar portabel di MySQL 8.0 maupun SQLite in-memory.
     *
     * @param  Request  $request  Request dengan filter bulan opsional (format YYYY-MM).
     * @return View
     */
    public function index(Request $request): View
    {
        $selectedMonth = $request->query('month', Carbon::now()->format('Y-m'));
        $monthStart = Carbon::createFromFormat('Y-m-d', $selectedMonth.'-01')->startOfMonth();
        $monthEnd = $monthStart->copy()->addMonth();

        $bookings = Booking::query()
            ->with(['user', 'division', 'vehicle', 'returnLog'])
            ->orderByRaw("CASE status
                WHEN 'pending' THEN 1
                WHEN 'approved' THEN 2
                WHEN 'completed' THEN 3
                WHEN 'rejected' THEN 4
                WHEN 'cancelled' THEN 5
                ELSE 6 END")
            ->orderByDesc('start_time')
            ->get();

        $vehicles = Vehicle::query()->orderBy('type')->orderBy('plate_number')->get();
        $divisionReport = $this->bookingService->getDivisionUsageReport($monthStart, $monthEnd);
        $utilizationReport = $this->bookingService->getMonthlyUtilizationReport($monthStart, $monthEnd);

        return view('admin.dashboard', [
            'selectedMonth' => $selectedMonth,
            'bookings' => $bookings,
            'vehicles' => $vehicles,
            'divisionReport' => $divisionReport,
            'utilizationReport' => $utilizationReport,
        ]);
    }

    /**
     * Menyetujui pengajuan peminjaman kendaraan.
     *
     * @param  Request  $request  Objek HTTP request.
     * @param  Booking  $booking  Transaksi peminjaman target.
     * @return RedirectResponse
     */
    public function approve(Request $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookingService->approveBooking($booking, $request->user());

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
     * Mencatat pengembalian kendaraan beserta odometer akhir dan kondisi armada.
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
