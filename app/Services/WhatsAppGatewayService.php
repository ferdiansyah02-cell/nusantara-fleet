<?php

namespace App\Services;

use App\Contracts\NotificationChannelInterface;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppGatewayService implements NotificationChannelInterface
{
    /**
     * Mengirimkan pesan notifikasi melalui Webhook WhatsApp Gateway perusahaan.
     * Apabila endpoint webhook belum dikonfigurasi (mis. environment lokal/testing),
     * metode ini tetap aman (graceful no-op) tanpa menggagalkan transaksi utama.
     *
     * @param  User  $recipient  Pengguna penerima pesan WhatsApp.
     * @param  string  $title  Judul notifikasi.
     * @param  string  $message  Isi pesan teks.
     * @param  array<string, mixed>  $metadata  Konteks transaksi terkait.
     * @return bool
     */
    public function send(User $recipient, string $title, string $message, array $metadata = []): bool
    {
        if (empty($recipient->phone)) {
            return false;
        }

        $webhookUrl = (string) config('services.whatsapp.webhook_url', '');
        if ($webhookUrl === '') {
            return true;
        }

        $token = (string) config('services.whatsapp.api_token', '');

        try {
            $request = Http::timeout(5)->acceptJson();
            if ($token !== '') {
                $request = $request->withToken($token);
            }

            $response = $request->post($webhookUrl, [
                'phone' => $recipient->phone,
                'recipient_name' => $recipient->name,
                'title' => $title,
                'message' => "*{$title}*\n{$message}",
                'metadata' => $metadata,
            ]);

            return $response->successful();
        } catch (Throwable $e) {
            Log::warning('WhatsApp webhook gagal terkirim: '.$e->getMessage(), [
                'user_id' => $recipient->id,
                'metadata' => $metadata,
            ]);

            return false;
        }
    }
}
