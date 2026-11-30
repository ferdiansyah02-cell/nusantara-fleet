<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';

    /** Status yang masih memblokir ketersediaan kendaraan */
    public const ACTIVE_BLOCKING_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
    ];

    /** @var list<string> */
    protected $fillable = [
        'booking_code',
        'user_id',
        'vehicle_id',
        'division_id',
        'driver_name',
        'purpose',
        'destination',
        'start_time',
        'end_time',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    /**
     * Konversi tipe atribut waktu.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * Karyawan pemohon peminjaman.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Kendaraan yang dipinjam.
     *
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * Snapshot divisi saat peminjaman diajukan.
     *
     * @return BelongsTo<Division, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /**
     * Administrator yang memproses persetujuan/penolakan.
     *
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Seluruh log perubahan terkait transaksi ini.
     *
     * @return HasMany<VehicleLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(VehicleLog::class);
    }

    /**
     * Log pengembalian kendaraan (jika sudah selesai).
     *
     * @return HasOne<VehicleLog, $this>
     */
    public function returnLog(): HasOne
    {
        return $this->hasOne(VehicleLog::class)->where('log_type', 'returned');
    }
}
