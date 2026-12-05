<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingStatusNotification extends Notification
{
    use Queueable;

    /**
     * @param  Booking  $booking  Transaksi peminjaman terkait.
     * @param  string  $eventType  Jenis peristiwa (submitted, awaiting_head, head_approved, approved, rejected, returned).
     * @param  string  $title  Judul notifikasi.
     * @param  string  $message  Ringkasan pesan untuk pengguna.
     * @param  string|null  $actionUrl  Tautan tujuan saat notifikasi diklik.
     */
    public function __construct(
        public readonly Booking $booking,
        public readonly string $eventType,
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $actionUrl = null
    ) {
    }

    /**
     * Menentukan kanal pengiriman notifikasi (database selalu aktif, ditambah WhatsApp
     * dan mail apabila diaktifkan pada konfigurasi environment).
     *
     * @param  object  $notifiable  Penerima notifikasi.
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
     * Menyusun representasi email notifikasi status peminjaman.
     *
     * @param  object  $notifiable  Penerima email.
     * @return MailMessage
     */
    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->subject("[Nusantara Fleet] {$this->title} ({$this->booking->booking_code})")
            ->greeting('Halo, '.($notifiable->name ?? 'Rekan Nusantara Logistik'))
            ->line($this->message)
            ->line('Kode Booking: '.$this->booking->booking_code)
            ->line('Tujuan: '.$this->booking->destination)
            ->line(
                'Jadwal: '.$this->booking->start_time->format('d M Y H:i')
                .' s.d. '.$this->booking->end_time->format('d M Y H:i')
            );

        if ($this->actionUrl) {
            $mail->action('Buka Portal Armada', $this->actionUrl);
        }

        return $mail;
    }

    /**
     * Menyusun payload penyimpanan pada tabel notifications (database channel).
     *
     * @param  object  $notifiable  Penerima notifikasi.
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'booking_id' => $this->booking->id,
            'booking_code' => $this->booking->booking_code,
            'event_type' => $this->eventType,
            'title' => $this->title,
            'message' => $this->message,
            'status' => $this->booking->status,
            'destination' => $this->booking->destination,
            'action_url' => $this->actionUrl,
        ];
    }

    /**
     * Menyusun payload pesan untuk WhatsApp Gateway.
     *
     * @param  object  $notifiable  Penerima pesan.
     * @return array{title: string, message: string, metadata: array<string, mixed>}
     */
    public function toWhatsApp(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'metadata' => [
                'booking_code' => $this->booking->booking_code,
                'event_type' => $this->eventType,
                'status' => $this->booking->status,
            ],
        ];
    }
}
