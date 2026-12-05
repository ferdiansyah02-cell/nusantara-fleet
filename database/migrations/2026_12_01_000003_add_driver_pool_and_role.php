<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan role driver, tabel master drivers, dan kolom driver_id pada bookings.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', [
                'employee',
                'admin',
                'super_admin',
                'division_head',
                'driver',
            ])->default('employee')->change();
        });

        Schema::create('drivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->foreignId('branch_id')
                ->nullable()
                ->constrained('branches')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->string('license_number', 50)->unique();
            $table->enum('license_type', ['SIM_A', 'SIM_B1', 'SIM_B2']);
            $table->date('license_expiry');
            $table->enum('status', ['available', 'on_duty', 'inactive'])->default('available');
            $table->timestamps();

            $table->index(['branch_id', 'status', 'license_type'], 'idx_drivers_branch_status_license');
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->foreignId('driver_id')
                ->nullable()
                ->after('division_id')
                ->constrained('drivers')
                ->cascadeOnUpdate()
                ->nullOnDelete();

            $table->index(
                ['driver_id', 'status', 'start_time', 'end_time'],
                'idx_bookings_driver_schedule'
            );
        });
    }

    /**
     * Membatalkan skema master pengemudi dan role driver.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('idx_bookings_driver_schedule');
            $table->dropConstrainedForeignId('driver_id');
        });

        Schema::dropIfExists('drivers');

        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', [
                'employee',
                'admin',
                'super_admin',
                'division_head',
            ])->default('employee')->change();
        });
    }
};
