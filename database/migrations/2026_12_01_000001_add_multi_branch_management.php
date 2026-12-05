<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan tabel cabang (branches), role super_admin, dan relasi branch_id
     * pada tabel users, vehicles, serta bookings untuk operasional multi-cabang.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('city', 80);
            $table->string('timezone', 50)->default('Asia/Jakarta');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('branch_id')
                ->nullable()
                ->after('id')
                ->constrained('branches')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->enum('role', ['employee', 'admin', 'super_admin'])->default('employee')->change();
            $table->index(['branch_id', 'role'], 'idx_users_branch_role');
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->foreignId('branch_id')
                ->nullable()
                ->after('id')
                ->constrained('branches')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->index(['branch_id', 'status', 'type'], 'idx_vehicles_branch_status_type');
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->foreignId('branch_id')
                ->nullable()
                ->after('booking_code')
                ->constrained('branches')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->index(['branch_id', 'status', 'start_time'], 'idx_bookings_branch_status_start');
        });
    }

    /**
     * Membatalkan perubahan skema multi-cabang.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('idx_bookings_branch_status_start');
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropIndex('idx_vehicles_branch_status_type');
            $table->dropConstrainedForeignId('branch_id');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('idx_users_branch_role');
            $table->dropConstrainedForeignId('branch_id');
            $table->enum('role', ['employee', 'admin'])->default('employee')->change();
        });

        Schema::dropIfExists('branches');
    }
};
