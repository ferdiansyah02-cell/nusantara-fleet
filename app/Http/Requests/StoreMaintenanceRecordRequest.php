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
     * Mempertahankan fragment tab aktif apabila validasi catatan servis gagal.
     *
     * @return string
     */
    protected function getRedirectUrl(): string
    {
        $tab = $this->input('_tab');
        $fragment = in_array($tab, ['bookings', 'reports', 'vehicles'], true) ? $tab : 'vehicles';
        $url = parent::getRedirectUrl();
        $parts = parse_url($url);
        $base = strtok($url, '#') ?: $url;

        if (is_array($parts)) {
            $query = [];
            if (! empty($parts['query'])) {
                parse_str($parts['query'], $query);
                unset($query['tab']);
            }
            $prefix = (! empty($parts['scheme']) && ! empty($parts['host']))
                ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
                : '';
            $base = $prefix.($parts['path'] ?? '').($query !== [] ? '?'.http_build_query($query) : '');
        }

        return $base.'#'.$fragment;
    }
}
