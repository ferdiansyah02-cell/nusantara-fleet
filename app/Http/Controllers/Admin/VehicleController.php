<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BookingDomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDriverRequest;
use App\Http\Requests\StoreMaintenanceRecordRequest;
use App\Http\Requests\StoreVehicleRequest;
use App\Http\Requests\UpdateVehicleStatusRequest;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class VehicleController extends Controller
{
    /**
     * @param  BookingService  $bookingService  Layanan bisnis operasional armada & perawatan.
     */
    public function __construct(private readonly BookingService $bookingService)
    {
    }

    /**
     * Menambahkan unit kendaraan operasional baru ke master armada (ter-scope cabang).
     *
     * @param  StoreVehicleRequest  $request  Request tervalidasi kendaraan baru.
     * @return RedirectResponse
     */
    public function store(StoreVehicleRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $branchId = $user->isSuperAdmin()
            ? ($validated['branch_id'] ?? $user->branch_id)
            : $user->branch_id;

        Vehicle::create(array_merge($validated, [
            'branch_id' => $branchId,
            'last_service_odometer' => $validated['last_service_odometer'] ?? $validated['current_odometer'],
            'service_interval_km' => $validated['service_interval_km'] ?? 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]));

        return $this->redirectBackToTab('vehicles')
            ->with('success', "Unit {$validated['plate_number']} berhasil ditambahkan.");
    }

    /**
     * Memperbarui status operasional kendaraan (available, maintenance, inactive).
     *
     * @param  UpdateVehicleStatusRequest  $request  Request tervalidasi berisi status baru.
     * @param  Vehicle  $vehicle  Kendaraan target.
     * @return RedirectResponse
     */
    public function updateStatus(UpdateVehicleStatusRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $user = $request->user();
        if (! $user->isSuperAdmin() && $user->branch_id !== null && $vehicle->branch_id !== null && $user->branch_id !== $vehicle->branch_id) {
            abort(403, 'Anda tidak berwenang mengubah status armada cabang lain.');
        }

        $validated = $request->validated();
        $vehicle->update(['status' => $validated['status']]);

        return $this->redirectBackToTab('vehicles')
            ->with('success', "Status {$vehicle->plate_number} diperbarui menjadi {$validated['status']}.");
    }

    /**
     * Mencatat pelaksanaan servis berkala kendaraan dan memperbarui last_service_odometer.
     *
     * @param  StoreMaintenanceRecordRequest  $request  Request tervalidasi riwayat servis.
     * @param  Vehicle  $vehicle  Kendaraan yang diservis.
     * @return RedirectResponse
     */
    public function storeMaintenance(StoreMaintenanceRecordRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $tab = $this->resolveTab($request->input('_tab'));

        try {
            $record = $this->bookingService->recordMaintenance(
                $vehicle,
                $request->user(),
                $request->validated()
            );

            return $this->redirectBackToTab($tab)
                ->with(
                    'success',
                    "Servis {$vehicle->plate_number} pada KM ".number_format($record->odometer_at_service).' berhasil dicatat.'
                );
        } catch (BookingDomainException $e) {
            return $this->redirectBackToTab($tab)->withErrors(['admin' => $e->getMessage()]);
        }
    }

    /**
     * Mendaftarkan pengemudi pool baru beserta akun login role driver dan data SIM.
     *
     * @param  StoreDriverRequest  $request  Request tervalidasi pengemudi baru.
     * @return RedirectResponse
     */
    public function storeDriver(StoreDriverRequest $request): RedirectResponse
    {
        $admin = $request->user();
        $validated = $request->validated();

        $branchId = $admin->isSuperAdmin()
            ? ($validated['branch_id'] ?? $admin->branch_id)
            : $admin->branch_id;

        DB::transaction(function () use ($validated, $branchId): void {
            $driverUser = User::create([
                'branch_id' => $branchId,
                'division_id' => $validated['division_id'],
                'employee_code' => $validated['employee_code'],
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'] ?? 'password123',
                'role' => User::ROLE_DRIVER,
                'phone' => $validated['phone'] ?? null,
                'is_active' => true,
            ]);

            Driver::create([
                'user_id' => $driverUser->id,
                'branch_id' => $branchId,
                'license_number' => $validated['license_number'],
                'license_type' => $validated['license_type'],
                'license_expiry' => $validated['license_expiry'],
                'status' => Driver::STATUS_AVAILABLE,
            ]);
        });

        return $this->redirectBackToTab('vehicles')
            ->with('success', "Pengemudi {$validated['name']} ({$validated['license_type']}) berhasil didaftarkan.");
    }

    /**
     * Memvalidasi nama tab tujuan agar aman disematkan sebagai fragment URL redirect.
     *
     * @param  mixed  $rawTab  Nilai _tab dari form.
     * @return string|null
     */
    private function resolveTab(mixed $rawTab): ?string
    {
        return in_array($rawTab, ['bookings', 'reports', 'vehicles'], true) ? $rawTab : null;
    }

    /**
     * Mengembalikan redirect ke URL sebelumnya sambil mempertahankan fragment tab aktif.
     *
     * @param  string|null  $tab  Nama tab target (bookings, reports, vehicles).
     * @return RedirectResponse
     */
    private function redirectBackToTab(?string $tab): RedirectResponse
    {
        $previous = url()->previous(route('admin.dashboard'));
        $base = strtok($previous, '#') ?: $previous;

        return $tab !== null
            ? redirect()->to($base.'#'.$tab)
            : back();
    }
}
