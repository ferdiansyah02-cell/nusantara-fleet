<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Division;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Mengisi data awal 4 divisi, 1 admin, 5 karyawan, 12 kendaraan operasional,
     * dan sampel transaksi untuk PT. Nusantara Logistik.
     *
     * @return void
     */
    public function run(): void
    {
        $ops = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);
        $sls = Division::create(['code' => 'SLS', 'name' => 'Penjualan & Kemitraan']);
        $fin = Division::create(['code' => 'FIN', 'name' => 'Keuangan & Umum']);
        $itd = Division::create(['code' => 'ITD', 'name' => 'Teknologi Informasi']);

        $admin = User::create([
            'division_id' => $ops->id,
            'employee_code' => 'ADM-001',
            'name' => 'Budi Santoso',
            'email' => 'admin@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'phone' => '081210000001',
            'is_active' => true,
        ]);

        $rina = User::create([
            'division_id' => $ops->id,
            'employee_code' => 'EMP-001',
            'name' => 'Rina Wijaya',
            'email' => 'rina.wijaya@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000002',
            'is_active' => true,
        ]);

        $dimas = User::create([
            'division_id' => $sls->id,
            'employee_code' => 'EMP-002',
            'name' => 'Dimas Pratama',
            'email' => 'dimas.pratama@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000003',
            'is_active' => true,
        ]);

        $siti = User::create([
            'division_id' => $sls->id,
            'employee_code' => 'EMP-003',
            'name' => 'Siti Rahmawati',
            'email' => 'siti.rahmawati@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000004',
            'is_active' => true,
        ]);

        $hendra = User::create([
            'division_id' => $fin->id,
            'employee_code' => 'EMP-004',
            'name' => 'Hendra Kusuma',
            'email' => 'hendra.kusuma@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000005',
            'is_active' => true,
        ]);

        User::create([
            'division_id' => $itd->id,
            'employee_code' => 'EMP-005',
            'name' => 'Aulia Putri',
            'email' => 'aulia.putri@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000006',
            'is_active' => true,
        ]);

        $vehiclesData = [
            ['B 1021 NLG', 'Toyota Avanza 1.5 G', 'mobil_dinas', 'Toyota', 2023, 7, 24500, 'available'],
            ['B 1022 NLG', 'Toyota Avanza 1.5 G', 'mobil_dinas', 'Toyota', 2023, 7, 21300, 'available'],
            ['B 1023 NLG', 'Mitsubishi Xpander Exceed', 'mobil_dinas', 'Mitsubishi', 2024, 7, 15200, 'available'],
            ['B 1024 NLG', 'Toyota Kijang Innova Zenix', 'mobil_dinas', 'Toyota', 2024, 7, 12800, 'available'],
            ['B 1025 NLG', 'Honda BR-V E CVT', 'mobil_dinas', 'Honda', 2023, 7, 18900, 'available'],
            ['B 1026 NLG', 'Suzuki Ertiga GX', 'mobil_dinas', 'Suzuki', 2022, 7, 34100, 'maintenance'],
            ['B 9101 NLG', 'Daihatsu Gran Max Blind Van', 'van_logistik', 'Daihatsu', 2023, 2, 42150, 'available'],
            ['B 9102 NLG', 'Daihatsu Gran Max Blind Van', 'van_logistik', 'Daihatsu', 2023, 2, 39800, 'available'],
            ['B 9103 NLG', 'Suzuki Carry Box', 'van_logistik', 'Suzuki', 2022, 2, 51200, 'available'],
            ['B 9104 NLG', 'Mitsubishi L300 Box', 'van_logistik', 'Mitsubishi', 2022, 3, 58400, 'available'],
            ['B 9105 NLG', 'Isuzu Traga Blind Van', 'van_logistik', 'Isuzu', 2024, 3, 19600, 'available'],
            ['B 9106 NLG', 'Toyota HiAce Commuter', 'van_logistik', 'Toyota', 2024, 15, 16400, 'available'],
        ];

        $vehicles = [];
        foreach ($vehiclesData as $idx => $v) {
            $vehicles[$idx + 1] = Vehicle::create([
                'plate_number' => $v[0],
                'name' => $v[1],
                'type' => $v[2],
                'brand' => $v[3],
                'year' => $v[4],
                'capacity' => $v[5],
                'current_odometer' => $v[6],
                'status' => $v[7],
            ]);
        }

        $b1 = Booking::create([
            'booking_code' => 'BK-202611-0001',
            'user_id' => $rina->id,
            'vehicle_id' => $vehicles[7]->id,
            'division_id' => $ops->id,
            'driver_name' => 'Rina Wijaya',
            'purpose' => 'Pengiriman sampel kargo ke gudang Marunda',
            'destination' => 'Kawasan Industri Marunda',
            'start_time' => '2026-11-03 08:00:00',
            'end_time' => '2026-11-03 16:00:00',
            'status' => Booking::STATUS_COMPLETED,
            'approved_by' => $admin->id,
            'approved_at' => '2026-11-02 15:00:00',
        ]);

        $b2 = Booking::create([
            'booking_code' => 'BK-202611-0002',
            'user_id' => $dimas->id,
            'vehicle_id' => $vehicles[1]->id,
            'division_id' => $sls->id,
            'driver_name' => 'Dimas Pratama',
            'purpose' => 'Kunjungan klien kontrak tahunan',
            'destination' => 'SCBD Jakarta Selatan',
            'start_time' => '2026-11-05 09:00:00',
            'end_time' => '2026-11-05 14:00:00',
            'status' => Booking::STATUS_COMPLETED,
            'approved_by' => $admin->id,
            'approved_at' => '2026-11-04 16:30:00',
        ]);

        $b3 = Booking::create([
            'booking_code' => 'BK-202611-0003',
            'user_id' => $siti->id,
            'vehicle_id' => $vehicles[4]->id,
            'division_id' => $sls->id,
            'driver_name' => 'Siti Rahmawati',
            'purpose' => 'Presentasi tender logistik',
            'destination' => 'Kawasan Industri Cikarang',
            'start_time' => '2026-11-10 07:30:00',
            'end_time' => '2026-11-10 17:30:00',
            'status' => Booking::STATUS_COMPLETED,
            'approved_by' => $admin->id,
            'approved_at' => '2026-11-09 14:00:00',
        ]);

        $b4 = Booking::create([
            'booking_code' => 'BK-202611-0004',
            'user_id' => $hendra->id,
            'vehicle_id' => $vehicles[2]->id,
            'division_id' => $fin->id,
            'driver_name' => 'Hendra Kusuma',
            'purpose' => 'Pengantaran dokumen pajak & audit',
            'destination' => 'KPP Madya Jakarta Pusat',
            'start_time' => '2026-11-12 08:30:00',
            'end_time' => '2026-11-12 12:30:00',
            'status' => Booking::STATUS_COMPLETED,
            'approved_by' => $admin->id,
            'approved_at' => '2026-11-11 16:00:00',
        ]);

        VehicleLog::create([
            'vehicle_id' => $vehicles[7]->id,
            'booking_id' => $b1->id,
            'recorded_by' => $admin->id,
            'log_type' => 'returned',
            'odometer_start' => 42085,
            'odometer_end' => 42150,
            'distance_km' => 65,
            'fuel_level' => 'three_quarters',
            'condition_status' => 'good',
            'notes' => 'Pengembalian tepat waktu, unit bersih',
            'logged_at' => '2026-11-03 16:10:00',
        ]);

        VehicleLog::create([
            'vehicle_id' => $vehicles[1]->id,
            'booking_id' => $b2->id,
            'recorded_by' => $admin->id,
            'log_type' => 'returned',
            'odometer_start' => 24468,
            'odometer_end' => 24500,
            'distance_km' => 32,
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'notes' => 'BBM diisi penuh kembali',
            'logged_at' => '2026-11-05 14:15:00',
        ]);

        VehicleLog::create([
            'vehicle_id' => $vehicles[4]->id,
            'booking_id' => $b3->id,
            'recorded_by' => $admin->id,
            'log_type' => 'returned',
            'odometer_start' => 12690,
            'odometer_end' => 12800,
            'distance_km' => 110,
            'fuel_level' => 'half',
            'condition_status' => 'good',
            'notes' => 'Perjalanan tol lancar tanpa kendala',
            'logged_at' => '2026-11-10 17:40:00',
        ]);

        VehicleLog::create([
            'vehicle_id' => $vehicles[2]->id,
            'booking_id' => $b4->id,
            'recorded_by' => $admin->id,
            'log_type' => 'returned',
            'odometer_start' => 21275,
            'odometer_end' => 21300,
            'distance_km' => 25,
            'fuel_level' => 'three_quarters',
            'condition_status' => 'minor_damage',
            'notes' => 'Goresan halus pada bumper belakang kiri',
            'logged_at' => '2026-11-12 12:45:00',
        ]);
    }
}
