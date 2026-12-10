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
     * Mempertahankan tab master armada saat validasi status gagal.
     *
     * @return string
     */
    protected function getRedirectUrl(): string
    {
        $url = parent::getRedirectUrl();
        $tab = $this->input('_tab');
        $targetTab = (is_string($tab) && in_array($tab, ['bookings', 'reports', 'vehicles'], true))
            ? $tab
            : 'vehicles';
        $base = strtok($url, '#') ?: $url;

        return $base.'#'.$targetTab;
    }
}
