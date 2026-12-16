<?php

namespace Tests\Feature;

use App\Exceptions\BookingDomainException;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use App\Notifications\BookingStatusNotification;
use App\Services\BookingService;
use App\Services\SchemaAutoUpgradeService;
use App\Support\BootstrapState;
use Carbon\Carbon;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class BugAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_handles_malformed_and_non_scalar_query_parameters_on_admin_and_employee_routes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('role', User::ROLE_ADMIN)->firstOrFail();
        $employee = User::query()->where('role', User::ROLE_EMPLOYEE)->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/dashboard?month[]=2026-12&branch_id[]=1&tab=overview')
            ->assertOk();

        $this->actingAs($admin)
            ->get('/admin/dashboard?month=not-a-month&branch_id=0')
            ->assertOk();

        $this->actingAs($admin)
            ->get('/admin/dashboard?month=2026-13&branch_id=-5')
            ->assertOk();

        $csvResponse = $this->actingAs($admin)
            ->get('/admin/reports/export-csv?month[]=bad&branch_id=invalid');

        $csvResponse->assertOk();
        $contentType = strtolower((string) $csvResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('text/csv', $contentType);
        $this->assertStringContainsString('charset=utf-8', $contentType);

        $this->actingAs($employee)
            ->get('/employee/bookings?start_time[]=bad&end_time[]=bad')
            ->assertOk();

        $this->actingAs($employee)
            ->get('/employee/bookings?start_time=not-a-date&end_time=still-invalid')
            ->assertOk()
            ->assertSee('Format tanggal atau jam pencarian tidak valid.');

        $tomorrow = Carbon::tomorrow((string) config('app.timezone', 'Asia/Jakarta'));
        $startStr = $tomorrow->copy()->setTime(9, 0)->format('Y-m-d H:i:s');
        $endStr = $tomorrow->copy()->setTime(12, 0)->format('Y-m-d H:i:s');
        $expectedStartInput = $tomorrow->copy()->setTime(9, 0)->format('Y-m-d\TH:i');
        $expectedEndInput = $tomorrow->copy()->setTime(12, 0)->format('Y-m-d\TH:i');

        $this->actingAs($employee)
            ->get('/employee/bookings?'.http_build_query(['start_time' => $startStr, 'end_time' => $endStr]))
            ->assertOk()
            ->assertSee($expectedStartInput, false)
            ->assertSee($expectedEndInput, false);

        $vehicle = Vehicle::query()->where('branch_id', $employee->branch_id)->firstOrFail();

        $failedSubmit = $this->actingAs($employee)
            ->from(route('employee.bookings.index'))
            ->post(route('employee.bookings.store'), [
                'vehicle_id' => $vehicle->id,
                'driver_id' => '',
                'driver_name' => 'Pengemudi Mandiri Tes',
                'start_time' => $tomorrow->copy()->setTime(10, 0)->format('Y-m-d H:i'),
                'end_time' => $tomorrow->copy()->setTime(13, 0)->format('Y-m-d H:i'),
                'destination' => 'Kantor Klien Selatan',
                'purpose' => '',
            ]);

        $failedSubmit->assertSessionHasErrors('purpose');

        $this->actingAs($employee)
            ->get(route('employee.bookings.index'))
            ->assertOk()
            ->assertSee($tomorrow->copy()->setTime(10, 0)->format('Y-m-d\TH:i'), false)
            ->assertSee($tomorrow->copy()->setTime(13, 0)->format('Y-m-d\TH:i'), false)
            ->assertSee('Pengemudi Mandiri Tes');
    }

    #[Test]
    public function it_enforces_active_users_drivers_sim_branch_and_canonical_name_rules_in_booking_service(): void
    {
        $this->seed(BranchSeeder::class);

        $jkt = Branch::query()->where('code', 'JKT')->firstOrFail();
        $bdg = Branch::query()->where('code', 'BDG')->firstOrFail();
        $division = Division::create(['code' => 'OPS', 'name' => 'Operasional']);

        $admin = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $division->id,
            'employee_code' => 'ADM-T01',
            'name' => 'Admin Audit',
            'email' => 'admin.audit@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $employee = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $division->id,
            'employee_code' => 'EMP-T01',
            'name' => 'Karyawan Aktif',
            'email' => 'emp.active@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $inactiveEmployee = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $division->id,
            'employee_code' => 'EMP-T02',
            'name' => 'Karyawan Nonaktif',
            'email' => 'emp.inactive@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => false,
        ]);

        $inactiveDriverUser = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $division->id,
            'employee_code' => 'DRV-T01',
            'name' => 'Driver Nonaktif',
            'email' => 'drv.inactive@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_DRIVER,
            'is_active' => false,
        ]);

        $inactiveDriver = Driver::create([
            'user_id' => $inactiveDriverUser->id,
            'branch_id' => $jkt->id,
            'license_number' => 'SIM-INACTIVE-01',
            'license_type' => Driver::LICENSE_SIM_B2,
            'license_expiry' => Carbon::now()->addYear()->toDateString(),
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $simADriverUser = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $division->id,
            'employee_code' => 'DRV-T02',
            'name' => 'Driver SIM A Kanonik',
            'email' => 'drv.sima@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $simADriver = Driver::create([
            'user_id' => $simADriverUser->id,
            'branch_id' => $jkt->id,
            'license_number' => 'SIM-A-01',
            'license_type' => Driver::LICENSE_SIM_A,
            'license_expiry' => Carbon::now()->addDays(10)->toDateString(),
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $otherBranchDriverUser = User::create([
            'branch_id' => $bdg->id,
            'division_id' => $division->id,
            'employee_code' => 'DRV-T03',
            'name' => 'Driver Bandung',
            'email' => 'drv.bdg@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $otherBranchDriver = Driver::create([
            'user_id' => $otherBranchDriverUser->id,
            'branch_id' => $bdg->id,
            'license_number' => 'SIM-B1-BDG',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => Carbon::now()->addYear()->toDateString(),
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $car = Vehicle::create([
            'branch_id' => $jkt->id,
            'plate_number' => 'B 1111 TES',
            'name' => 'Innova Pool',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 10000,
            'last_service_odometer' => 9000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $service = app(BookingService::class);
        $start = Carbon::tomorrow()->setTime(9, 0);
        $end = Carbon::tomorrow()->setTime(12, 0);

        $availableDrivers = $service->getAvailableDrivers($start, $end, $jkt->id);
        $this->assertFalse($availableDrivers->contains('id', $inactiveDriver->id));
        $this->assertTrue($availableDrivers->contains('id', $simADriver->id));

        // 1. Inactive employee cannot submit
        $this->assertThrows(function () use ($service, $inactiveEmployee, $car, $start, $end): void {
            $service->createBooking($inactiveEmployee, [
                'vehicle_id' => $car->id,
                'driver_name' => 'Karyawan Nonaktif',
                'purpose' => 'Kunjungan',
                'destination' => 'Bekasi',
                'start_time' => $start,
                'end_time' => $end,
            ]);
        }, BookingDomainException::class);

        // 2. Driver whose User is inactive cannot be assigned
        $this->assertThrows(function () use ($service, $employee, $car, $inactiveDriver, $start, $end): void {
            $service->createBooking($employee, [
                'vehicle_id' => $car->id,
                'driver_id' => $inactiveDriver->id,
                'purpose' => 'Kunjungan',
                'destination' => 'Bekasi',
                'start_time' => $start,
                'end_time' => $end,
            ]);
        }, BookingDomainException::class);

        // 3. Cross-branch driver cannot be assigned
        $this->assertThrows(function () use ($service, $employee, $car, $otherBranchDriver, $start, $end): void {
            $service->createBooking($employee, [
                'vehicle_id' => $car->id,
                'driver_id' => $otherBranchDriver->id,
                'purpose' => 'Kunjungan',
                'destination' => 'Bekasi',
                'start_time' => $start,
                'end_time' => $end,
            ]);
        }, BookingDomainException::class);

        // 4. Canonical driver_name is forced even when caller spoofs driver_name
        $booking = $service->createBooking($employee, [
            'vehicle_id' => $car->id,
            'driver_id' => $simADriver->id,
            'driver_name' => 'Nama Palsu',
            'purpose' => 'Audit Mitra',
            'destination' => 'Jakarta Selatan',
            'start_time' => $start,
            'end_time' => $end,
        ]);
        $this->assertSame('Driver SIM A Kanonik', $booking->driver_name);

        // 5. approveBooking re-validates driver user active, vehicle available, SIM expiry through end_time, and SIM compatibility
        $simADriverUser->update(['is_active' => false]);
        $this->assertThrows(
            fn () => $service->approveBooking($booking->fresh(), $admin),
            BookingDomainException::class
        );
        $simADriverUser->update(['is_active' => true]);

        $car->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->assertThrows(
            fn () => $service->approveBooking($booking->fresh(), $admin),
            BookingDomainException::class
        );
        $car->update(['status' => Vehicle::STATUS_AVAILABLE]);

        $simADriver->update(['license_expiry' => Carbon::today()->toDateString()]);
        $this->assertThrows(
            fn () => $service->approveBooking($booking->fresh(), $admin),
            BookingDomainException::class
        );
        $simADriver->update(['license_expiry' => $start->copy()->addDays(10)->toDateString()]);

        $car->update(['type' => Vehicle::TYPE_VAN_LOGISTIK]);
        $this->assertThrows(
            fn () => $service->approveBooking($booking->fresh(), $admin),
            BookingDomainException::class
        );
        $car->update(['type' => Vehicle::TYPE_MOBIL_DINAS]);

        $approved = $service->approveBooking($booking->fresh(), $admin);
        $this->assertSame(Booking::STATUS_APPROVED, $approved->status);

        // 6. checkOutTrip rejects on-duty driver, inactive vehicle, and vehicle already checked out on another booking
        $simADriver->update(['status' => Driver::STATUS_ON_DUTY]);
        $this->assertThrows(
            fn () => $service->checkOutTrip($approved->fresh(), $simADriverUser, ['start_odometer' => 10000]),
            BookingDomainException::class
        );
        $simADriver->update(['status' => Driver::STATUS_AVAILABLE]);

        $car->update(['status' => Vehicle::STATUS_INACTIVE]);
        $this->assertThrows(
            fn () => $service->checkOutTrip($approved->fresh(), $simADriverUser, ['start_odometer' => 10000]),
            BookingDomainException::class
        );
        $car->update(['status' => Vehicle::STATUS_AVAILABLE]);

        $otherBooking = Booking::create([
            'booking_code' => 'NF-OTHER-001',
            'branch_id' => $jkt->id,
            'user_id' => $employee->id,
            'vehicle_id' => $car->id,
            'division_id' => $division->id,
            'driver_id' => null,
            'driver_name' => 'Self Drive',
            'purpose' => 'Lainnya',
            'destination' => 'Depok',
            'start_time' => $start->copy()->addDays(1),
            'end_time' => $end->copy()->addDays(1),
            'status' => Booking::STATUS_APPROVED,
        ]);
        VehicleLog::create([
            'vehicle_id' => $car->id,
            'booking_id' => $otherBooking->id,
            'recorded_by' => $employee->id,
            'log_type' => 'checked_out',
            'odometer_start' => 10000,
            'logged_at' => now(),
        ]);

        $this->assertThrows(
            fn () => $service->checkOutTrip($approved->fresh(), $simADriverUser, ['start_odometer' => 10000]),
            BookingDomainException::class
        );
    }

    #[Test]
    public function it_prevents_odometer_regression_preserves_driver_status_and_logs_pre_maintenance_odometer(): void
    {
        $this->seed(BranchSeeder::class);

        $jkt = Branch::query()->where('code', 'JKT')->firstOrFail();
        $division = Division::create(['code' => 'LOG', 'name' => 'Logistik']);

        $admin = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $division->id,
            'employee_code' => 'ADM-R01',
            'name' => 'Admin Return',
            'email' => 'admin.return@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $employee = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $division->id,
            'employee_code' => 'EMP-R01',
            'name' => 'Employee Return',
            'email' => 'emp.return@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $driverUser = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $division->id,
            'employee_code' => 'DRV-R01',
            'name' => 'Driver Return',
            'email' => 'drv.return@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $driver = Driver::create([
            'user_id' => $driverUser->id,
            'branch_id' => $jkt->id,
            'license_number' => 'SIM-B1-RET',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => Carbon::now()->addYear()->toDateString(),
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $vehicleA = Vehicle::create([
            'branch_id' => $jkt->id,
            'plate_number' => 'B 2222 RET',
            'name' => 'Avanza Return',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 15000,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $vehicleB = Vehicle::create([
            'branch_id' => $jkt->id,
            'plate_number' => 'B 3333 RET',
            'name' => 'Xpander Kedua',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Mitsubishi',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 5000,
            'last_service_odometer' => 0,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $service = app(BookingService::class);
        $start = Carbon::tomorrow()->setTime(9, 0);
        $end = Carbon::tomorrow()->setTime(12, 0);

        $bookingA = Booking::create([
            'booking_code' => 'NF-RET-001',
            'branch_id' => $jkt->id,
            'user_id' => $employee->id,
            'vehicle_id' => $vehicleA->id,
            'division_id' => $division->id,
            'driver_id' => $driver->id,
            'driver_name' => $driverUser->name,
            'purpose' => 'Trip A',
            'destination' => 'Tangerang',
            'start_time' => $start,
            'end_time' => $end,
            'status' => Booking::STATUS_APPROVED,
        ]);

        $service->checkOutTrip($bookingA, $driverUser, ['start_odometer' => 15000]);
        // Simulasikan odometer kendaraan sudah lebih tinggi dari KM akhir log
        $vehicleA->update(['current_odometer' => 15500]);
        // Simulasikan driver dinonaktifkan di tengah trip
        $driver->update(['status' => Driver::STATUS_INACTIVE]);

        $service->checkInTrip($bookingA->fresh(), $driverUser, [
            'end_odometer' => 15200,
            'fuel_level' => 'half',
            'condition_status' => 'good',
        ]);

        $this->assertSame(15500, $vehicleA->fresh()->current_odometer);
        $this->assertSame(Driver::STATUS_INACTIVE, $driver->fresh()->status);

        // Jika driver masih punya trip lain yang berstatus checked_out dan belum returned,
        // menyelesaikan trip lain harus tetap mempertahankan STATUS_ON_DUTY.
        $driver->update(['status' => Driver::STATUS_ON_DUTY]);

        $bookingB = Booking::create([
            'booking_code' => 'NF-RET-002',
            'branch_id' => $jkt->id,
            'user_id' => $employee->id,
            'vehicle_id' => $vehicleA->id,
            'division_id' => $division->id,
            'driver_id' => $driver->id,
            'driver_name' => $driverUser->name,
            'purpose' => 'Trip B',
            'destination' => 'Bogor',
            'start_time' => $start->copy()->addDays(1),
            'end_time' => $end->copy()->addDays(1),
            'status' => Booking::STATUS_APPROVED,
        ]);
        $bookingC = Booking::create([
            'booking_code' => 'NF-RET-003',
            'branch_id' => $jkt->id,
            'user_id' => $employee->id,
            'vehicle_id' => $vehicleB->id,
            'division_id' => $division->id,
            'driver_id' => $driver->id,
            'driver_name' => $driverUser->name,
            'purpose' => 'Trip C aktif',
            'destination' => 'Karawang',
            'start_time' => $start->copy()->addDays(2),
            'end_time' => $end->copy()->addDays(2),
            'status' => Booking::STATUS_APPROVED,
        ]);
        VehicleLog::create([
            'vehicle_id' => $vehicleB->id,
            'booking_id' => $bookingC->id,
            'recorded_by' => $driverUser->id,
            'log_type' => 'checked_out',
            'odometer_start' => 5000,
            'logged_at' => now(),
        ]);

        $service->recordReturn($bookingB, $admin, [
            'end_odometer' => 15600,
            'fuel_level' => 'full',
            'condition_status' => 'good',
        ]);
        $this->assertSame(Driver::STATUS_ON_DUTY, $driver->fresh()->status);

        // recordMaintenance harus mencatat odometer sebelum servis sebagai odometer_start
        $vehicleA->update(['current_odometer' => 20000]);
        $service->recordMaintenance($vehicleA->fresh(), $admin, [
            'service_date' => Carbon::today()->toDateString(),
            'odometer_at_service' => 20450,
            'description' => 'Ganti oli dan rem',
            'cost' => 1250000,
            'restore_available' => true,
        ]);

        $maintenanceLog = VehicleLog::query()
            ->where('vehicle_id', $vehicleA->id)
            ->where('log_type', 'maintenance')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(20000, $maintenanceLog->odometer_start);
        $this->assertSame(20450, $maintenanceLog->odometer_end);
        $this->assertSame(0, $maintenanceLog->distance_km);
    }

    #[Test]
    public function it_enforces_numeric_upper_bounds_and_service_odometer_consistency_in_form_requests(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('role', User::ROLE_ADMIN)->firstOrFail();
        $employee = User::query()->where('role', User::ROLE_EMPLOYEE)->firstOrFail();
        $division = Division::query()->firstOrFail();
        $vehicle = Vehicle::query()->where('branch_id', $admin->branch_id)->firstOrFail();
        $driver = Driver::query()->where('branch_id', $admin->branch_id)->with('user')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.vehicles.store'), [
                'plate_number' => 'B 9898 BIG',
                'name' => 'Kendaraan Overflow',
                'type' => Vehicle::TYPE_MOBIL_DINAS,
                'brand' => 'Toyota',
                'year' => 2024,
                'capacity' => 6,
                'current_odometer' => 4294967296,
                'last_service_odometer' => 1000,
            ])
            ->assertSessionHasErrors('current_odometer');

        $this->actingAs($admin)
            ->post(route('admin.vehicles.store'), [
                'plate_number' => 'B 9899 INC',
                'name' => 'Kendaraan Servis Lebih Besar',
                'type' => Vehicle::TYPE_MOBIL_DINAS,
                'brand' => 'Toyota',
                'year' => 2024,
                'capacity' => 6,
                'current_odometer' => 5000,
                'last_service_odometer' => 6000,
            ])
            ->assertSessionHasErrors('last_service_odometer');

        $this->actingAs($admin)
            ->post(route('admin.vehicles.maintenance.store', $vehicle), [
                'service_date' => Carbon::today()->toDateString(),
                'odometer_at_service' => 4294967296,
                'description' => 'Overhaul',
                'cost' => 10000000000.00,
            ])
            ->assertSessionHasErrors(['odometer_at_service', 'cost']);

        $this->actingAs($admin)
            ->post(route('admin.drivers.store'), [
                'division_id' => $division->id,
                'employee_code' => 'DRV-LONGPASS',
                'name' => 'Driver Long Password',
                'email' => 'longpass@example.test',
                'password' => str_repeat('a', 256),
                'license_number' => 'SIM-LONGPASS-01',
                'license_type' => Driver::LICENSE_SIM_A,
                'license_expiry' => Carbon::now()->addYear()->toDateString(),
            ])
            ->assertSessionHasErrors('password');

        $booking = Booking::create([
            'booking_code' => 'NF-BOUND-001',
            'branch_id' => $admin->branch_id,
            'user_id' => $employee->id,
            'vehicle_id' => $vehicle->id,
            'division_id' => $division->id,
            'driver_id' => $driver->id,
            'driver_name' => $driver->user->name,
            'purpose' => 'Uji Batas',
            'destination' => 'Bekasi',
            'start_time' => Carbon::tomorrow()->setTime(9, 0),
            'end_time' => Carbon::tomorrow()->setTime(11, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.bookings.return', $booking), [
                'end_odometer' => 4294967296,
                'fuel_level' => 'full',
                'condition_status' => 'good',
                'fuel_cost' => 10000000000.00,
            ])
            ->assertSessionHasErrors(['end_odometer', 'fuel_cost']);

        $this->actingAs($driver->user)
            ->post(route('driver.trips.checkout', $booking), [
                'start_odometer' => 4294967296,
            ])
            ->assertSessionHasErrors('start_odometer');

        $this->actingAs($driver->user)
            ->post(route('driver.trips.checkin', $booking), [
                'end_odometer' => 4294967296,
                'fuel_level' => 'half',
                'condition_status' => 'good',
                'toll_cost' => 10000000000.00,
            ])
            ->assertSessionHasErrors(['end_odometer', 'toll_cost']);
    }

    #[Test]
    public function it_guards_schema_auto_upgrade_and_makes_seeding_idempotent_under_collisions(): void
    {
        $this->assertSame('v2.2', BootstrapState::SCHEMA_VERSION);

        $this->seed(DatabaseSeeder::class);
        $userCountAfterFirst = User::query()->count();
        $branchCountAfterFirst = Branch::query()->count();

        // Menjalankan DatabaseSeeder ulang harus idempoten
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($userCountAfterFirst, User::query()->count());
        $this->assertSame($branchCountAfterFirst, Branch::query()->count());

        // Simulasikan bentrok unique employee_code & license_number saat akun demo v2 belum ada
        $demoSup = User::query()->where('email', 'superadmin@nusantaralogistik.co.id')->firstOrFail();
        $demoSup->delete();

        $demoDriver = Driver::query()->where('license_number', '3171-B1-202901')->firstOrFail();
        $demoDriver->delete();

        $jkt = Branch::query()->where('code', 'JKT')->firstOrFail();
        $div = Division::query()->firstOrFail();

        $existingHolder = User::create([
            'branch_id' => $jkt->id,
            'division_id' => $div->id,
            'employee_code' => 'SUP-001',
            'name' => 'Pemegang Kode SUP-001',
            'email' => 'holder.sup@example.test',
            'password' => Hash::make('password'),
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        Driver::create([
            'user_id' => $existingHolder->id,
            'branch_id' => $jkt->id,
            'license_number' => '3171-B1-202901',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => Carbon::now()->addYear()->toDateString(),
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->assertTrue(User::query()->where('email', 'superadmin@nusantaralogistik.co.id')->exists());

        // Ketika tabel JKT hilang sementara tabel lain ada, SchemaAutoUpgradeService harus memulihkannya
        $bdg = Branch::query()->where('code', 'BDG')->firstOrFail();
        User::query()->where('branch_id', $jkt->id)->update(['branch_id' => $bdg->id]);
        Vehicle::query()->where('branch_id', $jkt->id)->update(['branch_id' => $bdg->id]);
        Booking::query()->where('branch_id', $jkt->id)->update(['branch_id' => $bdg->id]);
        Driver::query()->where('branch_id', $jkt->id)->update(['branch_id' => $bdg->id]);
        $jkt->delete();

        $upgradeService = app(SchemaAutoUpgradeService::class);
        $this->assertTrue($upgradeService->ensureUpgraded());
        $this->assertTrue(Branch::query()->where('code', 'JKT')->exists());

        // Jika tabel inti tidak ada, ensureUpgraded() harus mengembalikan false agar tidak ditandai ready
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('bookings');
        Schema::enableForeignKeyConstraints();

        $this->assertFalse($upgradeService->ensureUpgraded());
    }

    #[Test]
    public function it_logs_out_inactive_authenticated_users_cleanly_on_root_and_login(): void
    {
        $this->seed(DatabaseSeeder::class);

        $inactiveUser = User::query()->where('role', User::ROLE_EMPLOYEE)->firstOrFail();
        $inactiveUser->update(['is_active' => false]);

        $rootResponse = $this->actingAs($inactiveUser)->get('/');
        $rootResponse->assertRedirect(route('login'));
        $rootResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $loginResponse = $this->actingAs($inactiveUser)->get(route('login'));
        $loginResponse->assertRedirect(route('login'));
        $loginResponse->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function it_tracks_unread_notifications_accurately_and_handles_return_reminders_atomically(): void
    {
        $this->seed(DatabaseSeeder::class);

        $employee = User::query()->where('role', User::ROLE_EMPLOYEE)->firstOrFail();
        $vehicle = Vehicle::query()->where('branch_id', $employee->branch_id)->firstOrFail();
        $driver = Driver::query()->where('branch_id', $employee->branch_id)->with('user')->firstOrFail();

        $booking = Booking::create([
            'booking_code' => 'NF-NOTIF-001',
            'branch_id' => $employee->branch_id,
            'user_id' => $employee->id,
            'vehicle_id' => $vehicle->id,
            'division_id' => $employee->division_id,
            'driver_id' => $driver->id,
            'driver_name' => $driver->user->name,
            'purpose' => 'Uji Notifikasi',
            'destination' => 'Jakarta',
            'start_time' => Carbon::now()->subHour(),
            'end_time' => Carbon::now()->addMinutes(20),
            'status' => Booking::STATUS_APPROVED,
            'return_reminder_sent_at' => null,
        ]);

        // Buat 12 notifikasi lalu tandai 10 teratas sebagai sudah dibaca
        for ($i = 1; $i <= 12; $i++) {
            $employee->notify(new BookingStatusNotification(
                $booking,
                'approved',
                "Notif {$i}",
                "Pesan notifikasi ke-{$i}"
            ));
        }

        $latestTenIds = $employee->notifications()->latest()->limit(10)->pluck('id');
        $employee->notifications()->whereIn('id', $latestTenIds)->update(['read_at' => now()]);

        $this->actingAs($employee)
            ->get(route('employee.bookings.index'))
            ->assertOk()
            ->assertSee('2 belum dibaca')
            ->assertSee('<span class="dot-count">2</span>', false);

        $this->actingAs($employee)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $employee->fresh()->unreadNotifications()->count());

        // Uji pengingat pengembalian: booking pending_admin_approval tidak boleh diklaim/dikirim
        $pendingBooking = Booking::create([
            'booking_code' => 'NF-NOTIF-002',
            'branch_id' => $employee->branch_id,
            'user_id' => $employee->id,
            'vehicle_id' => $vehicle->id,
            'division_id' => $employee->division_id,
            'driver_id' => null,
            'driver_name' => $employee->name,
            'purpose' => 'Pending Reminder Skip',
            'destination' => 'Tangerang',
            'start_time' => Carbon::now()->subHour(),
            'end_time' => Carbon::now()->addMinutes(20),
            'status' => Booking::STATUS_PENDING_ADMIN_APPROVAL,
            'return_reminder_sent_at' => null,
        ]);

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('app:send-return-reminders'));

        $this->assertNotNull($booking->fresh()->return_reminder_sent_at);
        $this->assertNull($pendingBooking->fresh()->return_reminder_sent_at);

        // Uji rollback klaim apabila seluruh kanal pengiriman gagal melempar exception
        $failingBooking = Booking::create([
            'booking_code' => 'NF-NOTIF-003',
            'branch_id' => $employee->branch_id,
            'user_id' => $employee->id,
            'vehicle_id' => $vehicle->id,
            'division_id' => $employee->division_id,
            'driver_id' => null,
            'driver_name' => $employee->name,
            'purpose' => 'Rollback Test',
            'destination' => 'Bekasi',
            'start_time' => Carbon::now()->subHour(),
            'end_time' => Carbon::now()->addMinutes(15),
            'status' => Booking::STATUS_APPROVED,
            'return_reminder_sent_at' => null,
        ]);

        $this->app->bind(DatabaseChannel::class, fn () => new class {
            public function send(object $notifiable, object $notification): void
            {
                throw new RuntimeException('Simulated DB notification outage');
            }
        });
        $this->app->make(\Illuminate\Notifications\ChannelManager::class)->forgetDrivers();

        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('app:send-return-reminders'));
        $this->assertNull($failingBooking->fresh()->return_reminder_sent_at);
    }

    #[Test]
    public function it_renders_xss_safe_modals_localized_statuses_and_preserves_tab_state(): void
    {
        $vercelConfig = json_decode(file_get_contents(base_path('vercel.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Asia/Jakarta', $vercelConfig['env']['APP_TIMEZONE'] ?? null);

        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('role', User::ROLE_ADMIN)->firstOrFail();
        $head = User::query()->where('role', User::ROLE_DIVISION_HEAD)->firstOrFail();
        $driver = Driver::query()->where('branch_id', $admin->branch_id)->with('user')->firstOrFail();
        $employee = User::query()->where('branch_id', $admin->branch_id)->where('role', User::ROLE_EMPLOYEE)->firstOrFail();

        $xssPlate = 'B 666 XSS" onclick="alert(1)';
        $xssDestination = "Menara');alert('xss');//";

        $xssVehicle = Vehicle::create([
            'branch_id' => $admin->branch_id,
            'plate_number' => $xssPlate,
            'name' => 'Armada XSS Guard',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Honda',
            'year' => 2024,
            'capacity' => 5,
            'current_odometer' => 5000,
            'last_service_odometer' => 4000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $headBooking = Booking::create([
            'booking_code' => 'NF-XSS-001',
            'branch_id' => $head->branch_id,
            'user_id' => $employee->id,
            'vehicle_id' => $xssVehicle->id,
            'division_id' => $head->division_id,
            'driver_id' => $driver->id,
            'driver_name' => $driver->user->name,
            'purpose' => 'Audit XSS',
            'destination' => $xssDestination,
            'start_time' => Carbon::tomorrow()->setTime(8, 0),
            'end_time' => Carbon::tomorrow()->setTime(11, 0),
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        $rejectedBooking = Booking::create([
            'booking_code' => 'NF-STAT-001',
            'branch_id' => $admin->branch_id,
            'user_id' => $employee->id,
            'vehicle_id' => $xssVehicle->id,
            'division_id' => $employee->division_id,
            'driver_id' => $driver->id,
            'driver_name' => $driver->user->name,
            'purpose' => 'Status Rejected',
            'destination' => 'Jakarta Barat',
            'start_time' => Carbon::tomorrow()->setTime(13, 0),
            'end_time' => Carbon::tomorrow()->setTime(15, 0),
            'status' => Booking::STATUS_REJECTED,
        ]);

        $cancelledBooking = Booking::create([
            'booking_code' => 'NF-STAT-002',
            'branch_id' => $admin->branch_id,
            'user_id' => $employee->id,
            'vehicle_id' => $xssVehicle->id,
            'division_id' => $employee->division_id,
            'driver_id' => $driver->id,
            'driver_name' => $driver->user->name,
            'purpose' => 'Status Cancelled',
            'destination' => 'Jakarta Timur',
            'start_time' => Carbon::tomorrow()->setTime(16, 0),
            'end_time' => Carbon::tomorrow()->setTime(18, 0),
            'status' => Booking::STATUS_CANCELLED,
        ]);

        // Division Head view tidak boleh mengandung inline onclick JS dengan payload
        $headResponse = $this->actingAs($head)->get(route('division-head.approvals.index'));
        $headResponse->assertOk();
        $headResponse->assertSee('data-head-reject', false);
        $headResponse->assertDontSee('onclick="openHeadRejectModal', false);

        // Driver view melokalkan status rejected/cancelled & menggunakan data-driver-modal tanpa inline onclick
        $driverResponse = $this->actingAs($driver->user)->get(route('driver.trips.index'));
        $driverResponse->assertOk();
        $driverResponse->assertDontSee('onclick="openCheckOutModal', false);
        $driverResponse->assertDontSee('onclick="openCheckInModal', false);
        $driverResponse->assertSee('Ditolak');
        $driverResponse->assertSee('Dibatalkan');

        // Admin view menggunakan data-admin-modal tanpa inline onclick serta menampilkan Ditolak/Dibatalkan pada aksi
        $adminResponse = $this->actingAs($admin)->get(route('admin.dashboard'));
        $adminResponse->assertOk();
        $adminResponse->assertDontSee('onclick="openRejectModal', false);
        $adminResponse->assertDontSee('onclick="openReturnModal', false);
        $adminResponse->assertDontSee('onclick="openMaintenanceModal', false);
        $adminResponse->assertSee('Ditolak');
        $adminResponse->assertSee('Dibatalkan');

        // Pagination links di admin dashboard tidak boleh membocorkan parameter ?tab=...
        for ($i = 0; $i < 12; $i++) {
            Booking::create([
                'booking_code' => 'NF-PAG-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'branch_id' => $admin->branch_id,
                'user_id' => $employee->id,
                'vehicle_id' => $xssVehicle->id,
                'division_id' => $employee->division_id,
                'driver_id' => $driver->id,
                'driver_name' => $driver->user->name,
                'purpose' => 'Pagination',
                'destination' => 'Jakarta',
                'start_time' => Carbon::tomorrow()->addDays($i + 1)->setTime(8, 0),
                'end_time' => Carbon::tomorrow()->addDays($i + 1)->setTime(10, 0),
                'status' => Booking::STATUS_PENDING_ADMIN_APPROVAL,
            ]);
        }
        $paginatedAdmin = $this->actingAs($admin)->get('/admin/dashboard?tab=vehicles');
        $paginatedAdmin->assertOk();
        $paginatedAdmin->assertDontSee('&amp;tab=vehicles', false);

        // VehicleController mempertahankan _active_tab = vehicles saat submit
        $storeVehicleResponse = $this->actingAs($admin)
            ->from(route('admin.dashboard'))
            ->post(route('admin.vehicles.store'), [
                'plate_number' => 'B 7777 TAB',
                'name' => 'Armada Tab Test',
                'type' => Vehicle::TYPE_MOBIL_DINAS,
                'brand' => 'Suzuki',
                'year' => 2024,
                'capacity' => 7,
                'current_odometer' => 1000,
                'last_service_odometer' => 500,
            ]);
        $storeVehicleResponse->assertSessionHas('_active_tab', 'vehicles');
    }
}
