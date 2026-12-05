<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLE_EMPLOYEE = 'employee';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_DIVISION_HEAD = 'division_head';
    public const ROLE_DRIVER = 'driver';

    /** @var list<string> */
    protected $fillable = [
        'branch_id',
        'division_id',
        'employee_code',
        'name',
        'email',
        'password',
        'role',
        'phone',
        'is_active',
    ];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token'];

    /**
     * Konversi tipe atribut otomatis.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Memeriksa apakah pengguna memiliki peran administrator cabang maupun super admin.
     *
     * @return bool
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, [self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN], true);
    }

    /**
     * Memeriksa apakah pengguna adalah super admin lintas cabang.
     *
     * @return bool
     */
    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /**
     * Memeriksa apakah pengguna adalah admin cabang tunggal.
     *
     * @return bool
     */
    public function isBranchAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Memeriksa apakah pengguna adalah Kepala Divisi (Division Head).
     *
     * @return bool
     */
    public function isDivisionHead(): bool
    {
        return $this->role === self::ROLE_DIVISION_HEAD;
    }

    /**
     * Memeriksa apakah pengguna adalah pengemudi pool (Driver).
     *
     * @return bool
     */
    public function isDriver(): bool
    {
        return $this->role === self::ROLE_DRIVER;
    }

    /**
     * Memeriksa apakah pengguna adalah karyawan pemohon standar.
     *
     * @return bool
     */
    public function isEmployee(): bool
    {
        return $this->role === self::ROLE_EMPLOYEE;
    }

    /**
     * Menghasilkan label role yang ramah tampilan antarmuka.
     *
     * @return string
     */
    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_SUPER_ADMIN => 'Super Admin',
            self::ROLE_ADMIN => 'Admin Cabang',
            self::ROLE_DIVISION_HEAD => 'Kepala Divisi',
            self::ROLE_DRIVER => 'Pengemudi',
            default => 'Karyawan',
        };
    }

    /**
     * Menghasilkan URL portal beranda sesuai peran RBAC pengguna.
     *
     * @return string
     */
    public function portalRoute(): string
    {
        if ($this->isAdmin()) {
            return route('admin.dashboard');
        }

        if ($this->isDivisionHead()) {
            return route('division-head.approvals.index');
        }

        if ($this->isDriver()) {
            return route('driver.trips.index');
        }

        return route('employee.bookings.index');
    }

    /**
     * Menentukan ID cabang efektif untuk scoping data:
     * super_admin bebas memilih filter cabang (atau null = semua cabang),
     * sedangkan role lain terkunci pada branch_id miliknya sendiri.
     *
     * @param  int|null  $requestedBranchId  Filter cabang yang diminta dari query string.
     * @return int|null
     */
    public function effectiveBranchId(?int $requestedBranchId = null): ?int
    {
        if ($this->isSuperAdmin()) {
            return $requestedBranchId;
        }

        return $this->branch_id;
    }

    /**
     * Cabang operasional tempat pengguna bernaung.
     *
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Divisi asal pengguna.
     *
     * @return BelongsTo<Division, $this>
     */
    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    /**
     * Riwayat pengajuan peminjaman oleh pengguna ini.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Profil master pengemudi apabila user memiliki role driver.
     *
     * @return HasOne<Driver, $this>
     */
    public function driverProfile(): HasOne
    {
        return $this->hasOne(Driver::class);
    }

    /**
     * Riwayat keputusan persetujuan berjenjang yang dibuat oleh pejabat ini.
     *
     * @return HasMany<BookingApproval, $this>
     */
    public function approvalDecisions(): HasMany
    {
        return $this->hasMany(BookingApproval::class, 'approver_id');
    }
}
