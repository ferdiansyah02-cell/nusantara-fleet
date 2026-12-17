<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\BookingApproval;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Driver;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Mengisi data awal 5 cabang nasional, 4 divisi, seluruh role RBAC
     * (super_admin, admin, division_head, driver, employee), master armada
     * beserta masa berlaku dokumen & catatan perawatan, serta sampel transaksi.
     *
     * @return void
     */
    public function run(): void
    {
        $this->call(BranchSeeder::class);

        $jkt = Branch::query()->where('code', 'JKT')->firstOrFail();
        $bdg = Branch::query()->where('code', 'BDG')->firstOrFail();
        $sby = Branch::query()->where('code', 'SBY')->firstOrFail();
        $smg = Branch::query()->where('code', 'SMG')->firstOrFail();
        $mdn = Branch::query()->where('code', 'MDN')->firstOrFail();

        $ops = Division::query()->firstOrCreate(['code' => 'OPS'], ['name' => 'Operasional & Logistik']);
        $sls = Division::query()->firstOrCreate(['code' => 'SLS'], ['name' => 'Penjualan & Kemitraan']);
        $fin = Division::query()->firstOrCreate(['code' => 'FIN'], ['name' => 'Keuangan & Umum']);
        $itd = Division::query()->firstOrCreate(['code' => 'ITD'], ['name' => 'Teknologi Informasi']);

        $this->seedUser([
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

        $adminJkt = $this->seedUser([
            'branch_id' => $jkt->id,
            'division_id' => $ops->id,
            'employee_code' => 'ADM-001',
            'name' => 'Budi Santoso',
            'email' => 'admin@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'phone' => '081210000001',
            'is_active' => true,
        ]);

        $adminBdg = $this->seedUser([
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

        $kadivOps = $this->seedUser([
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

        $kadivSls = $this->seedUser([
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

        $rina = $this->seedUser([
            'branch_id' => $jkt->id,
            'division_id' => $ops->id,
            'employee_code' => 'EMP-001',
            'name' => 'Rina Wijaya',
            'email' => 'rina.wijaya@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000002',
            'is_active' => true,
        ]);

        $dimas = $this->seedUser([
            'branch_id' => $jkt->id,
            'division_id' => $sls->id,
            'employee_code' => 'EMP-002',
            'name' => 'Dimas Pratama',
            'email' => 'dimas.pratama@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000003',
            'is_active' => true,
        ]);

        $siti = $this->seedUser([
            'branch_id' => $jkt->id,
            'division_id' => $sls->id,
            'employee_code' => 'EMP-003',
            'name' => 'Siti Rahmawati',
            'email' => 'siti.rahmawati@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000004',
            'is_active' => true,
        ]);

        $hendra = $this->seedUser([
            'branch_id' => $jkt->id,
            'division_id' => $fin->id,
            'employee_code' => 'EMP-004',
            'name' => 'Hendra Kusuma',
            'email' => 'hendra.kusuma@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000005',
            'is_active' => true,
        ]);

        $this->seedUser([
            'branch_id' => $bdg->id,
            'division_id' => $itd->id,
            'employee_code' => 'EMP-005',
            'name' => 'Aulia Putri',
            'email' => 'aulia.putri@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081210000006',
            'is_active' => true,
        ]);

        $driverUserJkt1 = $this->seedUser([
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

        $driverUserJkt2 = $this->seedUser([
            'branch_id' => $jkt->id,
            'division_id' => $ops->id,
            'employee_code' => 'DRV-002',
            'name' => 'Agus Supriyadi',
            'email' => 'driver2.jkt@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'phone' => '081210000032',
            'is_active' => true,
        ]);

        $driverUserBdg = $this->seedUser([
            'branch_id' => $bdg->id,
            'division_id' => $ops->id,
            'employee_code' => 'DRV-003',
            'name' => 'Cecep Mulyana',
            'email' => 'driver.bdg@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'phone' => '081210000033',
            'is_active' => true,
        ]);

        $driver1 = $this->seedDriver($driverUserJkt1, [
            'branch_id' => $jkt->id,
            'license_number' => '3171-B1-202901',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => Carbon::now()->addYears(2)->toDateString(),
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->seedDriver($driverUserJkt2, [
            'branch_id' => $jkt->id,
            'license_number' => '3171-A-202811',
            'license_type' => Driver::LICENSE_SIM_A,
            'license_expiry' => Carbon::now()->addMonths(18)->toDateString(),
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->seedDriver($driverUserBdg, [
            'branch_id' => $bdg->id,
            'license_number' => '3273-B2-202905',
            'license_type' => Driver::LICENSE_SIM_B2,
            'license_expiry' => Carbon::now()->addYears(3)->toDateString(),
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $now = Carbon::now();
        $vehiclesData = [
            // Pusat Jakarta (8 unit)
            [$jkt->id, 'B 1021 NLG', 'Toyota Avanza 1.5 G', 'mobil_dinas', 'Toyota', 2023, 7, 24500, 20000, 10000, $now->copy()->addMonths(8)->toDateString(), null, $now->copy()->addMonths(9)->toDateString(), 'available'],
            [$jkt->id, 'B 1022 NLG', 'Toyota Avanza 1.5 G', 'mobil_dinas', 'Toyota', 2023, 7, 21300, 10500, 10000, $now->copy()->addMonths(6)->toDateString(), null, $now->copy()->addMonths(6)->toDateString(), 'available'],
            [$jkt->id, 'B 1023 NLG', 'Mitsubishi Xpander Exceed', 'mobil_dinas', 'Mitsubishi', 2024, 7, 15200, 10000, 10000, $now->copy()->addDays(18)->toDateString(), null, $now->copy()->addMonths(10)->toDateString(), 'available'],
            [$jkt->id, 'B 1024 NLG', 'Toyota Kijang Innova Zenix', 'mobil_dinas', 'Toyota', 2024, 7, 12800, 10000, 10000, $now->copy()->addMonths(11)->toDateString(), null, $now->copy()->addMonths(11)->toDateString(), 'available'],
            [$jkt->id, 'B 1025 NLG', 'Honda BR-V E CVT', 'mobil_dinas', 'Honda', 2023, 7, 18900, 10000, 10000, $now->copy()->addMonths(7)->toDateString(), null, $now->copy()->addMonths(7)->toDateString(), 'available'],
            [$jkt->id, 'B 1026 NLG', 'Suzuki Ertiga GX', 'mobil_dinas', 'Suzuki', 2022, 7, 34100, 23500, 10000, $now->copy()->addMonths(5)->toDateString(), null, $now->copy()->addMonths(5)->toDateString(), 'maintenance'],
            [$jkt->id, 'B 9101 NLG', 'Daihatsu Gran Max Blind Van', 'van_logistik', 'Daihatsu', 2023, 2, 42150, 40000, 10000, $now->copy()->addMonths(9)->toDateString(), $now->copy()->addDays(22)->toDateString(), $now->copy()->addMonths(8)->toDateString(), 'available'],
            [$jkt->id, 'B 9102 NLG', 'Daihatsu Gran Max Blind Van', 'van_logistik', 'Daihatsu', 2023, 2, 39800, 30000, 10000, $now->copy()->addMonths(8)->toDateString(), $now->copy()->addMonths(4)->toDateString(), $now->copy()->addMonths(8)->toDateString(), 'available'],
            // Cabang Bandung, Surabaya, Semarang, Medan
            [$bdg->id, 'D 8103 NLG', 'Suzuki Carry Box', 'van_logistik', 'Suzuki', 2022, 2, 51200, 45000, 10000, $now->copy()->addMonths(7)->toDateString(), $now->copy()->addMonths(5)->toDateString(), $now->copy()->addMonths(7)->toDateString(), 'available'],
            [$sby->id, 'L 9104 NLG', 'Mitsubishi L300 Box', 'van_logistik', 'Mitsubishi', 2022, 3, 58400, 50000, 10000, $now->copy()->addMonths(9)->toDateString(), $now->copy()->addMonths(6)->toDateString(), $now->copy()->addMonths(9)->toDateString(), 'available'],
            [$smg->id, 'H 9105 NLG', 'Isuzu Traga Blind Van', 'van_logistik', 'Isuzu', 2024, 3, 19600, 10000, 10000, $now->copy()->addMonths(10)->toDateString(), $now->copy()->addMonths(6)->toDateString(), $now->copy()->addMonths(10)->toDateString(), 'available'],
            [$mdn->id, 'BK 9106 NLG', 'Toyota HiAce Commuter', 'van_logistik', 'Toyota', 2024, 15, 16400, 10000, 10000, $now->copy()->addMonths(10)->toDateString(), $now->copy()->addMonths(6)->toDateString(), $now->copy()->addMonths(10)->toDateString(), 'available'],
        ];

        $vehicles = [];
        foreach ($vehiclesData as $idx => $v) {
            $vehicles[$idx + 1] = Vehicle::query()->firstOrCreate(
                ['plate_number' => $v[1]],
                [
                    'branch_id' => $v[0],
                    'name' => $v[2],
                    'type' => $v[3],
                    'brand' => $v[4],
                    'year' => $v[5],
                    'capacity' => $v[6],
                    'current_odometer' => $v[7],
                    'last_service_odometer' => $v[8],
                    'service_interval_km' => $v[9],
                    'stnk_expiry' => $v[10],
                    'kir_expiry' => $v[11],
                    'insurance_expiry' => $v[12],
                    'status' => $v[13],
                ]
            );
        }

        MaintenanceRecord::query()->firstOrCreate(
            [
                'vehicle_id' => $vehicles[7]->id,
                'service_date' => '2026-11-01',
                'odometer_at_service' => 40000,
            ],
            [
                'description' => 'Servis berkala 40.000 km, ganti oli & filter solar',
                'cost' => 950000,
                'recorded_by' => $adminJkt->id,
            ]
        );

        $b1 = Booking::query()->firstOrCreate(
            ['booking_code' => 'BK-202611-0001'],
            [
                'branch_id' => $jkt->id,
                'user_id' => $rina->id,
                'vehicle_id' => $vehicles[7]->id,
                'division_id' => $ops->id,
                'driver_id' => $driver1->id,
                'driver_name' => $driverUserJkt1->name,
                'purpose' => 'Pengiriman sampel kargo ke gudang Marunda',
                'destination' => 'Kawasan Industri Marunda',
                'start_time' => '2026-11-03 08:00:00',
                'end_time' => '2026-11-03 16:00:00',
                'status' => Booking::STATUS_COMPLETED,
                'approved_by' => $adminJkt->id,
                'approved_at' => '2026-11-02 15:00:00',
            ]
        );

        BookingApproval::query()->firstOrCreate(
            [
                'booking_id' => $b1->id,
                'level' => BookingApproval::LEVEL_DIVISION_HEAD,
            ],
            [
                'approver_id' => $kadivOps->id,
                'decision' => BookingApproval::DECISION_APPROVED,
                'notes' => 'Disetujui untuk pengiriman kargo prioritas',
                'decided_at' => '2026-11-02 13:00:00',
            ]
        );

        BookingApproval::query()->firstOrCreate(
            [
                'booking_id' => $b1->id,
                'level' => BookingApproval::LEVEL_ADMIN,
            ],
            [
                'approver_id' => $adminJkt->id,
                'decision' => BookingApproval::DECISION_APPROVED,
                'notes' => 'Unit dan pengemudi siap bertugas',
                'decided_at' => '2026-11-02 15:00:00',
            ]
        );

        $b2 = Booking::query()->firstOrCreate(
            ['booking_code' => 'BK-202611-0002'],
            [
                'branch_id' => $jkt->id,
                'user_id' => $dimas->id,
                'vehicle_id' => $vehicles[1]->id,
                'division_id' => $sls->id,
                'driver_name' => 'Dimas Pratama',
                'purpose' => 'Kunjungan klien kontrak tahunan',
                'destination' => 'SCBD Jakarta Selatan',
                'start_time' => '2026-11-05 09:00:00',
                'end_time' => '2026-11-05 14:00:00',
                'status' => Booking::STATUS_COMPLETED,
                'approved_by' => $adminJkt->id,
                'approved_at' => '2026-11-04 16:30:00',
            ]
        );

        $b3 = Booking::query()->firstOrCreate(
            ['booking_code' => 'BK-202611-0003'],
            [
                'branch_id' => $jkt->id,
                'user_id' => $siti->id,
                'vehicle_id' => $vehicles[4]->id,
                'division_id' => $sls->id,
                'driver_name' => 'Siti Rahmawati',
                'purpose' => 'Presentasi tender logistik',
                'destination' => 'Kawasan Industri Cikarang',
                'start_time' => '2026-11-10 07:30:00',
                'end_time' => '2026-11-10 17:30:00',
                'status' => Booking::STATUS_COMPLETED,
                'approved_by' => $adminJkt->id,
                'approved_at' => '2026-11-09 14:00:00',
            ]
        );

        $b4 = Booking::query()->firstOrCreate(
            ['booking_code' => 'BK-202611-0004'],
            [
                'branch_id' => $jkt->id,
                'user_id' => $hendra->id,
                'vehicle_id' => $vehicles[2]->id,
                'division_id' => $fin->id,
                'driver_name' => 'Hendra Kusuma',
                'purpose' => 'Pengantaran dokumen pajak & audit',
                'destination' => 'KPP Madya Jakarta Pusat',
                'start_time' => '2026-11-12 08:30:00',
                'end_time' => '2026-11-12 12:30:00',
                'status' => Booking::STATUS_COMPLETED,
                'approved_by' => $adminJkt->id,
                'approved_at' => '2026-11-11 16:00:00',
            ]
        );

        VehicleLog::query()->firstOrCreate(
            [
                'booking_id' => $b1->id,
                'log_type' => 'returned',
            ],
            [
                'vehicle_id' => $vehicles[7]->id,
                'recorded_by' => $adminJkt->id,
                'odometer_start' => 42085,
                'odometer_end' => 42150,
                'distance_km' => 65,
                'fuel_cost' => 150000,
                'toll_cost' => 45000,
                'other_cost' => 15000,
                'fuel_level' => 'three_quarters',
                'condition_status' => 'good',
                'notes' => 'Pengembalian tepat waktu, unit bersih',
                'logged_at' => '2026-11-03 16:10:00',
            ]
        );

        VehicleLog::query()->firstOrCreate(
            [
                'booking_id' => $b2->id,
                'log_type' => 'returned',
            ],
            [
                'vehicle_id' => $vehicles[1]->id,
                'recorded_by' => $adminJkt->id,
                'odometer_start' => 24468,
                'odometer_end' => 24500,
                'distance_km' => 32,
                'fuel_cost' => 85000,
                'toll_cost' => 21000,
                'other_cost' => 10000,
                'fuel_level' => 'full',
                'condition_status' => 'good',
                'notes' => 'BBM diisi penuh kembali',
                'logged_at' => '2026-11-05 14:15:00',
            ]
        );

        VehicleLog::query()->firstOrCreate(
            [
                'booking_id' => $b3->id,
                'log_type' => 'returned',
            ],
            [
                'vehicle_id' => $vehicles[4]->id,
                'recorded_by' => $adminJkt->id,
                'odometer_start' => 12690,
                'odometer_end' => 12800,
                'distance_km' => 110,
                'fuel_cost' => 220000,
                'toll_cost' => 74000,
                'other_cost' => 20000,
                'fuel_level' => 'half',
                'condition_status' => 'good',
                'notes' => 'Perjalanan tol lancar tanpa kendala',
                'logged_at' => '2026-11-10 17:40:00',
            ]
        );

        VehicleLog::query()->firstOrCreate(
            [
                'booking_id' => $b4->id,
                'log_type' => 'returned',
            ],
            [
                'vehicle_id' => $vehicles[2]->id,
                'recorded_by' => $adminJkt->id,
                'odometer_start' => 21275,
                'odometer_end' => 21300,
                'distance_km' => 25,
                'fuel_cost' => 65000,
                'toll_cost' => 18000,
                'other_cost' => 0,
                'fuel_level' => 'three_quarters',
                'condition_status' => 'minor_damage',
                'notes' => 'Goresan halus pada bumper belakang kiri',
                'logged_at' => '2026-11-12 12:45:00',
            ]
        );

        // Suppress unused variable warning while ensuring Bandung admin exists for multi-branch demos
        unset($adminBdg, $kadivSls);
    }

    /**
     * Membuat atau mengambil user secara idempoten dengan guard tabrakan employee_code.
     *
     * @param  array<string, mixed>  $attributes
     * @return User
     */
    private function seedUser(array $attributes): User
    {
        $existing = User::query()->where('email', $attributes['email'])->first();
        if ($existing) {
            return $existing;
        }

        $baseCode = (string) $attributes['employee_code'];
        $employeeCode = $baseCode;
        $suffix = 1;
        while (User::query()->where('employee_code', $employeeCode)->exists()) {
            $suffix++;
            $employeeCode = substr($baseCode, 0, 24).'-V'.$suffix;
        }
        $attributes['employee_code'] = $employeeCode;

        return User::query()->create($attributes);
    }

    /**
     * Membuat atau mengambil profil pengemudi secara idempoten dengan guard tabrakan license_number.
     *
     * @param  User  $user
     * @param  array<string, mixed>  $attributes
     * @return Driver
     */
    private function seedDriver(User $user, array $attributes): Driver
    {
        $existing = Driver::query()->where('user_id', $user->id)->first();
        if ($existing) {
            return $existing;
        }

        $baseLicense = (string) $attributes['license_number'];
        $licenseNumber = $baseLicense;
        $suffix = 1;
        while (Driver::query()->where('license_number', $licenseNumber)->exists()) {
            $suffix++;
            $licenseNumber = substr($baseLicense, 0, 44).'-V'.$suffix;
        }
        $attributes['license_number'] = $licenseNumber;
        $attributes['user_id'] = $user->id;

        return Driver::query()->create($attributes);
    }
}
