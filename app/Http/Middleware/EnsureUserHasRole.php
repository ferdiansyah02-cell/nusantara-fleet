<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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

        if (! $user || ! $user->is_active) {
            abort(403, 'Akun tidak aktif atau belum terautentikasi.');
        }

        if (! in_array($user->role, $roles, true)) {
            abort(403, 'Anda tidak memiliki hak akses untuk halaman ini.');
        }

        return $next($request);
    }
}
