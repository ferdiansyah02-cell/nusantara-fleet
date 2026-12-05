<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom biaya operasional perjalanan (fuel_cost, toll_cost, other_cost)
     * pada tabel vehicle_logs untuk analitik Cost per KM.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('vehicle_logs', function (Blueprint $table): void {
            $table->decimal('fuel_cost', 12, 2)->default(0)->after('distance_km');
            $table->decimal('toll_cost', 12, 2)->default(0)->after('fuel_cost');
            $table->decimal('other_cost', 12, 2)->default(0)->after('toll_cost');
        });
    }

    /**
     * Menghapus kolom biaya operasional perjalanan dari vehicle_logs.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('vehicle_logs', function (Blueprint $table): void {
            $table->dropColumn(['fuel_cost', 'toll_cost', 'other_cost']);
        });
    }
};
