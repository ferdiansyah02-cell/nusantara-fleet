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
