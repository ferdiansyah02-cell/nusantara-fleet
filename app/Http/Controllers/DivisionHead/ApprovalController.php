<?php

namespace App\Http\Controllers\DivisionHead;

use App\Exceptions\BookingDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveBookingRequest;
use App\Http\Requests\RejectBookingRequest;
use App\Models\Booking;
use App\Models\BookingApproval;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    /**
     * @param  BookingService  $bookingService  Layanan persetujuan peminjaman berjenjang.
     */
    public function __construct(private readonly BookingService $bookingService)
    {
    }

    /**
     * Menampilkan antrean persetujuan tahap 1 khusus Kepala Divisi beserta riwayat keputusan.
     *
     * @param  Request  $request  Objek HTTP request.
     * @return View
     */
    public function index(Request $request): View
    {
        $head = $request->user()->loadMissing(['division:id,code,name', 'branch:id,code,name']);

        $pendingQueue = Booking::query()
            ->select([
                'id', 'booking_code', 'user_id', 'vehicle_id', 'division_id', 'branch_id',
                'driver_name', 'start_time', 'end_time', 'destination', 'purpose', 'status',
            ])
            ->with([
                'user:id,name,employee_code',
                'vehicle:id,plate_number,name',
            ])
            ->where('division_id', $head->division_id)
            ->when($head->branch_id !== null, fn ($q) => $q->where('branch_id', $head->branch_id))
            ->where('status', Booking::STATUS_PENDING_HEAD_APPROVAL)
            ->orderBy('start_time')
            ->get();

        $decisionHistory = BookingApproval::query()
            ->select(['id', 'booking_id', 'approver_id', 'level', 'decision', 'notes', 'decided_at'])
            ->with([
                'booking:id,booking_code,user_id',
                'booking.user:id,name',
            ])
            ->where('level', BookingApproval::LEVEL_DIVISION_HEAD)
            ->whereHas('booking', function ($query) use ($head): void {
                $query->where('division_id', $head->division_id)
                    ->when($head->branch_id !== null, fn ($q) => $q->where('branch_id', $head->branch_id));
            })
            ->orderByDesc('decided_at')
            ->limit(30)
            ->get();

        return view('division_head.approvals.index', [
            'pendingQueue' => $pendingQueue,
            'decisionHistory' => $decisionHistory,
        ]);
    }

    /**
     * Menyetujui pengajuan tahap pertama oleh Kepala Divisi dan meneruskan ke Admin Armada.
     *
     * @param  ApproveBookingRequest  $request  Request tervalidasi berisi catatan opsional.
     * @param  Booking  $booking  Transaksi peminjaman yang diproses.
     * @return RedirectResponse
     */
    public function approve(ApproveBookingRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookingService->approveByDivisionHead(
                $booking,
                $request->user(),
                $request->validated('notes')
            );

            return back()->with(
                'success',
                "Pengajuan {$booking->booking_code} disetujui (Tahap 1) dan diteruskan ke Admin Armada."
            );
        } catch (BookingDomainException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }
    }

    /**
     * Menolak pengajuan tahap pertama oleh Kepala Divisi.
     *
     * @param  RejectBookingRequest  $request  Request tervalidasi berisi alasan penolakan.
     * @param  Booking  $booking  Transaksi peminjaman target.
     * @return RedirectResponse
     */
    public function reject(RejectBookingRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookingService->rejectByDivisionHead(
                $booking,
                $request->user(),
                $request->validated('rejection_reason')
            );

            return back()->with('success', "Pengajuan {$booking->booking_code} telah ditolak.");
        } catch (BookingDomainException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }
    }
}
