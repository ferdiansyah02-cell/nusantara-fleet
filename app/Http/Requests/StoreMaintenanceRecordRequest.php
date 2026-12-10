<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMaintenanceRecordRequest extends FormRequest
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
     * Aturan validasi pencatatan servis berkala kendaraan.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'service_date' => ['required', 'date'],
            'odometer_at_service' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'description' => ['required', 'string', 'max:255'],
            'cost' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'restore_available' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Mempertahankan tab aktif saat validasi servis gagal.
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
