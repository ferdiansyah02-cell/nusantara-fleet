<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DriverCheckInRequest extends FormRequest
{
    /**
     * Mengizinkan hanya pengguna dengan role driver.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()?->isDriver() ?? false;
    }

    /**
     * Aturan validasi pencatatan KM akhir, kondisi kendaraan, dan biaya saat check-in.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'end_odometer' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'fuel_level' => ['required', 'in:empty,quarter,half,three_quarters,full'],
            'condition_status' => ['required', 'in:good,minor_damage,major_damage'],
            'fuel_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'toll_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'other_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
