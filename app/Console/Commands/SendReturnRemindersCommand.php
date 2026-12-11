<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\BookingReturnReminderNotification;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendReturnRemindersCommand extends Command
{
    /**
     * Signature command artisan terjadwal.
     *
     * @var string
     */
    protected $signature = 'app:send-return-reminders';

    /**
     * Deskripsi command artisan.
     *
     * @var string
     */
    protected $description = 'Mengirim pengingat pengembalian kendaraan 30 menit sebelum end_time untuk booking berstatus approved';

    /**
     * Memindai booking berstatus approved yang akan berakhir dalam <= 30 menit
     * dan belum pernah dikirimi pengingat, lalu mengirimkan notifikasi ke pemohon & pengemudi.
     *
     * @return int
     */
    public function handle(): int
    {
        $now = Carbon::now();
        $windowEnd = $now->copy()->addMinutes(30);

        $dueBookings = Booking::query()
            ->with(['user', 'vehicle', 'driver.user'])
            ->where('status', Booking::STATUS_APPROVED)
            ->whereNull('return_reminder_sent_at')
            ->where('end_time', '>', $now)
            ->where('end_time', '<=', $windowEnd)
            ->get();

        $sentCount = 0;

        foreach ($dueBookings as $booking) {
            $notification = new BookingReturnReminderNotification($booking);
            $hasRecipients = false;
            $deliveredCount = 0;

            if ($booking->user && $booking->user->is_active) {
                $hasRecipients = true;
                try {
                    $booking->user->notify($notification);
                    $deliveredCount++;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Gagal mengirim pengingat pengembalian ke pemohon: '.$e->getMessage(), [
                        'booking_id' => $booking->id,
                        'user_id' => $booking->user_id,
                    ]);
                }
            }

            $driverUser = $booking->driver?->user;
            if ($driverUser && $driverUser->is_active && $driverUser->id !== $booking->user_id) {
                $hasRecipients = true;
                try {
                    $driverUser->notify($notification);
                    $deliveredCount++;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Gagal mengirim pengingat pengembalian ke pengemudi: '.$e->getMessage(), [
                        'booking_id' => $booking->id,
                        'driver_user_id' => $driverUser->id,
                    ]);
                }
            }

            if (! $hasRecipients || $deliveredCount > 0) {
                $booking->update(['return_reminder_sent_at' => $now]);
                $sentCount++;
            }
        }

        $this->info("Pengingat pengembalian terkirim untuk {$sentCount} peminjaman.");

        return self::SUCCESS;
    }
}
