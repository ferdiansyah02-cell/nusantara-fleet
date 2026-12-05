<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan atribut perawatan preventif berbasis odometer & masa berlaku dokumen
     * pada tabel vehicles, serta membuat tabel riwayat servis maintenance_records.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table): void {
            $table->unsignedInteger('last_service_odometer')->default(0)->after('current_odometer');
            $table->unsignedInteger('service_interval_km')->default(10000)->after('last_service_odometer');
            $table->date('stnk_expiry')->nullable()->after('service_interval_km');
            $table->date('kir_expiry')->nullable()->after('stnk_expiry');
            $table->date('insurance_expiry')->nullable()->after('kir_expiry');
        });

        Schema::create('maintenance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')
                ->constrained('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->date('service_date');
            $table->unsignedInteger('odometer_at_service');
            $table->string('description', 255);
            $table->decimal('cost', 12, 2)->default(0);
            $table->foreignId('recorded_by')
                ->constrained('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'service_date'], 'idx_maintenance_vehicle_date');
        });
    }

    /**
     * Membatalkan skema perawatan preventif dan masa berlaku dokumen.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('maintenance_records');

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropColumn([
                'last_service_odometer',
                'service_interval_km',
                'stnk_expiry',
                'kir_expiry',
                'insurance_expiry',
            ]);
        });
    }
};
