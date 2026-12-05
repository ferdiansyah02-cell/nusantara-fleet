<?php

namespace App\Notifications\Channels;

use App\Contracts\NotificationChannelInterface;
use App\Models\User;
use Illuminate\Notifications\Notification;

class WhatsAppChannel
{
    /**
     * @param  NotificationChannelInterface  $gateway  Implementasi gateway pesan eksternal.
     */
    public function __construct(private readonly NotificationChannelInterface $gateway)
    {
    }

    /**
     * Meneruskan notifikasi Laravel ke NotificationChannelInterface apabila notifikasi
     * menyediakan representasi toWhatsApp().
     *
     * @param  object  $notifiable  Entitas penerima notifikasi.
     * @param  Notification  $notification  Objek notifikasi Laravel.
     * @return void
     */
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toWhatsApp')) {
            return;
        }

        /** @var array{title: string, message: string, metadata?: array<string, mixed>} $payload */
        $payload = $notification->toWhatsApp($notifiable);

        $this->gateway->send(
            $notifiable,
            $payload['title'],
            $payload['message'],
            $payload['metadata'] ?? []
        );
    }
}
