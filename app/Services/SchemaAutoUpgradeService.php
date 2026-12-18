<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Driver;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SchemaAutoUpgradeService
{
    /**
     * Memastikan skema database produksi/serverless (mis. TiDB Cloud dari versi v1)
     * otomatis ditingkatkan ke skema multi-cabang v2 tanpa kehilangan data lama,
     * serta melengkapi akun demo RBAC baru apabila belum ada.
     *
     * @return bool  True bila skema & data awal sudah terverifikasi lengkap.
     */
    public function ensureUpgraded(): bool
    {
        // Hanya jalankan peningkatan apabila seluruh tabel inti v1 sudah ada
        foreach (['divisions', 'users', 'vehicles', 'bookings', 'vehicle_logs'] as $coreTable) {
            if (! Schema::hasTable($coreTable)) {
                return false;
            }
        }

        $isAlreadyCurrent = Schema::hasTable('branches')
            && Schema::hasTable('booking_approvals')
            && Schema::hasTable('drivers')
            && Schema::hasTable('maintenance_records')
            && Schema::hasTable('notifications')
            && Schema::hasColumn('users', 'branch_id')
            && Schema::hasColumn('vehicles', 'branch_id')
            && Schema::hasColumn('vehicles', 'last_service_odometer')
            && Schema::hasColumn('vehicles', 'service_interval_km')
            && Schema::hasColumn('vehicles', 'stnk_expiry')
            && Schema::hasColumn('vehicles', 'kir_expiry')
            && Schema::hasColumn('vehicles', 'insurance_expiry')
            && Schema::hasColumn('bookings', 'branch_id')
            && Schema::hasColumn('bookings', 'driver_id')
            && Schema::hasColumn('bookings', 'return_reminder_sent_at')
            && Schema::hasColumn('vehicle_logs', 'fuel_cost')
            && Schema::hasColumn('vehicle_logs', 'toll_cost')
            && Schema::hasColumn('vehicle_logs', 'other_cost');

        if (! $isAlreadyCurrent) {
            $this->upgradeTablesAndColumns();
        }

        return $this->ensureDemoRecordsExist();
    }

    /**
     * Membuat tabel-tabel baru dan menambahkan kolom v2 secara idempoten.
     *
     * @return void
     */
    private function upgradeTablesAndColumns(): void
    {
        $driverName = DB::getDriverName();

        if (! Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name', 120);
                $table->string('city', 80);
                $table->string('timezone', 50)->default('Asia/Jakarta');
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('users', 'branch_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->unsignedBigInteger('branch_id')->nullable()->after('id');
                $table->index(['branch_id', 'role'], 'idx_users_branch_role');
            });
        }

        if (in_array($driverName, ['mysql', 'mariadb'], true)) {
            try {
                DB::statement(
                    "ALTER TABLE `users` MODIFY COLUMN `role` ENUM('employee','admin','super_admin','division_head','driver') NOT NULL DEFAULT 'employee'"
                );
            } catch (Throwable) {
                // Abaikan bila definisi enum sudah mutakhir
            }
        }

        if (! Schema::hasColumn('vehicles', 'branch_id')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->unsignedBigInteger('branch_id')->nullable()->after('id');
                $table->index(['branch_id', 'status', 'type'], 'idx_vehicles_branch_status_type');
            });
        }

        if (! Schema::hasColumn('vehicles', 'last_service_odometer')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->unsignedInteger('last_service_odometer')->default(0)->after('current_odometer');
            });
        }
        if (! Schema::hasColumn('vehicles', 'service_interval_km')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->unsignedInteger('service_interval_km')->default(10000)->after('last_service_odometer');
            });
        }
        if (! Schema::hasColumn('vehicles', 'stnk_expiry')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->date('stnk_expiry')->nullable()->after('service_interval_km');
            });
        }
        if (! Schema::hasColumn('vehicles', 'kir_expiry')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->date('kir_expiry')->nullable()->after('stnk_expiry');
            });
        }
        if (! Schema::hasColumn('vehicles', 'insurance_expiry')) {
            Schema::table('vehicles', function (Blueprint $table): void {
                $table->date('insurance_expiry')->nullable()->after('kir_expiry');
            });
        }

        if (! Schema::hasTable('drivers')) {
            Schema::create('drivers', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->unsignedBigInteger('branch_id')->nullable();
                $table->string('license_number', 50)->unique();
                $table->enum('license_type', ['SIM_A', 'SIM_B1', 'SIM_B2']);
                $table->date('license_expiry');
                $table->enum('status', ['available', 'on_duty', 'inactive'])->default('available');
                $table->timestamps();

                $table->index(['branch_id', 'status', 'license_type'], 'idx_drivers_branch_status_license');
            });
        }

        if (! Schema::hasColumn('bookings', 'branch_id')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->unsignedBigInteger('branch_id')->nullable()->after('booking_code');
                $table->index(['branch_id', 'status', 'start_time'], 'idx_bookings_branch_status_start');
            });
        }

        if (! Schema::hasColumn('bookings', 'driver_id')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->unsignedBigInteger('driver_id')->nullable()->after('division_id');
                $table->index(['driver_id', 'status', 'start_time', 'end_time'], 'idx_bookings_driver_schedule');
            });
        }

        if (! Schema::hasColumn('bookings', 'return_reminder_sent_at')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->dateTime('return_reminder_sent_at')->nullable()->after('rejection_reason');
                $table->index(['status', 'end_time', 'return_reminder_sent_at'], 'idx_bookings_return_reminder');
            });
        }

        if (in_array($driverName, ['mysql', 'mariadb'], true)) {
            try {
                DB::statement(
                    "ALTER TABLE `bookings` MODIFY COLUMN `status` ENUM('pending','pending_head_approval','pending_admin_approval','approved','rejected','cancelled','completed') NOT NULL DEFAULT 'pending'"
                );
            } catch (Throwable) {
                // Abaikan bila definisi enum sudah mutakhir
            }
        }

        if (! Schema::hasTable('booking_approvals')) {
            Schema::create('booking_approvals', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('booking_id');
                $table->unsignedBigInteger('approver_id');
                $table->enum('level', ['division_head', 'admin']);
                $table->enum('decision', ['approved', 'rejected']);
                $table->text('notes')->nullable();
                $table->dateTime('decided_at');
                $table->timestamps();

                $table->index(['booking_id', 'level'], 'idx_booking_approvals_booking_level');
                $table->index(['approver_id', 'decided_at'], 'idx_booking_approvals_approver_time');
            });
        }

        if (! Schema::hasTable('maintenance_records')) {
            Schema::create('maintenance_records', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('vehicle_id');
                $table->date('service_date');
                $table->unsignedInteger('odometer_at_service');
                $table->string('description', 255);
                $table->decimal('cost', 12, 2)->default(0);
                $table->unsignedBigInteger('recorded_by');
                $table->timestamps();

                $table->index(['vehicle_id', 'service_date'], 'idx_maintenance_vehicle_date');
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('vehicle_logs', 'fuel_cost')) {
            Schema::table('vehicle_logs', function (Blueprint $table): void {
                $table->decimal('fuel_cost', 12, 2)->default(0)->after('distance_km');
            });
        }
        if (! Schema::hasColumn('vehicle_logs', 'toll_cost')) {
            Schema::table('vehicle_logs', function (Blueprint $table): void {
                $table->decimal('toll_cost', 12, 2)->default(0)->after('fuel_cost');
            });
        }
        if (! Schema::hasColumn('vehicle_logs', 'other_cost')) {
            Schema::table('vehicle_logs', function (Blueprint $table): void {
                $table->decimal('other_cost', 12, 2)->default(0)->after('toll_cost');
            });
        }
    }

    /**
     * Memastikan 5 cabang nasional, backfill branch_id pada data lama, serta seluruh
     * akun demo RBAC v2 (super_admin, division_head, driver) tersedia secara idempoten.
     *
     * @return bool  True bila seluruh data awal v2 berhasil diverifikasi.
     */
    private function ensureDemoRecordsExist(): bool
    {
        if (User::query()->count() === 0) {
            (new DatabaseSeeder())->run();

            return User::query()->exists() && Branch::query()->where('code', 'JKT')->exists();
        }

        if (! Branch::query()->where('code', 'JKT')->exists()) {
            (new BranchSeeder())->run();
        }

        $jkt = Branch::query()->where('code', 'JKT')->first();
        $bdg = Branch::query()->where('code', 'BDG')->first();

        if (! $jkt) {
            return false;
        }

        // Backfill branch_id untuk data lama yang masih NULL
        DB::table('users')->whereNull('branch_id')->update(['branch_id' => $jkt->id]);
        DB::table('vehicles')->whereNull('branch_id')->update(['branch_id' => $jkt->id]);
        DB::table('bookings')->whereNull('branch_id')->update(['branch_id' => $jkt->id]);
        DB::table('drivers')->whereNull('branch_id')->update(['branch_id' => $jkt->id]);

        $ops = Division::query()->where('code', 'OPS')->first() ?? Division::query()->first();
        $sls = Division::query()->where('code', 'SLS')->first() ?? $ops;

        if (! $ops) {
            return false;
        }

        // Pastikan akun demo v2 tersedia untuk login cepat tanpa memicu tabrakan unique key
        $this->ensureUser([
            'branch_id' => $jkt->id,
            'division_id' => $ops->id,
            'employee_code' => 'SUP-001',
            'name' => 'Arif Wibowo',
            'email' => 'superadmin@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'phone' => '081210000000',
            'is_active' => true,
        ]);

        if ($bdg) {
            $this->ensureUser([
                'branch_id' => $bdg->id,
                'division_id' => $ops->id,
                'employee_code' => 'ADM-002',
                'name' => 'Dedi Kurniawan',
                'email' => 'admin.bdg@nusantaralogistik.co.id',
                'password' => 'password123',
                'role' => User::ROLE_ADMIN,
                'phone' => '081210000011',
                'is_active' => true,
            ]);
        }

        $this->ensureUser([
            'branch_id' => $jkt->id,
            'division_id' => $ops->id,
            'employee_code' => 'HD-001',
            'name' => 'Prasetyo Nugroho',
            'email' => 'kadiv.ops@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'phone' => '081210000021',
            'is_active' => true,
        ]);

        $this->ensureUser([
            'branch_id' => $jkt->id,
            'division_id' => $sls->id,
            'employee_code' => 'HD-002',
            'name' => 'Ratna Permata',
            'email' => 'kadiv.sls@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'phone' => '081210000022',
            'is_active' => true,
        ]);

        $driverUser = $this->ensureUser([
            'branch_id' => $jkt->id,
            'division_id' => $ops->id,
            'employee_code' => 'DRV-001',
            'name' => 'Slamet Riyadi',
            'email' => 'driver.jkt@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'phone' => '081210000031',
            'is_active' => true,
        ]);

        if (
            $driverUser
            && ! Driver::query()->where('user_id', $driverUser->id)->exists()
            && ! Driver::query()->where('license_number', '3171-B1-202901')->exists()
        ) {
            Driver::create([
                'user_id' => $driverUser->id,
                'branch_id' => $jkt->id,
                'license_number' => '3171-B1-202901',
                'license_type' => Driver::LICENSE_SIM_B1,
                'license_expiry' => Carbon::now()->addYears(2)->toDateString(),
                'status' => Driver::STATUS_AVAILABLE,
            ]);
        }

        return true;
    }

    /**
     * Membuat akun demo secara idempoten dan aman terhadap tabrakan employee_code unik.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function ensureUser(array $attributes): ?User
    {
        $existing = User::query()->where('email', $attributes['email'])->first();
        if ($existing) {
            return $existing;
        }

        if (User::query()->where('employee_code', $attributes['employee_code'])->exists()) {
            return null;
        }

        return User::create($attributes);
    }
}
