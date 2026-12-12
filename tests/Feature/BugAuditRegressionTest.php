<?php

namespace Tests\Feature;

use App\Contracts\NotificationChannelInterface;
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
use Carbon\Carbon;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BugAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $jktBranch;

    private Branch $bdgBranch;

    private Division $opsDivision;

    private User $superAdmin;

    private User $adminJkt;

    private User $kadivOpsJkt;

    private User $employeeJkt;

    private User $driverUserA;

    private User $driverUserB1;

    private Driver $driverA;

    private Driver $driverB1;

    private Vehicle $carJkt;

    private Vehicle $vanJkt;

    private BookingService $bookingService;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 5, 8, 0, 0));

        (new BranchSeeder())->run();

        $this->jktBranch = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->bdgBranch = Branch::query()->where('code', 'BDG')->firstOrFail();

        $this->opsDivision = Division::create([
            'code' => 'OPS',
            'name' => 'Operasional & Logistik',
        ]);

        $this->superAdmin = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'SUP-900',
            'name' => 'Super Admin Audit',
            'email' => 'super.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->adminJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-901',
            'name' => 'Admin Jakarta Audit',
            'email' => 'admin.jkt.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->kadivOpsJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'HD-901',
            'name' => 'Kadiv OPS Audit',
            'email' => 'kadiv.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'is_active' => true,
        ]);

        $this->employeeJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-901',
            'name' => 'Karyawan Audit',
            'email' => 'emp.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverUserA = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-901',
            'name' => 'Driver A Audit',
            'email' => 'drv.a.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driverUserB1 = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-902',
            'name' => 'Driver B1 Audit',
            'email' => 'drv.b1.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driverA = Driver::create([
            'user_id' => $this->driverUserA->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-A-AUDIT-01',
            'license_type' => Driver::LICENSE_SIM_A,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->driverB1 = Driver::create([
            'user_id' => $this->driverUserB1->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-B1-AUDIT-02',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->carJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 8100 NLG',
            'name' => 'Toyota Avanza',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 15000,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->vanJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 8200 NLG',
            'name' => 'Daihatsu GranMax Van',
            'type' => Vehicle::TYPE_VAN_LOGISTIK,
            'brand' => 'Daihatsu',
            'year' => 2024,
            'capacity' => 3,
            'current_odometer' => 12000,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->bookingService = app(BookingService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function schema_auto_upgrade_returns_false_when_core_tables_are_missing_and_true_when_present(): void
    {
        $upgradeService = app(SchemaAutoUpgradeService::class);
        $this->assertTrue($upgradeService->ensureUpgraded());

        $defaultConnection = DB::getDefaultConnection();
        Config::set('database.connections.sqlite_empty', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        try {
            DB::setDefaultConnection('sqlite_empty');
            Schema::connection('sqlite_empty')->dropIfExists('bookings');
            $this->assertFalse($upgradeService->ensureUpgraded());
        } finally {
            DB::setDefaultConnection($defaultConnection);
        }
    }

    #[Test]
    public function database_seeder_is_idempotent_with_preexisting_divisions_and_vehicles(): void
    {
        Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 1021 NLG',
            'name' => 'Toyota Avanza 1.5 G CVT',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 18500,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $seeder = new DatabaseSeeder();
        $seeder->run();
        $vehicleCountFirst = Vehicle::query()->count();
        $userCountFirst = User::query()->count();
        $bookingCountFirst = Booking::query()->count();

        $seeder->run();

        $this->assertSame($vehicleCountFirst, Vehicle::query()->count());
        $this->assertSame($userCountFirst, User::query()->count());
        $this->assertSame($bookingCountFirst, Booking::query()->count());
    }

    #[Test]
    public function admin_dashboard_and_csv_export_reject_malformed_or_zero_year_month_and_non_positive_branch_filters(): void
    {
        $expectedMonth = now()->format('Y-m');

        foreach (['0000-01', '2026-13', '', 'invalid', ['2026-12']] as $badMonth) {
            $resp = $this->actingAs($this->superAdmin)->get(route('admin.dashboard', [
                'month' => $badMonth,
                'branch_id' => '0',
            ]));
            $resp->assertOk();
            $resp->assertViewHas('selectedMonth', $expectedMonth);
            $resp->assertViewHas('selectedBranchId', null);

            $export = $this->actingAs($this->superAdmin)->get(route('admin.reports.export', [
                'month' => $badMonth,
                'branch_id' => '-5',
            ]));
            $export->assertOk();
            $this->assertStringContainsString($expectedMonth, (string) $export->headers->get('content-disposition'));
        }

        $invalidBranchResp = $this->actingAs($this->superAdmin)->get(route('admin.dashboard', [
            'month' => '2026-12',
            'branch_id' => ['abc'],
        ]));
        $invalidBranchResp->assertOk();
        $invalidBranchResp->assertViewHas('selectedBranchId', null);
    }

    #[Test]
    public function admin_dashboard_pagination_does_not_leak_tab_query_param(): void
    {
        for ($i = 1; $i <= 14; $i++) {
            Booking::create([
                'booking_code' => sprintf('BK-PAG-%03d', $i),
                'branch_id' => $this->jktBranch->id,
                'user_id' => $this->employeeJkt->id,
                'vehicle_id' => $this->carJkt->id,
                'division_id' => $this->opsDivision->id,
                'driver_name' => $this->employeeJkt->name,
                'purpose' => 'Audit paginasi '.$i,
                'destination' => 'Jakarta',
                'start_time' => Carbon::create(2026, 12, 6 + $i, 8, 0, 0),
                'end_time' => Carbon::create(2026, 12, 6 + $i, 12, 0, 0),
                'status' => Booking::STATUS_PENDING_ADMIN_APPROVAL,
            ]);
        }

        $response = $this->actingAs($this->adminJkt)->get(route('admin.dashboard', ['tab' => 'reports']));
        $response->assertOk();
        $response->assertViewHas('activeTab', 'reports');

        $bookings = $response->viewData('bookings');
        $pageTwoUrl = $bookings->url(2);
        $this->assertStringNotContainsString('tab=reports', $pageTwoUrl);
    }

    #[Test]
    public function employee_booking_index_handles_malformed_dates_old_fallback_and_stale_old_selections(): void
    {
        // Malformed & array query parameters must not 500
        $malformed = $this->actingAs($this->employeeJkt)->get(route('employee.bookings.index', [
            'start_time' => ['not-a-string'],
            'end_time' => 'not-a-valid-date',
        ]));
        $malformed->assertOk();

        // Valid query parameters render as HTML5 datetime-local value (Y-m-d\TH:i)
        $valid = $this->actingAs($this->employeeJkt)->get(route('employee.bookings.index', [
            'start_time' => '2026-12-06 09:00:00',
            'end_time' => '2026-12-06 13:30:00',
        ]));
        $valid->assertOk();
        $valid->assertSee('value="2026-12-06T09:00"', false);
        $valid->assertSee('value="2026-12-06T13:30"', false);
        $valid->assertSee('data-default-name="'.$this->employeeJkt->name.'"', false);

        // Failed submit with stale/unavailable vehicle_id and inactive driver_id falls back cleanly on re-render
        $this->driverUserA->update(['is_active' => false]);
        $unavailableVehicle = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 8999 NLG',
            'name' => 'Unit Maintenance',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Honda',
            'year' => 2024,
            'capacity' => 5,
            'current_odometer' => 5000,
            'last_service_odometer' => 0,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_MAINTENANCE,
        ]);

        $submit = $this->actingAs($this->employeeJkt)
            ->from(route('employee.bookings.index'))
            ->post(route('employee.bookings.store'), [
                'start_time' => '2026-12-07 09:00:00',
                'end_time' => '2026-12-07 12:00:00',
                'vehicle_id' => $unavailableVehicle->id,
                'driver_id' => $this->driverA->id,
                'driver_name' => 'Nama Stale',
                'purpose' => '',
                'destination' => 'Bekasi',
            ]);
        $submit->assertRedirect();

        $follow = $this->actingAs($this->employeeJkt)->get(route('employee.bookings.index'));
        $follow->assertOk();
        $follow->assertSee('value="2026-12-07T09:00"', false);
        $follow->assertSee('value="'.$this->carJkt->id.'" selected', false);
        $follow->assertDontSee('Driver A Audit');
        $follow->assertSee('name="driver_name" value="'.$this->employeeJkt->name.'"', false);
        $follow->assertDontSee('Nama Stale');
    }

    #[Test]
    public function booking_service_blocks_inactive_driver_user_and_enforces_canonical_pool_driver_name(): void
    {
        $start = Carbon::create(2026, 12, 6, 9, 0, 0);
        $end = Carbon::create(2026, 12, 6, 12, 0, 0);

        $this->driverUserA->update(['is_active' => false]);

        $available = $this->bookingService->getAvailableDrivers($start, $end, $this->jktBranch->id, Vehicle::TYPE_MOBIL_DINAS);
        $this->assertFalse($available->contains('id', $this->driverA->id));
        $this->assertTrue($available->contains('id', $this->driverB1->id));

        try {
            $this->bookingService->createBooking($this->employeeJkt, [
                'vehicle_id' => $this->carJkt->id,
                'driver_id' => $this->driverA->id,
                'driver_name' => 'Spoofed Name',
                'purpose' => 'Test inactive user',
                'destination' => 'Depok',
                'start_time' => $start,
                'end_time' => $end,
            ]);
            $this->fail('Booking dengan akun pengemudi nonaktif seharusnya ditolak.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('tidak aktif', $e->getMessage());
        }

        // Canonical pool driver_name overrides arbitrary submitted name
        $booking = $this->bookingService->createBooking($this->employeeJkt, [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => 'Nama Palsu',
            'purpose' => 'Audit driver name',
            'destination' => 'Tangerang',
            'start_time' => $start,
            'end_time' => $end,
        ]);

        $this->assertSame($this->driverUserB1->name, $booking->driver_name);
    }

    #[Test]
    public function approve_booking_enforces_vehicle_and_driver_readiness_sim_validity_and_branch(): void
    {
        $start = Carbon::create(2026, 12, 6, 9, 0, 0);
        $end = Carbon::create(2026, 12, 6, 12, 0, 0);

        $booking = $this->bookingService->createBooking($this->employeeJkt, [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Inspeksi cabang',
            'destination' => 'Bogor',
            'start_time' => $start,
            'end_time' => $end,
        ]);

        // Expired SIM blocks admin approval
        $this->driverB1->update(['license_expiry' => '2026-12-01']);
        try {
            $this->bookingService->approveBooking($booking->fresh(), $this->adminJkt);
            $this->fail('Approval seharusnya gagal bila SIM driver kadaluarsa.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('kedaluwarsa', $e->getMessage());
        }

        $this->driverB1->update(['license_expiry' => '2028-12-31']);

        // Vehicle in maintenance blocks admin approval
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        try {
            $this->bookingService->approveBooking($booking->fresh(), $this->adminJkt);
            $this->fail('Approval seharusnya gagal bila kendaraan tidak tersedia.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('berstatus maintenance', $e->getMessage());
        }

        $this->carJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);

        // Branch mismatch blocks approval
        $this->driverB1->update(['branch_id' => $this->bdgBranch->id]);
        try {
            $this->bookingService->approveBooking($booking->fresh(), $this->adminJkt);
            $this->fail('Approval seharusnya gagal bila driver pindah cabang.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('cabang', $e->getMessage());
        }

        $this->driverB1->update(['branch_id' => $this->jktBranch->id]);
        $approved = $this->bookingService->approveBooking($booking->fresh(), $this->adminJkt);
        $this->assertSame(Booking::STATUS_APPROVED, $approved->status);
    }

    #[Test]
    public function checkout_blocks_concurrent_driver_or_vehicle_and_invalid_sim_or_inactive_user(): void
    {
        $trip1 = Booking::create([
            'booking_code' => 'BK-CHK-001',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Trip 1',
            'destination' => 'Bekasi',
            'start_time' => Carbon::create(2026, 12, 6, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 6, 10, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        $trip2 = Booking::create([
            'booking_code' => 'BK-CHK-002',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vanJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Trip 2 different vehicle',
            'destination' => 'Karawang',
            'start_time' => Carbon::create(2026, 12, 6, 13, 0, 0),
            'end_time' => Carbon::create(2026, 12, 6, 15, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        // 1. Check out Trip 1 succeeds
        $this->bookingService->checkOutTrip($trip1, $this->driverUserB1, [
            'start_odometer' => 15000,
        ]);

        // 2. Concurrent Trip 2 checkout for same driver (on_duty) is blocked
        try {
            $this->bookingService->checkOutTrip($trip2->fresh(), $this->driverUserB1, [
                'start_odometer' => 12000,
            ]);
            $this->fail('Driver yang sedang on_duty tidak boleh check-out perjalanan lain.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('belum di-check-in', $e->getMessage());
        }

        // 3. Incompatible SIM_A on van_logistik is blocked on checkout
        $incompatibleTrip = Booking::create([
            'booking_code' => 'BK-CHK-003',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vanJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverA->id,
            'driver_name' => $this->driverUserA->name,
            'purpose' => 'Van with SIM A',
            'destination' => 'Cikarang',
            'start_time' => Carbon::create(2026, 12, 6, 16, 0, 0),
            'end_time' => Carbon::create(2026, 12, 6, 18, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        try {
            $this->bookingService->checkOutTrip($incompatibleTrip, $this->driverUserA, [
                'start_odometer' => 12000,
            ]);
            $this->fail('Check-out dengan golongan SIM tidak sesuai seharusnya gagal.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('SIM_B1', $e->getMessage());
        }

        // 4. Vehicle concurrent checkout blocked when another approved trip has an unreturned checkoutLog
        $doubleCarTrip = Booking::create([
            'booking_code' => 'BK-CHK-004',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverA->id,
            'driver_name' => $this->driverUserA->name,
            'purpose' => 'Double checkout check',
            'destination' => 'Serpong',
            'start_time' => Carbon::create(2026, 12, 7, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 7, 10, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);
        // Simulate race where vehicle status appeared available while trip1 still has active checkoutLog
        $this->carJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);

        try {
            $this->bookingService->checkOutTrip($doubleCarTrip, $this->driverUserA, [
                'start_odometer' => 15000,
            ]);
            $this->fail('Double checkout pada kendaraan yang masih memiliki trip aktif harus ditolak.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('digunakan pada perjalanan lain', $e->getMessage());
        }

        // 5. Expired SIM & inactive driver user blocked on checkout
        $this->driverA->update(['license_expiry' => '2026-12-01']);
        $carTripA = Booking::create([
            'booking_code' => 'BK-CHK-005',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => Vehicle::create([
                'branch_id' => $this->jktBranch->id,
                'plate_number' => 'B 8300 NLG',
                'name' => 'Toyota Rush',
                'type' => Vehicle::TYPE_MOBIL_DINAS,
                'brand' => 'Toyota',
                'year' => 2024,
                'capacity' => 7,
                'current_odometer' => 9000,
                'last_service_odometer' => 0,
                'service_interval_km' => 10000,
                'status' => Vehicle::STATUS_AVAILABLE,
            ])->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverA->id,
            'driver_name' => $this->driverUserA->name,
            'purpose' => 'SIM expiry test',
            'destination' => 'Bogor',
            'start_time' => Carbon::create(2026, 12, 7, 11, 0, 0),
            'end_time' => Carbon::create(2026, 12, 7, 13, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        try {
            $this->bookingService->checkOutTrip($carTripA, $this->driverUserA, [
                'start_odometer' => 9000,
            ]);
            $this->fail('SIM kadaluarsa harus ditolak saat check-out.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('kedaluwarsa', $e->getMessage());
        }

        $this->driverA->update(['license_expiry' => '2028-12-31']);
        $this->driverUserA->update(['is_active' => false]);

        try {
            $this->bookingService->checkOutTrip($carTripA->fresh(), $this->driverUserA->fresh(), [
                'start_odometer' => 9000,
            ]);
            $this->fail('Pengemudi nonaktif harus ditolak saat check-out.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('tidak aktif', $e->getMessage());
        }
    }

    #[Test]
    public function checkin_and_return_preserve_inactive_and_multi_trip_driver_status_and_prevent_odometer_regression(): void
    {
        $trip1 = Booking::create([
            'booking_code' => 'BK-RET-001',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Multi trip 1',
            'destination' => 'Bandung',
            'start_time' => Carbon::create(2026, 12, 6, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 6, 11, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        $trip2 = Booking::create([
            'booking_code' => 'BK-RET-002',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vanJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Multi trip 2',
            'destination' => 'Purwakarta',
            'start_time' => Carbon::create(2026, 12, 6, 12, 0, 0),
            'end_time' => Carbon::create(2026, 12, 6, 16, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        // Both trips have active checkoutLogs (simulating legacy pre-existing concurrent trips)
        VehicleLog::create([
            'vehicle_id' => $this->carJkt->id,
            'booking_id' => $trip1->id,
            'recorded_by' => $this->driverUserB1->id,
            'log_type' => 'checked_out',
            'odometer_start' => 15000,
            'logged_at' => now(),
        ]);
        VehicleLog::create([
            'vehicle_id' => $this->vanJkt->id,
            'booking_id' => $trip2->id,
            'recorded_by' => $this->driverUserB1->id,
            'log_type' => 'checked_out',
            'odometer_start' => 12000,
            'logged_at' => now(),
        ]);
        $this->driverB1->update(['status' => Driver::STATUS_ON_DUTY]);

        // Vehicle 1 odometer already bumped concurrently to 15200 before trip1 checkin at 15100
        $this->carJkt->update(['current_odometer' => 15200, 'status' => Vehicle::STATUS_AVAILABLE]);

        // Check in trip1 while trip2 is still active -> driver MUST stay ON_DUTY and vehicle odometer MUST stay 15200
        $this->bookingService->checkInTrip($trip1, $this->driverUserB1, [
            'end_odometer' => 15100,
            'fuel_level' => 'full',
            'condition_status' => 'good',
        ]);

        $this->assertSame(Driver::STATUS_ON_DUTY, $this->driverB1->fresh()->status);
        $this->assertSame(15200, $this->carJkt->fresh()->current_odometer);

        // Now complete trip2 via admin recordReturn -> driver becomes AVAILABLE once no other active trips remain
        $this->bookingService->recordReturn($trip2, $this->adminJkt, [
            'end_odometer' => 12080,
            'fuel_level' => 'three_quarters',
            'condition_status' => 'good',
        ]);

        $this->assertSame(Driver::STATUS_AVAILABLE, $this->driverB1->fresh()->status);

        // Inactive driver status must be preserved when recording return / check-in
        $inactiveDriverBooking = Booking::create([
            'booking_code' => 'BK-RET-003',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverA->id,
            'driver_name' => $this->driverUserA->name,
            'purpose' => 'Inactive driver preserve check',
            'destination' => 'Serang',
            'start_time' => Carbon::create(2026, 12, 8, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 8, 11, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);
        $this->driverA->update(['status' => Driver::STATUS_INACTIVE]);

        $this->bookingService->recordReturn($inactiveDriverBooking, $this->adminJkt, [
            'end_odometer' => 15240,
            'fuel_level' => 'full',
            'condition_status' => 'good',
        ]);

        $this->assertSame(Driver::STATUS_INACTIVE, $this->driverA->fresh()->status);
    }

    #[Test]
    public function record_maintenance_captures_prior_odometer_start_in_vehicle_log(): void
    {
        $record = $this->bookingService->recordMaintenance($this->carJkt, $this->adminJkt, [
            'service_date' => '2026-12-05',
            'odometer_at_service' => 15500,
            'description' => 'Ganti oli dan pengecekan rem',
            'cost' => 450000.50,
            'restore_available' => true,
        ]);

        $this->assertSame(15500, $record->odometer_at_service);
        $this->assertDatabaseHas('vehicle_logs', [
            'vehicle_id' => $this->carJkt->id,
            'log_type' => 'maintenance',
            'odometer_start' => 15000,
            'odometer_end' => 15500,
            'distance_km' => 0,
        ]);
    }

    #[Test]
    public function numeric_overflow_and_service_odometer_bounds_are_validated_and_decimals_accepted(): void
    {
        // StoreVehicleRequest rejects last_service_odometer > current_odometer & overflow
        $respVehicle = $this->actingAs($this->adminJkt)->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 7777 NLG',
            'name' => 'Toyota Kijang',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 4294967296,
            'last_service_odometer' => 4294967296,
            'service_interval_km' => 10000,
        ]);
        $respVehicle->assertSessionHasErrors(['current_odometer', 'last_service_odometer']);

        $respLte = $this->actingAs($this->adminJkt)->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 7778 NLG',
            'name' => 'Toyota Kijang 2',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 10000,
            'last_service_odometer' => 12000,
            'service_interval_km' => 10000,
        ]);
        $respLte->assertSessionHasErrors(['last_service_odometer']);

        // StoreVehicleReturnRequest rejects overflow and accepts decimal costs
        $approved = Booking::create([
            'booking_code' => 'BK-DEC-001',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Decimal cost test',
            'destination' => 'Jakarta',
            'start_time' => Carbon::create(2026, 12, 6, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 6, 11, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        $overflowReturn = $this->actingAs($this->adminJkt)->post(route('admin.bookings.return', $approved), [
            'end_odometer' => 4294967296,
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'fuel_cost' => 10000000000.00,
        ]);
        $overflowReturn->assertSessionHasErrors(['end_odometer', 'fuel_cost']);

        $decimalReturn = $this->actingAs($this->adminJkt)->post(route('admin.bookings.return', $approved), [
            'end_odometer' => 15060,
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'fuel_cost' => '52500.50',
            'toll_cost' => '18500.25',
            'other_cost' => '5000.25',
        ]);
        $decimalReturn->assertRedirect();
        $decimalReturn->assertSessionHasNoErrors();

        $log = VehicleLog::query()->where('booking_id', $approved->id)->where('log_type', 'returned')->firstOrFail();
        $this->assertEquals(52500.50, $log->fuel_cost);
        $this->assertEquals(18500.25, $log->toll_cost);

        // Driver check-in & maintenance HTML expose step="0.01"
        $adminHtml = $this->actingAs($this->adminJkt)->get(route('admin.dashboard'));
        $adminHtml->assertOk();
        $adminHtml->assertSee('step="0.01"', false);

        $driverHtml = $this->actingAs($this->driverUserB1)->get(route('driver.trips.index'));
        $driverHtml->assertOk();
        $driverHtml->assertSee('step="0.01"', false);
    }

    #[Test]
    public function navbar_counts_older_unread_notifications_beyond_10_batch_and_marks_all_read(): void
    {
        // Create 1 older unread notification and 10 newer read notifications
        $dummyBooking = Booking::create([
            'booking_code' => 'BK-NTF-001',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Notif batch check',
            'destination' => 'Jakarta',
            'start_time' => Carbon::create(2026, 12, 6, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 6, 10, 0, 0),
            'status' => Booking::STATUS_PENDING_ADMIN_APPROVAL,
        ]);

        $payload = (new BookingStatusNotification($dummyBooking, 'submitted', 'Status', 'Message'))->toArray($this->employeeJkt);
        DB::table('notifications')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => BookingStatusNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $this->employeeJkt->id,
            'data' => json_encode($payload, JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        for ($i = 0; $i < 10; $i++) {
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => BookingStatusNotification::class,
                'notifiable_type' => User::class,
                'notifiable_id' => $this->employeeJkt->id,
                'data' => json_encode($payload, JSON_THROW_ON_ERROR),
                'read_at' => now()->subMinutes(5),
                'created_at' => now()->subMinutes(10 - $i),
                'updated_at' => now()->subMinutes(5),
            ]);
        }

        $resp = $this->actingAs($this->employeeJkt)->get(route('employee.bookings.index'));
        $resp->assertOk();
        $resp->assertSee('1 belum dibaca');
        $resp->assertSee('<span class="dot-count">1</span>', false);

        $markAll = $this->actingAs($this->employeeJkt)->post(route('notifications.read-all'));
        $markAll->assertRedirect();
        $this->assertSame(0, $this->employeeJkt->unreadNotifications()->count());
    }

    #[Test]
    public function send_return_reminders_isolates_per_recipient_failures_and_updates_sent_at_appropriately(): void
    {
        $failingBooking = Booking::create([
            'booking_code' => 'BK-REM-FAIL',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Reminder isolation test 1',
            'destination' => 'Bekasi',
            'start_time' => now()->subHours(2),
            'end_time' => now()->addMinutes(20),
            'status' => Booking::STATUS_APPROVED,
        ]);

        // Employee fails; driver succeeds; also another booking whose only active recipient fails
        $employeeAllFail = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-REM-FAIL',
            'name' => 'All Fail Employee',
            'email' => 'allfail@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $allFailBooking = Booking::create([
            'booking_code' => 'BK-REM-RETRY',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $employeeAllFail->id,
            'vehicle_id' => $this->vanJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $employeeAllFail->name,
            'purpose' => 'Reminder all-fail retry test',
            'destination' => 'Cibitung',
            'start_time' => now()->subHours(2),
            'end_time' => now()->addMinutes(15),
            'status' => Booking::STATUS_APPROVED,
        ]);

        $failingUserIds = [$this->employeeJkt->id, $employeeAllFail->id];
        $deliveredIds = [];

        app()->instance(NotificationChannelInterface::class, new class($failingUserIds, $deliveredIds) implements NotificationChannelInterface {
            /**
             * @param  list<int>  $failingIds
             * @param  list<int>  $delivered
             */
            public function __construct(private array $failingIds, private array &$delivered)
            {
            }

            public function send(User $recipient, string $title, string $message, array $metadata = []): bool
            {
                if (in_array($recipient->id, $this->failingIds, true)) {
                    throw new \RuntimeException('Simulated WhatsApp gateway outage for user '.$recipient->id);
                }

                $this->delivered[] = $recipient->id;

                return true;
            }
        });

        $exitCode = $this->artisan('app:send-return-reminders');
        $this->assertSame(0, $exitCode);

        // Partial delivery succeeded for driverUserB1 -> failingBooking marked as sent, and driver delivered
        $this->assertContains($this->driverUserB1->id, $deliveredIds);
        $this->assertNotNull($failingBooking->fresh()->return_reminder_sent_at);

        // Zero deliveries on allFailBooking -> return_reminder_sent_at stays null for retry
        $this->assertNull($allFailBooking->fresh()->return_reminder_sent_at);
    }

    #[Test]
    public function ui_templates_escape_modals_without_inline_onclick_render_accurate_labels_and_clean_redirects(): void
    {
        Booking::create([
            'booking_code' => 'BK-UI-REJ',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Rejected label check',
            'destination' => "PT 'Quote' Test",
            'start_time' => Carbon::create(2026, 12, 6, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 6, 11, 0, 0),
            'status' => Booking::STATUS_REJECTED,
        ]);

        Booking::create([
            'booking_code' => 'BK-UI-CAN',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Cancelled label check',
            'destination' => 'Bekasi',
            'start_time' => Carbon::create(2026, 12, 7, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 7, 11, 0, 0),
            'status' => Booking::STATUS_CANCELLED,
        ]);

        Booking::create([
            'booking_code' => 'BK-UI-PND',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Pending reject btn check',
            'destination' => "Tujuan \"Quotes\" & 'Single'",
            'start_time' => Carbon::create(2026, 12, 8, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 8, 17, 0, 0),
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        Booking::create([
            'booking_code' => 'BK-UI-ADM',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Admin reject btn check',
            'destination' => "Tujuan 'XSS'",
            'start_time' => Carbon::create(2026, 12, 9, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 9, 10, 0, 0),
            'status' => Booking::STATUS_PENDING_ADMIN_APPROVAL,
        ]);

        Booking::create([
            'booking_code' => 'BK-UI-MULTI',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Multiday driver card check',
            'destination' => 'Surabaya',
            'start_time' => Carbon::create(2026, 12, 10, 8, 0, 0),
            'end_time' => Carbon::create(2026, 12, 12, 17, 0, 0),
            'status' => Booking::STATUS_APPROVED,
        ]);

        $adminResp = $this->actingAs($this->adminJkt)->get(route('admin.dashboard'));
        $adminResp->assertOk();
        $adminResp->assertSee('data-reject-btn', false);
        $adminResp->assertDontSee('onclick="openRejectModal', false);
        $adminResp->assertSee('Ditolak');
        $adminResp->assertSee('Dibatalkan');

        $headResp = $this->actingAs($this->kadivOpsJkt)->get(route('division-head.approvals.index'));
        $headResp->assertOk();
        $headResp->assertSee('data-head-reject-btn', false);
        $headResp->assertDontSee('onclick="openHeadRejectModal', false);

        // Driver portal: inactive status renders 'Tidak Aktif', multiday shows end date, no inline onclick
        $this->driverB1->update(['status' => Driver::STATUS_INACTIVE]);
        $driverResp = $this->actingAs($this->driverUserB1)->get(route('driver.trips.index'));
        $driverResp->assertOk();
        $driverResp->assertSee('Tidak Aktif');
        $driverResp->assertSee('12 Dec, 17:00');
        $driverResp->assertSee('data-checkout-btn', false);
        $driverResp->assertDontSee('onclick="openCheckOutModal', false);
        $driverResp->assertSee('Ditolak');
        $driverResp->assertSee('Dibatalkan');

        // Redirect from #vehicles action strips stale ?tab=reports query param
        $statusRedirect = $this->actingAs($this->adminJkt)
            ->from(route('admin.dashboard', ['tab' => 'reports']))
            ->patch(route('admin.vehicles.status', $this->carJkt), [
                'status' => Vehicle::STATUS_MAINTENANCE,
                '_tab' => 'vehicles',
            ]);
        $statusRedirect->assertRedirect();
        $location = (string) $statusRedirect->headers->get('Location');
        $this->assertStringNotContainsString('tab=reports', $location);
        $this->assertStringEndsWith('#vehicles', $location);

        // Validation error on create_driver must NOT leak old() values into create_vehicle form
        $driverFail = $this->actingAs($this->adminJkt)
            ->from(route('admin.dashboard', ['tab' => 'reports']))
            ->post(route('admin.drivers.store'), [
                '_tab' => 'vehicles',
                '_form' => 'create_driver',
                'branch_id' => $this->jktBranch->id,
                'division_id' => $this->opsDivision->id,
                'employee_code' => '',
                'name' => 'Driver Old Isolation Name',
                'email' => 'bad-email',
                'license_number' => 'SIM-ISO-01',
                'license_type' => 'SIM_A',
                'license_expiry' => '2028-12-31',
            ]);
        $driverFail->assertRedirect();
        $failLocation = (string) $driverFail->headers->get('Location');
        $this->assertStringNotContainsString('tab=reports', $failLocation);
        $this->assertStringEndsWith('#vehicles', $failLocation);

        $afterDriverFail = $this->actingAs($this->adminJkt)->get(route('admin.dashboard'));
        $afterDriverFail->assertOk();
        $afterDriverFail->assertSee('name="name" value="Driver Old Isolation Name" placeholder="Nama Lengkap Pengemudi"', false);
        $afterDriverFail->assertSee('name="name" value="" placeholder="Toyota Innova Zenix"', false);
    }
}
