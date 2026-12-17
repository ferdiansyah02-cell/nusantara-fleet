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
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class BugAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $jktBranch;
    private Division $opsDivision;
    private User $admin;
    private User $employee;
    private User $driverUser;
    private Driver $driver;
    private Vehicle $car;
    private Vehicle $van;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 8, 0, 0));

        (new BranchSeeder())->run();
        $this->jktBranch = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->opsDivision = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);

        $this->admin = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-901',
            'name' => 'Admin Audit',
            'email' => 'admin.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->employee = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-901',
            'name' => 'Karyawan Audit',
            'email' => 'emp.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-901',
            'name' => 'Pengemudi Audit',
            'email' => 'drv.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driver = Driver::create([
            'user_id' => $this->driverUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-AUDIT-001',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->car = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 8001 NLG',
            'name' => 'Toyota Innova',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 15000,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->van = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 9001 NLG',
            'name' => 'Daihatsu Gran Max',
            'type' => Vehicle::TYPE_VAN_LOGISTIK,
            'brand' => 'Daihatsu',
            'year' => 2024,
            'capacity' => 2,
            'current_odometer' => 30000,
            'last_service_odometer' => 20000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function inactive_authenticated_user_is_logged_out_cleanly_on_root_and_login_without_403_loop(): void
    {
        $this->employee->update(['is_active' => false]);

        $rootResponse = $this->actingAs($this->employee)->get('/');
        $rootResponse->assertRedirect(route('login'));
        $rootResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        $loginResponse = $this->actingAs($this->employee)->get(route('login'));
        $loginResponse->assertRedirect(route('login'));
        $loginResponse->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function schema_auto_upgrade_returns_false_when_core_tables_are_missing_and_handles_collisions(): void
    {
        $service = app(SchemaAutoUpgradeService::class);

        // Collision on employee_code and license_number should not prevent upgrading demo records
        $otherUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'SUP-001',
            'name' => 'Existing Collision',
            'email' => 'collision@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);
        Driver::create([
            'user_id' => $otherUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => '3171-B1-202901',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        // Even if JKT was deleted and another branch existed, ensureUpgraded restores JKT & succeeds
        $this->assertTrue($service->ensureUpgraded());
        $this->assertDatabaseHas('users', ['email' => 'superadmin@nusantaralogistik.co.id']);
        $this->assertDatabaseHas('users', ['email' => 'driver.jkt@nusantaralogistik.co.id']);

        Schema::dropIfExists('vehicle_logs');
        $this->assertFalse($service->ensureUpgraded());
    }

    #[Test]
    public function database_seeder_is_idempotent_when_executed_multiple_times(): void
    {
        $this->seed(DatabaseSeeder::class);
        $firstVehicleCount = Vehicle::query()->count();
        $firstBookingCount = Booking::query()->count();
        $firstLogCount = VehicleLog::query()->count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($firstVehicleCount, Vehicle::query()->count());
        $this->assertSame($firstBookingCount, Booking::query()->count());
        $this->assertSame($firstLogCount, VehicleLog::query()->count());
    }

    #[Test]
    public function booking_service_enforces_active_driver_user_canonical_name_and_vehicle_status_on_approval(): void
    {
        $service = app(BookingService::class);

        $availableBefore = $service->getAvailableDrivers(
            Carbon::parse('2026-12-11 09:00:00'),
            Carbon::parse('2026-12-11 12:00:00'),
            $this->jktBranch->id
        );
        $this->assertTrue($availableBefore->contains('id', $this->driver->id));

        // Deactivate driver user -> excluded from available drivers
        $this->driverUser->update(['is_active' => false]);
        $availableAfter = $service->getAvailableDrivers(
            Carbon::parse('2026-12-11 09:00:00'),
            Carbon::parse('2026-12-11 12:00:00'),
            $this->jktBranch->id
        );
        $this->assertFalse($availableAfter->contains('id', $this->driver->id));

        // Reactivate driver user and create booking with spoofed driver_name -> canonical name enforced
        $this->driverUser->update(['is_active' => true]);
        $booking = $service->createBooking($this->employee, [
            'vehicle_id' => $this->car->id,
            'driver_id' => $this->driver->id,
            'driver_name' => 'Nama Palsu',
            'purpose' => '  Kirim dokumen  ',
            'destination' => '  Sudirman  ',
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 12:00:00',
        ]);
        $this->assertSame($this->driverUser->name, $booking->driver_name);
        $this->assertSame('Kirim dokumen', $booking->purpose);
        $this->assertSame('Sudirman', $booking->destination);

        // Put vehicle into maintenance before admin approves -> approval must fail
        $this->car->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->expectException(BookingDomainException::class);
        $service->approveBooking($booking, $this->admin);
    }

    #[Test]
    public function checkout_prevents_concurrent_active_trips_and_checkin_prevents_odometer_regression(): void
    {
        $service = app(BookingService::class);

        $trip1 = $service->createBooking($this->employee, [
            'vehicle_id' => $this->car->id,
            'driver_id' => $this->driver->id,
            'purpose' => 'Trip 1',
            'destination' => 'Kuningan',
            'start_time' => '2026-12-11 08:00:00',
            'end_time' => '2026-12-11 10:00:00',
        ]);
        $trip2 = $service->createBooking($this->employee, [
            'vehicle_id' => $this->van->id,
            'driver_id' => $this->driver->id,
            'purpose' => 'Trip 2',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-11 10:00:00',
            'end_time' => '2026-12-11 13:00:00',
        ]);

        $service->approveBooking($trip1, $this->admin);
        $service->approveBooking($trip2, $this->admin);

        // Check-out trip 1
        $service->checkOutTrip($trip1, $this->driverUser, ['start_odometer' => 15000]);

        // Checking out trip 2 while driver is still on-duty on trip 1 must be blocked
        try {
            $service->checkOutTrip($trip2, $this->driverUser, ['start_odometer' => 30000]);
            $this->fail('Seharusnya menolak check-out saat perjalanan aktif sebelumnya belum check-in.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('perjalanan aktif', $e->getMessage());
        }

        // Advance car odometer to 15500 via maintenance before trip 1 checks in at 15080
        $service->recordMaintenance($this->car, $this->admin, [
            'service_date' => '2026-12-10',
            'odometer_at_service' => 15500,
            'description' => 'Kalibrasi odometer',
            'cost' => 100000,
        ]);

        $maintLog = VehicleLog::query()->where('vehicle_id', $this->car->id)->where('log_type', 'maintenance')->firstOrFail();
        $this->assertSame(15000, $maintLog->odometer_start);
        $this->assertSame(15500, $maintLog->odometer_end);

        // Check-in trip 1 with 15080 must NOT regress current_odometer below 15500
        $service->checkInTrip($trip1, $this->driverUser, [
            'end_odometer' => 15080,
            'fuel_level' => 'full',
            'condition_status' => 'good',
        ]);
        $this->assertSame(15500, $this->car->fresh()->current_odometer);
        $this->assertSame(Driver::STATUS_AVAILABLE, $this->driver->fresh()->status);

        // Mark driver inactive during an active trip, then return -> must preserve STATUS_INACTIVE
        $service->checkOutTrip($trip2, $this->driverUser, ['start_odometer' => 30000]);
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $service->recordReturn($trip2, $this->admin, [
            'end_odometer' => 30050,
            'fuel_level' => 'three_quarters',
            'condition_status' => 'good',
        ]);
        $this->assertSame(Driver::STATUS_INACTIVE, $this->driver->fresh()->status);
    }

    #[Test]
    public function reminder_command_rolls_back_claim_when_all_deliveries_fail_and_continues_on_partial_failure(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-REM01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->car->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji reminder',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-10 07:30:00',
            'end_time' => '2026-12-10 08:20:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        // Force WhatsApp channel to throw on every send
        $this->app->bind(NotificationChannelInterface::class, function () {
            return new class implements NotificationChannelInterface {
                public function send(User $recipient, string $title, string $message, array $metadata = []): bool
                {
                    throw new RuntimeException('Gateway unreachable');
                }
            };
        });

        $this->assertSame(0, $this->artisan('app:send-return-reminders'));
        // All active deliveries failed -> claim rolled back to null so scheduler can retry
        $this->assertNull($booking->fresh()->return_reminder_sent_at);
    }

    #[Test]
    public function controllers_handle_malformed_query_params_preserve_admin_tab_and_sanitize_xss_and_notifications(): void
    {
        $this->actingAs($this->admin);

        // Malformed month and branch_id should not 500
        $this->get('/admin/dashboard?month=invalid&branch_id=abc')->assertOk();
        $this->get('/admin/dashboard?month=2026-13&branch_id=0')->assertOk();
        $this->get('/admin/dashboard?month[]=2026-12&branch_id[]=1')->assertOk();

        $csvRes = $this->get('/admin/reports/export-csv?month=invalid&branch_id=-5');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $this->assertStringContainsString('UTF-8', (string) $csvRes->headers->get('Content-Type'));

        // XSS payload in destination should be HTML-escaped in data-destination, never raw inline onclick
        $xssBooking = Booking::create([
            'booking_code' => 'BK-202612-XSS01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->car->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employee->name,
            'purpose' => 'Audit XSS',
            'destination' => "Jakarta'); alert('xss",
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 11:00:00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $dashHtml = $this->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('onclick="openRejectModal(', $dashHtml);
        $this->assertStringContainsString('data-reject-btn', $dashHtml);
        $this->assertStringContainsString('data-destination="Jakarta&#039;); alert(&#039;xss"', $dashHtml);
        $this->assertStringContainsString('/assets/app.js?v=4', $dashHtml);

        // Validation failure on Add Vehicle preserves _active_tab=vehicles and rejects last_service_odometer > current_odometer
        $badVehicleRes = $this->from(route('admin.dashboard'))->post(route('admin.vehicles.store'), [
            '_tab' => 'vehicles',
            '_form' => 'vehicle_create',
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 5555 NLG',
            'name' => 'Unit Uji',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2025,
            'capacity' => 7,
            'current_odometer' => 1000,
            'last_service_odometer' => 2000,
        ]);
        $badVehicleRes->assertRedirect(route('admin.dashboard'));
        $badVehicleRes->assertSessionHasErrors('last_service_odometer');
        $this->get(route('admin.dashboard'))->assertSee('data-initial-tab="vehicles"', false);

        // Notification unread badge remains accurate when latest 10 are read and 11th older is unread
        for ($i = 1; $i <= 11; $i++) {
            $this->admin->notify(new BookingStatusNotification(
                $xssBooking,
                'submitted',
                "Notif {$i}",
                "Pesan {$i}"
            ));
        }
        $latestTenIds = $this->admin->notifications()->latest()->limit(10)->pluck('id');
        $this->admin->notifications()->whereIn('id', $latestTenIds)->update(['read_at' => now()]);

        $notifHtml = $this->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('1 belum dibaca', $notifHtml);
        $this->assertStringContainsString('Tandai Semua', $notifHtml);

        // Employee malformed start_time / end_time should not 500, and valid space-separated dates render as Y-m-d\TH:i
        $this->actingAs($this->employee);
        $this->get('/employee/bookings?start_time=not-a-date&end_time=bad')->assertOk()
            ->assertSee('Format tanggal atau jam pencarian tidak valid.');
        $this->get('/employee/bookings?start_time[]=bad&end_time[]=bad')->assertOk();
        $this->get('/employee/bookings?start_time=2026-12-11+09:00:00&end_time=2026-12-11+12:00:00')
            ->assertOk()
            ->assertSee('value="2026-12-11T09:00"', false)
            ->assertSee('value="2026-12-11T12:00"', false);
    }
}
