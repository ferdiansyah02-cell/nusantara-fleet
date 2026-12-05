<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingReturnReminderNotification extends Notification
{
    use Queueable;

    /**
     * @param  Booking  $booking  Transaksi peminjaman yang akan berakhir dalam <= 30 menit.
     */
    public function __construct(public readonly Booking $booking)
    {
    }

    /**
     * Menentukan kanal pengiriman pengingat pengembalian.
     *
     * @param  object  $notifiable  Penerima pengingat.
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database', WhatsAppChannel::class];

        if ((bool) config('services.notifications.mail_enabled', false)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * Menyusun email pengingat pengembalian kendaraan.
     *
     * @param  object  $notifiable  Penerima email.
     * @return MailMessage
     */
    public function toMail(object $notifiable): MailMessage
    {
        $plate = $this->booking->vehicle?->plate_number ?? '-';

        return (new MailMessage())
            ->subject("[Pengingat Pengembalian] {$this->booking->booking_code} — {$plate}")
            ->greeting('Halo, '.($notifiable->name ?? 'Pengguna Armada'))
            ->line("Jadwal peminjaman kendaraan {$plate} ({$this->booking->booking_code}) akan berakhir pada pukul {$this->booking->end_time->format('H:i')}.")
            ->line('Mohon pastikan kendaraan dikembalikan tepat waktu beserta pencatatan odometer akhir.');
    }

    /**
     * Menyusun data notifikasi database untuk lonceng navbar.
     *
     * @param  object  $notifiable  Penerima notifikasi.
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $plate = $this->booking->vehicle?->plate_number ?? '-';

        return [
            'booking_id' => $this->booking->id,
            'booking_code' => $this->booking->booking_code,
            'event_type' => 'return_reminder',
            'title' => 'Pengingat Pengembalian Kendaraan',
            'message' => "Jadwal peminjaman unit {$plate} ({$this->booking->booking_code}) berakhir pukul {$this->booking->end_time->format('H:i')}. Harap segera siapkan pengembalian.",
            'status' => $this->booking->status,
            'destination' => $this->booking->destination,
            'action_url' => null,
        ];
    }

    /**
     * Menyusun payload pesan WhatsApp untuk pengingat pengembalian.
     *
     * @param  object  $notifiable  Penerima pesan.
     * @return array{title: string, message: string, metadata: array<string, mixed>}
     */
    public function toWhatsApp(object $notifiable): array
    {
        $data = $this->toArray($notifiable);

        return [
            'title' => $data['title'],
            'message' => $data['message'],
            'metadata' => [
                'booking_code' => $this->booking->booking_code,
                'event_type' => 'return_reminder',
            ],
        ];
    }
}
