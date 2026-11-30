<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVehicleReturnRequest extends FormRequest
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
     * Aturan validasi pencatatan pengembalian kendaraan.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'end_odometer' => ['required', 'integer', 'min:0'],
            'fuel_level' => ['required', 'in:empty,quarter,half,three_quarters,full'],
            'condition_status' => ['required', 'in:good,minor_damage,major_damage'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
