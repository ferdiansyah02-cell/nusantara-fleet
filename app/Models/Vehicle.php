<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    use HasFactory;

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_INACTIVE = 'inactive';

    public const TYPE_MOBIL_DINAS = 'mobil_dinas';
    public const TYPE_VAN_LOGISTIK = 'van_logistik';

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'plate_number',
        'name',
        'type',
        'brand',
        'year',
        'capacity',
        'current_odometer',
        'last_service_odometer',
        'service_interval_km',
        'stnk_expiry',
        'kir_expiry',
        'insurance_expiry',
        'status',
    ];

    /**
     * Konversi tipe atribut otomatis.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'capacity' => 'integer',
            'current_odometer' => 'integer',
            'last_service_odometer' => 'integer',
            'service_interval_km' => 'integer',
            'stnk_expiry' => 'date',
            'kir_expiry' => 'date',
            'insurance_expiry' => 'date',
        ];
    }

    /**
     * Menghitung selisih kilometer sejak servis berkala terakhir.
     *
     * @return int
     */
    public function kmSinceLastService(): int
    {
        $lastService = (int) ($this->last_service_odometer ?? 0);

        return max(0, (int) $this->current_odometer - $lastService);
    }

    /**
     * Memeriksa apakah kendaraan telah melewati atau mencapai batas interval servis odometer.
     *
     * @return bool
     */
    public function isServiceDue(): bool
    {
        $interval = (int) ($this->service_interval_km ?: 10000);

        return $this->kmSinceLastService() >= $interval;
    }

    /**
     * Mengembalikan daftar dokumen kendaraan yang kedaluwarsa atau jatuh tempo dalam N hari.
     *
     * @param  Carbon|null  $referenceDate  Tanggal acuan pengecekan.
     * @param  int  $withinDays  Ambang peringatan hari jatuh tempo (default 30 hari).
     * @return list<array{document: string, expiry_date: string, days_remaining: int, is_expired: bool}>
     */
    public function expiringDocuments(?Carbon $referenceDate = null, int $withinDays = 30): array
    {
        $today = ($referenceDate ?? Carbon::now())->copy()->startOfDay();
        $documents = [
            'STNK' => $this->stnk_expiry,
            'KIR' => $this->kir_expiry,
            'Asuransi' => $this->insurance_expiry,
        ];

        $alerts = [];
        foreach ($documents as $label => $expiryDate) {
            if (! $expiryDate instanceof Carbon) {
                continue;
            }

            $daysRemaining = (int) $today->diffInDays($expiryDate->copy()->startOfDay(), false);
            if ($daysRemaining <= $withinDays) {
                $alerts[] = [
                    'document' => $label,
                    'expiry_date' => $expiryDate->format('Y-m-d'),
                    'days_remaining' => $daysRemaining,
                    'is_expired' => $daysRemaining < 0,
                ];
            }
        }

        return $alerts;
    }

    /**
     * Cabang penempatan kendaraan.
     *
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Riwayat peminjaman kendaraan ini.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Catatan log odometer, status, dan kondisi kendaraan.
     *
     * @return HasMany<VehicleLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(VehicleLog::class);
    }

    /**
     * Riwayat perawatan preventif kendaraan ini.
     *
     * @return HasMany<MaintenanceRecord, $this>
     */
    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class);
    }
}
