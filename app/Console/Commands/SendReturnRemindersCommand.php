<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\BookingReturnReminderNotification;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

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
        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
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
            $claimed = Booking::query()
                ->where('id', $booking->id)
                ->where('status', Booking::STATUS_APPROVED)
                ->whereNull('return_reminder_sent_at')
                ->update(['return_reminder_sent_at' => $now]);

            if ($claimed !== 1) {
                continue;
            }

            $recipients = [];
            if ($booking->user && $booking->user->is_active) {
                $recipients[$booking->user->id] = $booking->user;
            }

            $driverUser = $booking->driver?->user;
            if ($driverUser && $driverUser->is_active && ! isset($recipients[$driverUser->id])) {
                $recipients[$driverUser->id] = $driverUser;
            }

            if ($recipients === []) {
                continue;
            }

            $notification = new BookingReturnReminderNotification($booking);
            $succeeded = 0;

            foreach ($recipients as $recipient) {
                try {
                    $recipient->notify($notification);
                    $succeeded++;
                } catch (Throwable $e) {
                    Log::warning('Pengingat pengembalian gagal terkirim: '.$e->getMessage(), [
                        'booking_id' => $booking->id,
                        'booking_code' => $booking->booking_code,
                        'recipient_id' => $recipient->id,
                    ]);
                }
            }

            if ($succeeded > 0) {
                $sentCount++;
            } else {
                Booking::query()
                    ->where('id', $booking->id)
                    ->where('return_reminder_sent_at', $now)
                    ->update(['return_reminder_sent_at' => null]);
            }
        }

        $this->info("Pengingat pengembalian terkirim untuk {$sentCount} peminjaman.");

        return self::SUCCESS;
    }
}
