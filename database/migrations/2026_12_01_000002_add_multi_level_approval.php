<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan role division_head, status persetujuan berjenjang pada bookings,
     * serta tabel audit booking_approvals.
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
            ])->default('employee')->change();
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->enum('status', [
                'pending',
                'pending_head_approval',
                'pending_admin_approval',
                'approved',
                'rejected',
                'cancelled',
                'completed',
            ])->default('pending')->change();
        });

        Schema::create('booking_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')
                ->constrained('bookings')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->foreignId('approver_id')
                ->constrained('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->enum('level', ['division_head', 'admin']);
            $table->enum('decision', ['approved', 'rejected']);
            $table->text('notes')->nullable();
            $table->dateTime('decided_at');
            $table->timestamps();

            $table->index(['booking_id', 'level'], 'idx_booking_approvals_booking_level');
            $table->index(['approver_id', 'decided_at'], 'idx_booking_approvals_approver_time');
        });
    }

    /**
     * Membatalkan skema persetujuan berjenjang.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('booking_approvals');

        Schema::table('bookings', function (Blueprint $table): void {
            $table->enum('status', [
                'pending',
                'approved',
                'rejected',
                'cancelled',
                'completed',
            ])->default('pending')->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', [
                'employee',
                'admin',
                'super_admin',
            ])->default('employee')->change();
        });
    }
};
