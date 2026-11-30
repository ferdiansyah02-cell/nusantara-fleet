<?php

namespace App\Http\Controllers\Employee;

use App\Exceptions\BookingDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingController extends Controller
{
    /**
     * @param  BookingService  $bookingService  Layanan bisnis peminjaman kendaraan.
     */
    public function __construct(private readonly BookingService $bookingService)
    {
    }

    /**
     * Menampilkan halaman cek ketersediaan armada, form pengajuan, dan riwayat pribadi.
     *
     * @param  Request  $request  Request berisi filter opsional start_time & end_time.
     * @return View
     */
    public function index(Request $request): View
    {
        $availableVehicles = collect();
        $availabilityError = null;
        $startTime = $request->query('start_time');
        $endTime = $request->query('end_time');

        if ($startTime && $endTime) {
            try {
                $availableVehicles = $this->bookingService->getAvailableVehicles(
                    Carbon::parse($startTime),
                    Carbon::parse($endTime)
                );
            } catch (BookingDomainException $e) {
                $availabilityError = $e->getMessage();
            }
        }

        $myBookings = Booking::query()
            ->with(['vehicle', 'approver', 'returnLog'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->get();

        return view('employee.bookings.index', [
            'availableVehicles' => $availableVehicles,
            'availabilityError' => $availabilityError,
            'startTime' => $startTime,
            'endTime' => $endTime,
            'myBookings' => $myBookings,
        ]);
    }

    /**
     * Menyimpan pengajuan peminjaman kendaraan baru.
     *
     * @param  StoreBookingRequest  $request  Request tervalidasi.
     * @return RedirectResponse
     */
    public function store(StoreBookingRequest $request): RedirectResponse
    {
        try {
            $booking = $this->bookingService->createBooking($request->user(), $request->validated());

            return redirect()
                ->route('employee.bookings.index')
                ->with('success', "Pengajuan {$booking->booking_code} berhasil dikirim dan menunggu persetujuan.");
        } catch (BookingDomainException $e) {
            return back()->withInput()->withErrors(['booking' => $e->getMessage()]);
        }
    }

    /**
     * Membatalkan pengajuan milik karyawan yang masih berstatus pending.
     *
     * @param  Request  $request  Objek HTTP request.
     * @param  Booking  $booking  Transaksi target.
     * @return RedirectResponse
     */
    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookingService->cancelBooking($booking, $request->user());

            return redirect()
                ->route('employee.bookings.index')
                ->with('success', "Pengajuan {$booking->booking_code} berhasil dibatalkan.");
        } catch (BookingDomainException $e) {
            return back()->withErrors(['booking' => $e->getMessage()]);
        }
    }
}
