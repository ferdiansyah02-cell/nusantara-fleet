<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Menandai satu notifikasi milik pengguna sebagai telah dibaca.
     *
     * @param  Request  $request  Request terautentikasi.
     * @param  string  $notificationId  UUID notifikasi pada tabel notifications.
     * @return RedirectResponse
     */
    public function markRead(Request $request, string $notificationId): RedirectResponse
    {
        $notification = $request->user()
            ->notifications()
            ->where('id', $notificationId)
            ->first();

        if ($notification && $notification->read_at === null) {
            $notification->markAsRead();
        }

        return back();
    }

    /**
     * Menandai seluruh notifikasi belum dibaca milik pengguna sebagai telah dibaca.
     *
     * @param  Request  $request  Request terautentikasi.
     * @return RedirectResponse
     */
    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Seluruh notifikasi telah ditandai dibaca.');
    }
}
