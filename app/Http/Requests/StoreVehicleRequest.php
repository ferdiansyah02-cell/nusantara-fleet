<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVehicleRequest extends FormRequest
{
    /**
     * Mengizinkan hanya administrator.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * Aturan validasi penambahan master kendaraan operasional.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plate_number' => ['required', 'string', 'max:20', 'unique:vehicles,plate_number'],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'in:mobil_dinas,van_logistik'],
            'brand' => ['required', 'string', 'max:50'],
            'year' => ['required', 'integer', 'min:2010', 'max:2030'],
            'capacity' => ['required', 'integer', 'min:1', 'max:30'],
            'current_odometer' => ['required', 'integer', 'min:0'],
        ];
    }
}
