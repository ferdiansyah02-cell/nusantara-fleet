<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVehicleRequest;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VehicleController extends Controller
{
    /**
     * Menambahkan unit kendaraan operasional baru ke master armada.
     *
     * @param  StoreVehicleRequest  $request  Request tervalidasi kendaraan baru.
     * @return RedirectResponse
     */
    public function store(StoreVehicleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Vehicle::create(array_merge($validated, ['status' => Vehicle::STATUS_AVAILABLE]));

        return back()->with('success', "Unit {$validated['plate_number']} berhasil ditambahkan.");
    }

    /**
     * Memperbarui status operasional kendaraan (available, maintenance, inactive).
     *
     * @param  Request  $request  Request berisi status baru.
     * @param  Vehicle  $vehicle  Kendaraan target.
     * @return RedirectResponse
     */
    public function updateStatus(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:available,maintenance,inactive'],
        ]);

        $vehicle->update(['status' => $validated['status']]);

        return back()->with('success', "Status {$vehicle->plate_number} diperbarui menjadi {$validated['status']}.");
    }
}
