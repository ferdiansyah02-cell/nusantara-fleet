<?php

namespace App\Contracts;

use App\Models\User;

interface NotificationChannelInterface
{
    /**
     * Mengirimkan pesan notifikasi operasional ke kanal eksternal (mis. WhatsApp Gateway).
     *
     * @param  User  $recipient  Pengguna penerima pesan.
     * @param  string  $title  Judul ringkas notifikasi.
     * @param  string  $message  Isi pesan notifikasi.
     * @param  array<string, mixed>  $metadata  Data konteks tambahan (kode booking, unit, dsb.).
     * @return bool  True apabila berhasil dikirim atau diproses tanpa galat kritis.
     */
    public function send(User $recipient, string $title, string $message, array $metadata = []): bool;
}
