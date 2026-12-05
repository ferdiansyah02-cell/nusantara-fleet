<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingApproval extends Model
{
    use HasFactory;

    public const LEVEL_DIVISION_HEAD = 'division_head';
    public const LEVEL_ADMIN = 'admin';

    public const DECISION_APPROVED = 'approved';
    public const DECISION_REJECTED = 'rejected';

    /** @var list<string> */
    protected $fillable = [
        'booking_id',
        'approver_id',
        'level',
        'decision',
        'notes',
        'decided_at',
    ];

    /**
     * Konversi tipe atribut otomatis.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    /**
     * Transaksi peminjaman yang diputuskan.
     *
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Pejabat/admin yang mengambil keputusan persetujuan.
     *
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
