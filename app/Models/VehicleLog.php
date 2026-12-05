<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleLog extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'vehicle_id',
        'booking_id',
        'recorded_by',
        'log_type',
        'odometer_start',
        'odometer_end',
        'distance_km',
        'fuel_cost',
        'toll_cost',
        'other_cost',
        'fuel_level',
        'condition_status',
        'notes',
        'logged_at',
    ];

    /**
     * Konversi tipe atribut otomatis.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'odometer_start' => 'integer',
            'odometer_end' => 'integer',
            'distance_km' => 'integer',
            'fuel_cost' => 'float',
            'toll_cost' => 'float',
            'other_cost' => 'float',
            'logged_at' => 'datetime',
        ];
    }

    /**
     * Menghitung total biaya operasional langsung (BBM + tol + lain-lain) pada log ini.
     *
     * @return float
     */
    public function totalOperationalCost(): float
    {
        return round(
            (float) ($this->fuel_cost ?? 0)
            + (float) ($this->toll_cost ?? 0)
            + (float) ($this->other_cost ?? 0),
            2
        );
    }

    /**
     * Kendaraan terkait log.
     *
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * Transaksi peminjaman terkait log.
     *
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Pengguna/Admin/Driver yang mencatat log.
     *
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
