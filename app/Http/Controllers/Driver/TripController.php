<?php

namespace App\Http\Controllers\Driver;

use App\Exceptions\BookingDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\DriverCheckInRequest;
use App\Http\Requests\DriverCheckOutRequest;
use App\Models\Booking;
use App\Models\Driver;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TripController extends Controller
{
    /**
     * @param  BookingService  $bookingService  Layanan operasional perjalanan pengemudi.
     */
    public function __construct(private readonly BookingService $bookingService)
    {
    }

    /**
     * Menampilkan Portal Pengemudi (/driver/trips): profil SIM, jadwal penugasan aktif,
     * serta riwayat perjalanan selesai.
     *
     * @param  Request  $request  Objek HTTP request.
     * @return View
     */
    public function index(Request $request): View
    {
        $driver = Driver::query()
            ->with(['branch', 'user.division'])
            ->where('user_id', $request->user()->id)
            ->first();

        $trips = $driver
            ? Booking::query()
                ->with(['vehicle', 'user', 'division', 'branch', 'checkoutLog', 'returnLog'])
                ->where('driver_id', $driver->id)
                ->orderByRaw("CASE status
                    WHEN 'approved' THEN 1
                    WHEN 'pending_admin_approval' THEN 2
                    WHEN 'pending_head_approval' THEN 3
                    WHEN 'pending' THEN 4
                    WHEN 'completed' THEN 5
                    ELSE 6 END")
                ->orderBy('start_time')
                ->get()
            : collect();

        return view('driver.trips.index', [
            'driver' => $driver,
            'trips' => $trips,
        ]);
    }

    /**
     * Memproses keberangkatan pengemudi (check-out) dengan mencatat odometer awal.
     *
     * @param  DriverCheckOutRequest  $request  Request tervalidasi berisi start_odometer.
     * @param  Booking  $booking  Transaksi perjalanan yang ditugaskan.
     * @return RedirectResponse
     */
    public function checkOut(DriverCheckOutRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $log = $this->bookingService->checkOutTrip(
                $booking,
                $request->user(),
                $request->validated()
            );

            return back()->with(
                'success',
                "Check-out perjalanan {$booking->booking_code} berhasil dicatat pada KM ".number_format((int) $log->odometer_start).'.'
            );
        } catch (BookingDomainException $e) {
            return back()->withErrors(['driver' => $e->getMessage()]);
        }
    }

    /**
     * Memproses kepulangan pengemudi (check-in) dengan mencatat odometer akhir, kondisi, dan biaya.
     *
     * @param  DriverCheckInRequest  $request  Request tervalidasi berisi data pengembalian.
     * @param  Booking  $booking  Transaksi perjalanan yang diselesaikan.
     * @return RedirectResponse
     */
    public function checkIn(DriverCheckInRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $log = $this->bookingService->checkInTrip(
                $booking,
                $request->user(),
                $request->validated()
            );

            return back()->with(
                'success',
                "Check-in perjalanan {$booking->booking_code} selesai (jarak tempuh {$log->distance_km} km)."
            );
        } catch (BookingDomainException $e) {
            return back()->withErrors(['driver' => $e->getMessage()]);
        }
    }
}
