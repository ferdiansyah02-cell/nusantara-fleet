<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Throwable;

class LoginController extends Controller
{
    /**
     * Menampilkan halaman login aplikasi.
     * Jika database baru dibuat dan tabel users masih kosong (mis. deploy pertama di Vercel),
     * otomatis menjalankan DatabaseSeeder (4 divisi, 12 kendaraan, 6 akun demo).
     *
     * @return View
     */
    public function showLoginForm(): View
    {
        try {
            if (User::query()->count() === 0) {
                (new DatabaseSeeder())->run();
            }
        } catch (Throwable $e) {
            // Abaikan jika tabel belum dibuat; error akan terlihat saat login
        }

        return view('auth.login');
    }

    /**
     * Memproses autentikasi pengguna dan mengarahkan sesuai role.
     *
     * @param  Request  $request  Request kredensial login.
     * @return RedirectResponse
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt(array_merge($credentials, ['is_active' => true]))) {
            return back()->withErrors(['email' => 'Email atau kata sandi tidak valid.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return $request->user()->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('employee.bookings.index');
    }

    /**
     * Mengakhiri sesi pengguna secara aman.
     *
     * @param  Request  $request  Objek request aktif.
     * @return RedirectResponse
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
