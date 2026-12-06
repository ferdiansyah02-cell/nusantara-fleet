<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DriverCheckOutRequest extends FormRequest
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
     * Aturan validasi pencatatan KM awal keberangkatan pengemudi.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'start_odometer' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
