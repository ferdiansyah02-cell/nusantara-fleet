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
    private User $superAdmin;
    private User $adminJkt;
    private User $kadivOpsJkt;
    private User $employeeJkt;
    private User $driverUserB1;
    private Driver $driverB1;
    private Vehicle $carJkt;
    private Vehicle $vanJkt;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 8, 0, 0, 'Asia/Jakarta'));

        (new BranchSeeder())->run();
        $this->jktBranch = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->opsDivision = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);

        $this->superAdmin = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'SUP-200',
            'name' => 'Super Admin Audit',
            'email' => 'super.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->adminJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-201',
            'name' => 'Admin Audit JKT',
            'email' => 'admin.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->kadivOpsJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'HD-201',
            'name' => 'Kadiv Audit OPS',
            'email' => 'kadiv.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'is_active' => true,
        ]);

        $this->employeeJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-201',
            'name' => 'Rina Wijaya',
            'email' => 'rina.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverUserB1 = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-201',
            'name' => 'Slamet Riyadi',
            'email' => 'driver.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driverB1 = Driver::create([
            'user_id' => $this->driverUserB1->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => '3171-B1-202999',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->carJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 2001 NLG',
            'name' => 'Toyota Avanza',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 10000,
            'last_service_odometer' => 5000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->vanJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 9001 NLG',
            'name' => 'Daihatsu Gran Max',
            'type' => Vehicle::TYPE_VAN_LOGISTIK,
            'brand' => 'Daihatsu',
            'year' => 2024,
            'capacity' => 2,
            'current_odometer' => 20000,
            'last_service_odometer' => 15000,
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
    public function query_parameter_validation_handles_malformed_dates_and_branch_ids_safely(): void
    {
        $this->actingAs($this->superAdmin);

        foreach ([
            ['month' => '', 'branch_id' => '0'],
            ['month' => 'invalid-month', 'branch_id' => '-5'],
            ['month' => '2026-13', 'branch_id' => 'abc'],
            ['month' => ['2026-12'], 'branch_id' => ['1']],
        ] as $params) {
            $dash = $this->get(route('admin.dashboard', $params));
            $dash->assertOk();
            $this->assertSame('2026-12', $dash->viewData('selectedMonth'));
            $this->assertNull($dash->viewData('selectedBranchId'));

            $csv = $this->get(route('admin.reports.export', $params));
            $csv->assertOk();
            $this->assertSame('text/csv; charset=UTF-8', $csv->headers->get('content-type'));
        }

        $this->actingAs($this->employeeJkt);

        $this->get(route('employee.bookings.index', [
            'start_time' => 'not-a-date',
            'end_time' => 'also-bad',
        ]))->assertOk()->assertSee('Format tanggal atau jam pencarian tidak valid.');

        $this->get(route('employee.bookings.index', [
            'start_time' => ['2026-12-11 09:00:00'],
            'end_time' => '2026-12-11 12:00:00',
        ]))->assertOk();

        $this->get(route('employee.bookings.index', [
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 12:00:00',
        ]))
            ->assertOk()
            ->assertSee('value="2026-12-11T09:00"', false)
            ->assertSee('value="2026-12-11T12:00"', false);
    }

    #[Test]
    public function approval_and_checkout_enforce_vehicle_availability_driver_activity_and_sim_eligibility(): void
    {
        $service = app(BookingService::class);

        // 1. User driver non-aktif tidak muncul di daftar tersedia dan ditolak saat createBooking
        $this->driverUserB1->update(['is_active' => false]);
        $available = $service->getAvailableDrivers(
            Carbon::parse('2026-12-11 09:00:00'),
            Carbon::parse('2026-12-11 12:00:00'),
            $this->jktBranch->id
        );
        $this->assertFalse($available->contains('id', $this->driverB1->id));

        $this->actingAs($this->employeeJkt)
            ->post(route('employee.bookings.store'), [
                'vehicle_id' => $this->carJkt->id,
                'driver_id' => $this->driverB1->id,
                'purpose' => 'Test driver inactive',
                'destination' => 'Jakarta',
                'start_time' => '2026-12-11 09:00:00',
                'end_time' => '2026-12-11 12:00:00',
            ])
            ->assertSessionHasErrors('booking');

        // 2. Reactivate driver -> driver_name selalu mengikuti nama kanonis driver pool walau dikirim driver_name lain
        $this->driverUserB1->update(['is_active' => true]);
        $this->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => 'Nama Palsu Karyawan',
            'purpose' => 'Antar direksi',
            'destination' => 'SCBD',
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 12:00:00',
        ])->assertSessionHas('success');

        $booking = Booking::query()->firstOrFail();
        $this->assertSame('Slamet Riyadi', $booking->driver_name);

        // 3. Jika kendaraan masuk maintenance sebelum approval admin, approveBooking ditolak
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');

        // 4. Jika SIM driver kedaluwarsa sebelum approval admin, approveBooking ditolak
        $this->carJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);
        $this->driverB1->update(['license_expiry' => '2026-12-10']);
        $this->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');

        // 5. Setujui booking -> kemudian uji check-out guards
        $this->driverB1->update(['license_expiry' => '2028-12-31']);
        $this->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHas('success');

        // Driver tidak boleh check-out jika driver sudah on_duty atau kendaraan maintenance
        $this->driverB1->update(['status' => Driver::STATUS_ON_DUTY]);
        $this->actingAs($this->driverUserB1)
            ->post(route('driver.trips.checkout', $booking), ['start_odometer' => 10000])
            ->assertSessionHasErrors('driver');

        $this->driverB1->update(['status' => Driver::STATUS_AVAILABLE]);
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->post(route('driver.trips.checkout', $booking), ['start_odometer' => 10000])
            ->assertSessionHasErrors('driver');

        $this->carJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);
        $this->post(route('driver.trips.checkout', $booking), ['start_odometer' => 10000])
            ->assertSessionHas('success');

        // 6. Booking kedua untuk kendaraan yang sama tidak boleh check-out selama perjalanan pertama belum check-in
        $secondDriverUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-202',
            'name' => 'Agus Kedua',
            'email' => 'driver2.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);
        $secondDriver = Driver::create([
            'user_id' => $secondDriverUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => '3171-B1-202998',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $secondBooking = Booking::create([
            'booking_code' => 'BK-202612-CONC02',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $secondDriver->id,
            'driver_name' => $secondDriverUser->name,
            'purpose' => 'Sesi sore',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-11 13:00:00',
            'end_time' => '2026-12-11 16:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->actingAs($secondDriverUser)
            ->post(route('driver.trips.checkout', $secondBooking), ['start_odometer' => 10000])
            ->assertSessionHasErrors('driver');
    }

    #[Test]
    public function return_and_maintenance_preserve_monotonic_odometer_driver_status_and_prior_log_odometer(): void
    {
        $service = app(BookingService::class);

        $booking = Booking::create([
            'booking_code' => 'BK-202612-ODO01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Uji odometer',
            'destination' => 'Bandung',
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 12:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $service->checkOutTrip($booking, $this->driverUserB1, ['start_odometer' => 10000]);

        // Simulasikan maintenance menaikkan odometer kendaraan menjadi 10800 dan driver dinonaktifkan di tengah jalan
        $service->recordMaintenance($this->carJkt->fresh(), $this->adminJkt, [
            'service_date' => '2026-12-11',
            'odometer_at_service' => 10800,
            'description' => 'Ganti oli darurat',
            'cost' => 450000,
            'restore_available' => true,
        ]);

        $maintenanceLog = VehicleLog::query()
            ->where('vehicle_id', $this->carJkt->id)
            ->where('log_type', 'maintenance')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(10000, $maintenanceLog->odometer_start);
        $this->assertSame(10800, $maintenanceLog->odometer_end);

        // Driver dinonaktifkan sebelum check-in; odometer akhir 10200 (>= 10000 checkout) tidak boleh menurunkan 10800
        $this->driverB1->update(['status' => Driver::STATUS_INACTIVE]);
        $service->checkInTrip($booking->fresh(), $this->driverUserB1, [
            'end_odometer' => 10200,
            'fuel_level' => 'half',
            'condition_status' => 'good',
        ]);

        $this->assertSame(10800, $this->carJkt->fresh()->current_odometer);
        $this->assertSame(Driver::STATUS_INACTIVE, $this->driverB1->fresh()->status);
    }

    #[Test]
    public function views_escape_xss_payloads_sync_employee_ui_and_localize_driver_statuses(): void
    {
        $xssDestination = "Jakarta'); alert('xss'); //";

        $headBooking = Booking::create([
            'booking_code' => 'BK-202612-XSS01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Uji sanitasi XSS',
            'destination' => $xssDestination,
            'start_time' => '2026-12-11 08:00:00',
            'end_time' => '2026-12-11 17:00:00',
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        $kadivHtml = $this->actingAs($this->kadivOpsJkt)
            ->get(route('division-head.approvals.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('onclick="openHeadRejectModal(', $kadivHtml);
        $this->assertStringContainsString('data-head-reject-trigger', $kadivHtml);
        $this->assertStringNotContainsString("alert('xss')", $kadivHtml);

        $headBooking->update(['status' => Booking::STATUS_PENDING_ADMIN_APPROVAL]);
        $adminHtml = $this->actingAs($this->adminJkt)
            ->get(route('admin.dashboard', ['month' => '2026-12']))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('onclick="openRejectModal(', $adminHtml);
        $this->assertStringContainsString('data-admin-modal="reject"', $adminHtml);
        $this->assertStringNotContainsString("alert('xss')", $adminHtml);

        // Driver portal: cross-day active trip & localized rejected/pending statuses
        Booking::create([
            'booking_code' => 'BK-202612-DRV01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Perjalanan lintas hari',
            'destination' => 'Semarang',
            'start_time' => '2026-12-12 08:00:00',
            'end_time' => '2026-12-13 17:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        Booking::create([
            'booking_code' => 'BK-202612-DRV02',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Ditolak',
            'destination' => 'Bogor',
            'start_time' => '2026-12-14 09:00:00',
            'end_time' => '2026-12-14 12:00:00',
            'status' => Booking::STATUS_REJECTED,
        ]);

        $driverHtml = $this->actingAs($this->driverUserB1)
            ->get(route('driver.trips.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('13 Dec, 17:00', $driverHtml);
        $this->assertStringContainsString('Menunggu Admin', $driverHtml);
        $this->assertStringContainsString('Ditolak', $driverHtml);
        $this->assertStringNotContainsString('onclick="openCheckOutModal(', $driverHtml);

        $empHtml = $this->actingAs($this->employeeJkt)
            ->get(route('employee.bookings.index', [
                'start_time' => '2026-12-15 09:00',
                'end_time' => '2026-12-15 12:00',
            ]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-self-name="Rina Wijaya"', $empHtml);
        $this->assertStringContainsString('data-license-type="SIM_B1"', $empHtml);
        $this->assertStringContainsString('data-vehicle-type="van_logistik"', $empHtml);
    }

    #[Test]
    public function admin_tab_persistence_old_input_preservation_and_form_request_bounds(): void
    {
        $this->actingAs($this->adminJkt);

        $this->post(route('admin.vehicles.store'), [
            '_tab' => 'vehicles',
            '_form' => 'vehicle',
            'plate_number' => 'B 9999 MAX',
            'name' => 'Overflow Test',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2025,
            'capacity' => 5,
            'current_odometer' => 99999999999,
        ])->assertSessionHasErrors('current_odometer');

        $this->post(route('admin.vehicles.store'), [
            '_tab' => 'vehicles',
            '_form' => 'vehicle',
            'plate_number' => 'B 9998 MIN',
            'name' => 'Service Odo > Current',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2025,
            'capacity' => 5,
            'current_odometer' => 1000,
            'last_service_odometer' => 5000,
        ])->assertSessionHasErrors('last_service_odometer');

        $this->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
            '_tab' => 'bookings',
            'service_date' => '2026-12-10',
            'odometer_at_service' => 11000,
            'description' => 'Over cost',
            'cost' => 999999999999,
        ])->assertSessionHasErrors('cost');

        $successResp = $this->from('/admin/dashboard?month=2026-12&tab=stale')
            ->post(route('admin.vehicles.store'), [
                '_tab' => 'vehicles',
                '_form' => 'vehicle',
                'plate_number' => 'B 7777 NLG',
                'name' => 'Honda HR-V',
                'type' => 'mobil_dinas',
                'brand' => 'Honda',
                'year' => 2025,
                'capacity' => 5,
                'current_odometer' => 1500,
            ]);

        $successResp->assertRedirect('/admin/dashboard?month=2026-12');
        $successResp->assertSessionHas('_active_tab', 'vehicles');
    }

    #[Test]
    public function inactive_authenticated_user_escapes_403_loop_at_root_and_login(): void
    {
        $this->actingAs($this->employeeJkt);
        $this->employeeJkt->update(['is_active' => false]);

        $this->get('/employee/bookings')->assertForbidden();

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($this->employeeJkt);
        $this->get(route('login'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test]
    public function notifications_badge_counts_beyond_ten_and_reminder_command_handles_failures_and_idempotency(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-NTF01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Uji notifikasi',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-10 07:30:00',
            'end_time' => '2026-12-10 08:20:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        // Buat 12 notifikasi dan tandai notifikasi terbaru sebagai dibaca -> tersisa 11 unread
        for ($i = 1; $i <= 12; $i++) {
            $this->employeeJkt->notify(new BookingStatusNotification(
                $booking,
                'submitted',
                "Notif {$i}",
                "Pesan {$i}"
            ));
        }

        $newest = $this->employeeJkt->notifications()->latest()->firstOrFail();
        $newest->markAsRead();

        $this->actingAs($this->employeeJkt)
            ->get(route('employee.bookings.index'))
            ->assertOk()
            ->assertSee('11 belum dibaca')
            ->assertSee('9+');

        $this->post(route('notifications.read-all'))->assertSessionHas('success');
        $this->assertSame(0, $this->employeeJkt->fresh()->unreadNotifications()->count());

        // Booking kedua untuk uji ketahanan batch pada return reminder command
        $booking2 = Booking::create([
            'booking_code' => 'BK-202612-REM02',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Reminder test 2',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-10 07:30:00',
            'end_time' => '2026-12-10 08:25:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->employeeJkt->update(['phone' => '081200009999']);
        $this->app->bind(NotificationChannelInterface::class, function () {
            return new class implements NotificationChannelInterface
            {
                private int $calls = 0;

                public function send(User $recipient, string $title, string $message, array $metadata = []): bool
                {
                    $this->calls++;
                    if ($this->calls === 1) {
                        throw new RuntimeException('Simulated gateway outage');
                    }

                    return true;
                }
            };
        });
        $this->app->forgetInstance(\Illuminate\Notifications\ChannelManager::class);
        $this->app->forgetInstance(\Illuminate\Contracts\Notifications\Dispatcher::class);

        $exitCode = $this->artisan('app:send-return-reminders');
        $this->assertSame(0, $exitCode);
        // Booking pertama gagal seluruh kanal sehingga claim dikembalikan ke null untuk retry; booking kedua sukses
        $this->assertNull($booking->fresh()->return_reminder_sent_at);
        $this->assertNotNull($booking2->fresh()->return_reminder_sent_at);
    }

    #[Test]
    public function schema_auto_upgrade_and_seeder_are_idempotent_and_handle_collisions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $countAfterFirstSeed = Vehicle::query()->count();
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(5, Branch::query()->count());
        $this->assertSame(14, $countAfterFirstSeed);
        $this->assertSame($countAfterFirstSeed, Vehicle::query()->count());

        // Jika employee_code SUP-001 sudah dipakai user lain, ensureUpgraded tidak melempar Duplicate Key error
        User::query()->where('email', 'superadmin@nusantaralogistik.co.id')->update([
            'email' => 'custom.super@nusantaralogistik.co.id',
        ]);

        $this->assertTrue(app(SchemaAutoUpgradeService::class)->ensureUpgraded());

        Schema::dropIfExists('vehicle_logs');
        $this->assertFalse(app(SchemaAutoUpgradeService::class)->ensureUpgraded());
    }
}
