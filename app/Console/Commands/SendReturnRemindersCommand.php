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
            $hasActiveRecipient = false;
            $deliveredAny = false;

            if ($booking->user && $booking->user->is_active) {
                $hasActiveRecipient = true;
                try {
                    $booking->user->notify($notification);
                    $deliveredAny = true;
                } catch (Throwable $e) {
                    Log::warning('Gagal mengirim pengingat pengembalian ke pemohon: '.$e->getMessage(), [
                        'booking_id' => $booking->id,
                        'user_id' => $booking->user->id,
                    ]);
                }
            }

            $driverUser = $booking->driver?->user;
            if ($driverUser && $driverUser->is_active && $driverUser->id !== $booking->user_id) {
                $hasActiveRecipient = true;
                try {
                    $driverUser->notify($notification);
                    $deliveredAny = true;
                } catch (Throwable $e) {
                    Log::warning('Gagal mengirim pengingat pengembalian ke pengemudi: '.$e->getMessage(), [
                        'booking_id' => $booking->id,
                        'user_id' => $driverUser->id,
                    ]);
                }
            }

            if ($deliveredAny || ! $hasActiveRecipient) {
                $booking->update(['return_reminder_sent_at' => $now]);
                if ($deliveredAny) {
                    $sentCount++;
                }
            }
        }

        $this->info("Pengingat pengembalian terkirim untuk {$sentCount} peminjaman.");

        return self::SUCCESS;
    }
}
