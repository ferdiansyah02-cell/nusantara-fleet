<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVehicleStatusRequest extends FormRequest
{
    /**
     * Mengizinkan hanya administrator cabang atau super admin.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * Aturan validasi perubahan status operasional kendaraan.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'in:available,maintenance,inactive'],
        ];
    }

    /**
     * Mengarahkan kembali ke tab Master Armada & Pengemudi (#vehicles) apabila validasi gagal.
     *
     * @return string
     */
    protected function getRedirectUrl(): string
    {
        $base = strtok(parent::getRedirectUrl(), '#') ?: parent::getRedirectUrl();

        return $base.'#vehicles';
    }
}
