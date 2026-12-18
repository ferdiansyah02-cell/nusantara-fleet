<?php

use App\Http\Controllers\Admin\BookingManagementController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\VehicleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DivisionHead\ApprovalController as DivisionHeadApprovalController;
use App\Http\Controllers\Driver\TripController as DriverTripController;
use App\Http\Controllers\Employee\BookingController;
use App\Http\Controllers\NotificationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $user = $request->user();

    if ($user && ! $user->is_active) {
        Auth::logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()
            ->route('login')
            ->withErrors(['email' => 'Akun Anda sedang tidak aktif. Silakan hubungi administrator.']);
    }

    return $user
        ? redirect()->to($user->portalRoute())
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::patch('/notifications/{notificationId}/read', [NotificationController::class, 'markRead'])
        ->whereUuid('notificationId')
        ->name('notifications.read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])
        ->name('notifications.read-all');
});

Route::middleware(['auth', 'role:employee'])
    ->prefix('employee')
    ->name('employee.')
    ->group(function (): void {
        Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
        Route::patch('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
    });

Route::middleware(['auth', 'role:division_head'])
    ->prefix('division-head')
    ->name('division-head.')
    ->group(function (): void {
        Route::get('/approvals', [DivisionHeadApprovalController::class, 'index'])->name('approvals.index');
        Route::patch('/approvals/{booking}/approve', [DivisionHeadApprovalController::class, 'approve'])
            ->name('approvals.approve');
        Route::patch('/approvals/{booking}/reject', [DivisionHeadApprovalController::class, 'reject'])
            ->name('approvals.reject');
    });

Route::middleware(['auth', 'role:driver'])
    ->prefix('driver')
    ->name('driver.')
    ->group(function (): void {
        Route::get('/trips', [DriverTripController::class, 'index'])->name('trips.index');
        Route::post('/trips/{booking}/check-out', [DriverTripController::class, 'checkOut'])
            ->name('trips.checkout');
        Route::post('/trips/{booking}/check-in', [DriverTripController::class, 'checkIn'])
            ->name('trips.checkin');
    });

Route::middleware(['auth', 'role:admin,super_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/dashboard', [BookingManagementController::class, 'index'])->name('dashboard');
        Route::patch('/bookings/{booking}/approve', [BookingManagementController::class, 'approve'])
            ->name('bookings.approve');
        Route::patch('/bookings/{booking}/reject', [BookingManagementController::class, 'reject'])
            ->name('bookings.reject');
        Route::post('/bookings/{booking}/return', [BookingManagementController::class, 'recordReturn'])
            ->name('bookings.return');

        Route::post('/vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
        Route::patch('/vehicles/{vehicle}/status', [VehicleController::class, 'updateStatus'])
            ->name('vehicles.status');
        Route::post('/vehicles/{vehicle}/maintenance', [VehicleController::class, 'storeMaintenance'])
            ->name('vehicles.maintenance.store');

        Route::post('/drivers', [VehicleController::class, 'storeDriver'])->name('drivers.store');

        Route::get('/reports/export-csv', [ReportController::class, 'exportCsv'])->name('reports.export');
    });
