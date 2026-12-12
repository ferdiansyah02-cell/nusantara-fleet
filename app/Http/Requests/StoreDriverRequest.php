<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDriverRequest extends FormRequest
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
     * Aturan validasi pendaftaran pengemudi pool beserta nomor & masa berlaku SIM.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'division_id' => ['required', 'integer', 'exists:divisions,id'],
            'employee_code' => ['required', 'string', 'max:30', 'unique:users,employee_code'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:6'],
            'phone' => ['nullable', 'string', 'max:25'],
            'license_number' => ['required', 'string', 'max:50', 'unique:drivers,license_number'],
            'license_type' => ['required', 'in:SIM_A,SIM_B1,SIM_B2'],
            'license_expiry' => ['required', 'date'],
        ];
    }

    /**
     * Mengarahkan kembali ke tab Master Armada & Pengemudi (#vehicles) apabila validasi gagal.
     *
     * @return string
     */
    protected function getRedirectUrl(): string
    {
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

        return $base.'#vehicles';
    }
}
