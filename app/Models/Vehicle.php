<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    use HasFactory;

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_MAINTENANCE = 'maintenance';
    public const STATUS_INACTIVE = 'inactive';

    /** @var list<string> */
    protected $fillable = [
        'plate_number',
        'name',
        'type',
        'brand',
        'year',
        'capacity',
        'current_odometer',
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
        ];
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
}
