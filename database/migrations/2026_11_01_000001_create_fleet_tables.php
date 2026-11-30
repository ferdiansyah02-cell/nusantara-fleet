<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat skema tabel operasional armada PT. Nusantara Logistik.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('divisions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('division_id')->constrained('divisions')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('employee_code', 30)->unique();
            $table->string('name', 120);
            $table->string('email', 150)->unique();
            $table->string('password');
            $table->enum('role', ['employee', 'admin'])->default('employee');
            $table->string('phone', 25)->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();

            $table->index(['division_id', 'role'], 'idx_users_division_role');
        });

        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('plate_number', 20)->unique();
            $table->string('name', 100);
            $table->enum('type', ['mobil_dinas', 'van_logistik']);
            $table->string('brand', 50);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('capacity');
            $table->unsignedInteger('current_odometer')->default(0);
            $table->enum('status', ['available', 'maintenance', 'inactive'])->default('available');
            $table->timestamps();

            $table->index(['status', 'type'], 'idx_vehicles_status_type');
        });

        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->string('booking_code', 30)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('division_id')->constrained('divisions')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('driver_name', 120);
            $table->string('purpose', 255);
            $table->string('destination', 255);
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled', 'completed'])->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'status', 'start_time', 'end_time'], 'idx_bookings_vehicle_schedule');
            $table->index(['division_id', 'status', 'start_time', 'end_time'], 'idx_bookings_division_period');
            $table->index(['user_id', 'status', 'start_time'], 'idx_bookings_user_status');
        });

        Schema::create('vehicle_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->enum('log_type', [
                'booking_created',
                'approved',
                'rejected',
                'cancelled',
                'checked_out',
                'returned',
                'maintenance',
            ]);
            $table->unsignedInteger('odometer_start')->nullable();
            $table->unsignedInteger('odometer_end')->nullable();
            $table->unsignedInteger('distance_km')->nullable();
            $table->enum('fuel_level', ['empty', 'quarter', 'half', 'three_quarters', 'full'])->nullable();
            $table->enum('condition_status', ['good', 'minor_damage', 'major_damage'])->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('logged_at')->useCurrent();
            $table->timestamps();

            $table->index(['vehicle_id', 'log_type', 'logged_at'], 'idx_vehicle_logs_vehicle_type_time');
            $table->index(['booking_id', 'log_type'], 'idx_vehicle_logs_booking_type');
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Menghapus seluruh tabel dalam urutan relasi terbalik.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('vehicle_logs');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('users');
        Schema::dropIfExists('divisions');
    }
};
