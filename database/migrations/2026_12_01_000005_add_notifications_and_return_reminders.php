<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel standar notifications untuk channel database dan menambahkan
     * kolom return_reminder_sent_at pada tabel bookings.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dateTime('return_reminder_sent_at')->nullable()->after('rejection_reason');
            $table->index(
                ['status', 'end_time', 'return_reminder_sent_at'],
                'idx_bookings_return_reminder'
            );
        });
    }

    /**
     * Membatalkan skema notifikasi database dan penanda pengingat pengembalian.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('idx_bookings_return_reminder');
            $table->dropColumn('return_reminder_sent_at');
        });

        Schema::dropIfExists('notifications');
    }
};
