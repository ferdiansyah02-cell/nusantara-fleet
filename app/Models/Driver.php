<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Driver extends Model
{
    use HasFactory;

    public const LICENSE_SIM_A = 'SIM_A';
    public const LICENSE_SIM_B1 = 'SIM_B1';
    public const LICENSE_SIM_B2 = 'SIM_B2';

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_ON_DUTY = 'on_duty';
    public const STATUS_INACTIVE = 'inactive';

    /** Urutan tingkatan kompetensi SIM untuk validasi jenis kendaraan */
    public const LICENSE_RANKS = [
        self::LICENSE_SIM_A => 1,
        self::LICENSE_SIM_B1 => 2,
        self::LICENSE_SIM_B2 => 3,
    ];

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'branch_id',
        'license_number',
        'license_type',
        'license_expiry',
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
            'license_expiry' => 'date',
        ];
    }

    /**
     * Akun pengguna pengemudi.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Cabang penempatan pengemudi.
     *
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Daftar penugasan perjalanan pengemudi ini.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
