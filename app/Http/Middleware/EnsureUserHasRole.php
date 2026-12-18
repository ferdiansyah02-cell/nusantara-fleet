<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Memastikan pengguna terautentikasi, aktif, dan memiliki peran yang diizinkan.
     *
     * @param  Request  $request  Objek HTTP request masuk.
     * @param  Closure(Request): Response  $next  Handler berikutnya.
     * @param  string  ...$roles  Daftar role yang diizinkan (mis. 'admin', 'employee').
     * @return Response
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Akun tidak aktif atau belum terautentikasi.');
        }

        if (! $user->is_active) {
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

        if (! in_array($user->role, $roles, true)) {
            abort(403, 'Anda tidak memiliki hak akses untuk halaman ini.');
        }

        return $next($request);
    }
}
