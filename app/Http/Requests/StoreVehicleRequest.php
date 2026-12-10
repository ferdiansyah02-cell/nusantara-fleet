<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVehicleRequest extends FormRequest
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
     * Aturan validasi penambahan master kendaraan operasional, cabang,
     * parameter servis odometer, serta tanggal masa berlaku dokumen.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'plate_number' => ['required', 'string', 'max:20', 'unique:vehicles,plate_number'],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'in:mobil_dinas,van_logistik'],
            'brand' => ['required', 'string', 'max:50'],
            'year' => ['required', 'integer', 'min:2010', 'max:2035'],
            'capacity' => ['required', 'integer', 'min:1', 'max:30'],
            'current_odometer' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'last_service_odometer' => ['nullable', 'integer', 'min:0', 'max:4294967295', 'lte:current_odometer'],
            'service_interval_km' => ['nullable', 'integer', 'min:1000', 'max:100000'],
            'stnk_expiry' => ['nullable', 'date'],
            'kir_expiry' => ['nullable', 'date'],
            'insurance_expiry' => ['nullable', 'date'],
        ];
    }

    /**
     * Mempertahankan tab master armada saat validasi gagal.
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
