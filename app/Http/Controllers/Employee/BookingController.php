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
     * Menampilkan halaman cek ketersediaan armada & pengemudi pool (ter-scope cabang),
     * form pengajuan, serta riwayat pribadi karyawan.
     *
     * @param  Request  $request  Request berisi filter opsional start_time & end_time.
     * @return View
     */
    public function index(Request $request): View
    {
        $user = $request->user()->loadMissing(['division:id,code,name', 'branch:id,code,name']);
        $availableVehicles = collect();
        $availableDrivers = collect();
        $requiresHeadApproval = false;
        $availabilityError = null;
        $rawStart = $request->query('start_time');
        $rawEnd = $request->query('end_time');
        if ($rawStart === null && $rawEnd === null) {
            $rawStart = $request->old('start_time');
            $rawEnd = $request->old('end_time');
        }

        $startTime = is_scalar($rawStart) ? trim((string) $rawStart) : null;
        $endTime = is_scalar($rawEnd) ? trim((string) $rawEnd) : null;
        $startTimeInput = null;
        $endTimeInput = null;
        $parsedStart = null;
        $parsedEnd = null;

        if ($startTime !== null && $startTime !== '') {
            try {
                $parsedStart = Carbon::parse($startTime);
                $startTimeInput = $parsedStart->format('Y-m-d\TH:i');
            } catch (\Throwable) {
                $parsedStart = null;
            }
        }

        if ($endTime !== null && $endTime !== '') {
            try {
                $parsedEnd = Carbon::parse($endTime);
                $endTimeInput = $parsedEnd->format('Y-m-d\TH:i');
            } catch (\Throwable) {
                $parsedEnd = null;
            }
        }

        $hasNonScalarQuery = ($rawStart !== null && ! is_scalar($rawStart))
            || ($rawEnd !== null && ! is_scalar($rawEnd));

        if ($hasNonScalarQuery) {
            $availabilityError = 'Format tanggal dan jam pencarian tidak valid.';
        } elseif ($startTime !== null && $startTime !== '' && $endTime !== null && $endTime !== '') {
            if (! $parsedStart || ! $parsedEnd) {
                $availabilityError = 'Format tanggal dan jam pencarian tidak valid.';
            } else {
                try {
                    $availableVehicles = $this->bookingService->getAvailableVehicles(
                        $parsedStart,
                        $parsedEnd,
                        $user->branch_id
                    );
                    $availableDrivers = $this->bookingService->getAvailableDrivers(
                        $parsedStart,
                        $parsedEnd,
                        $user->branch_id
                    );
                    $requiresHeadApproval = $this->bookingService->requiresDivisionHeadApproval(
                        $parsedStart,
                        $parsedEnd
                    );
                } catch (BookingDomainException $e) {
                    $availabilityError = $e->getMessage();
                }
            }
        }

        $statusCounts = Booking::query()
            ->where('user_id', $user->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $bookingStats = [
            'pending' => (int) ($statusCounts['pending'] ?? 0)
                + (int) ($statusCounts['pending_head_approval'] ?? 0)
                + (int) ($statusCounts['pending_admin_approval'] ?? 0),
            'approved' => (int) ($statusCounts['approved'] ?? 0),
            'completed' => (int) ($statusCounts['completed'] ?? 0),
            'total' => (int) $statusCounts->sum(),
        ];

        $myBookings = Booking::query()
            ->select([
                'id', 'booking_code', 'vehicle_id', 'driver_id', 'driver_name',
                'start_time', 'end_time', 'destination', 'status', 'rejection_reason', 'created_at',
            ])
            ->with([
                'vehicle:id,plate_number,name',
                'driver:id,license_type',
                'returnLog:id,booking_id,distance_km',
            ])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('employee.bookings.index', [
            'availableVehicles' => $availableVehicles,
            'availableDrivers' => $availableDrivers,
            'requiresHeadApproval' => $requiresHeadApproval,
            'availabilityError' => $availabilityError,
            'startTime' => $startTimeInput ?? $startTime,
            'endTime' => $endTimeInput ?? $endTime,
            'startTimeInput' => $startTimeInput,
            'endTimeInput' => $endTimeInput,
            'myBookings' => $myBookings,
            'bookingStats' => $bookingStats,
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

            $stageInfo = $booking->status === Booking::STATUS_PENDING_HEAD_APPROVAL
                ? 'menunggu persetujuan Kepala Divisi (tahap 1)'
                : 'menunggu persetujuan Admin Armada';

            return redirect()
                ->route('employee.bookings.index')
                ->with('success', "Pengajuan {$booking->booking_code} berhasil dikirim dan {$stageInfo}.");
        } catch (BookingDomainException $e) {
            return back()->withInput()->withErrors(['booking' => $e->getMessage()]);
        }
    }

    /**
     * Membatalkan pengajuan milik karyawan yang masih menunggu persetujuan.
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
