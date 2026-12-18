<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            return $this->rejectInactive($request);
        }

        $user->unreadNotifications()
            ->where('id', $notificationId)
            ->update(['read_at' => now()]);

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
        $user = $request->user();
        if (! $user || ! $user->is_active) {
            return $this->rejectInactive($request);
        }

        $user->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'Seluruh notifikasi telah ditandai dibaca.');
    }

    private function rejectInactive(Request $request): RedirectResponse
    {
        if ($request->expectsJson()) {
            abort(403, 'Akun tidak aktif atau belum terautentikasi.');
        }

        Auth::logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()
            ->route('login')
            ->withErrors(['email' => 'Akun Anda sedang tidak aktif. Silakan hubungi administrator.']);
    }
}
