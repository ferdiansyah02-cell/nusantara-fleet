<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\BootstrapState;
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
     * otomatis menjalankan DatabaseSeeder.
     *
     * @return View
     */
    public function showLoginForm(): View
    {
        // Cukup cek sekali per instance serverless agar halaman login tidak query DB setiap kali dibuka
        if (BootstrapState::isReady('seeded')) {
            return view('auth.login');
        }

        try {
            if (! User::query()->exists()) {
                (new DatabaseSeeder())->run();
            }
            BootstrapState::markReady('seeded');
        } catch (Throwable) {
            // Abaikan jika tabel belum dibuat; error akan terlihat saat login
        }

        return view('auth.login');
    }

    /**
     * Memproses autentikasi pengguna dan mengarahkan ke portal sesuai peran RBAC.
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
        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        if (! Auth::attempt(array_merge($credentials, ['is_active' => true]))) {
            return back()->withErrors(['email' => 'Email atau kata sandi tidak valid.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        /** @var User $user */
        $user = $request->user();

        return redirect()->to($user->portalRoute());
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
