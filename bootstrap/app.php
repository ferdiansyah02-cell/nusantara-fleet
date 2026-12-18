<?php

use App\Http\Middleware\EnsureSessionsTableExists;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            if ($user && ! $user->is_active) {
                Auth::logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    $errors = new ViewErrorBag();
                    $errors->put('default', new MessageBag([
                        'email' => 'Akun Anda sedang tidak aktif. Silakan hubungi administrator.',
                    ]));
                    $request->session()->flash('errors', $errors);
                }

                return route('login');
            }

            return $user ? $user->portalRoute() : route('login');
        });
        $middleware->web(prepend: [
            EnsureSessionsTableExists::class,
        ]);
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $handleExpired = function (Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi halaman telah kedaluwarsa. Silakan muat ulang halaman.',
                ], 419);
            }

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Sesi halaman kedaluwarsa. Silakan coba masuk kembali.'])
                ->withInput($request->only('email'));
        };

        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($handleExpired) {
            return $handleExpired($request);
        });

        $exceptions->render(function (HttpException $e, Request $request) use ($handleExpired) {
            if ($e->getStatusCode() === 419) {
                return $handleExpired($request);
            }

            return null;
        });
    })
    ->create();
