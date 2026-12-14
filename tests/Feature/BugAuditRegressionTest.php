<?php

namespace Tests\Feature;

use App\Contracts\NotificationChannelInterface;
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
    private User $adminJkt;
    private User $kadivOps;
    private User $employeeJkt;
    private User $driverUser;
    private Driver $driver;
    private Vehicle $carJkt;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 8, 0, 0));

        (new BranchSeeder())->run();

        $this->jktBranch = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->opsDivision = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);

        $this->adminJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-001',
            'name' => 'Admin Jakarta',
            'email' => 'admin.jkt@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->kadivOps = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'HD-001',
            'name' => 'Kadiv OPS',
            'email' => 'kadiv.ops@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'is_active' => true,
        ]);

        $this->employeeJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-001',
            'name' => 'Rina Wijaya',
            'email' => 'rina@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-001',
            'name' => 'Slamet Riyadi',
            'email' => 'driver@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'phone' => '081210000031',
            'is_active' => true,
        ]);

        $this->driver = Driver::create([
            'user_id' => $this->driverUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => '3171-B1-202901',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->carJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 1021 NLG',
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
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function approve_booking_rejects_unavailable_vehicle_and_inactive_or_expired_driver(): void
    {
        $this->actingAs($this->employeeJkt)->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driver->id,
            'driver_name' => 'Stale Self Name',
            'purpose' => 'Audit cabang',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-12 09:00:00',
            'end_time' => '2026-12-12 12:00:00',
        ])->assertSessionHas('success');

        $booking = Booking::query()->firstOrFail();

        // Pastikan driver_name disinkronkan ke nama pengemudi pool resmi
        $this->assertSame('Slamet Riyadi', $booking->driver_name);

        // Jika kendaraan masuk maintenance sebelum disetujui -> harus ditolak
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        // Kembalikan kendaraan available, tetapi nonaktifkan pengemudi -> harus ditolak
        $this->carJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');

        // Aktifkan pengemudi, tetapi SIM kedaluwarsa sebelum jadwal selesai -> harus ditolak
        $this->driver->update([
            'status' => Driver::STATUS_AVAILABLE,
            'license_expiry' => '2026-12-11',
        ]);
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');
    }

    #[Test]
    public function driver_checkout_blocks_inactive_or_already_on_duty_driver_and_unavailable_vehicle(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-CHK01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Pengiriman dokumen',
            'destination' => 'Cikarang',
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 11:00:00',
            'status' => Booking::STATUS_APPROVED,
            'approved_by' => $this->adminJkt->id,
            'approved_at' => Carbon::now(),
        ]);

        $this->actingAs($this->driverUser);

        // Driver nonaktif ditolak check-out
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $this->post(route('driver.trips.checkout', $booking), ['start_odometer' => 10000])
            ->assertSessionHasErrors('driver');

        // Driver masih on_duty pada perjalanan lain ditolak check-out
        $this->driver->update(['status' => Driver::STATUS_ON_DUTY]);
        $this->post(route('driver.trips.checkout', $booking), ['start_odometer' => 10000])
            ->assertSessionHasErrors('driver');

        // Kendaraan maintenance ditolak check-out
        $this->driver->update(['status' => Driver::STATUS_AVAILABLE]);
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->post(route('driver.trips.checkout', $booking), ['start_odometer' => 10000])
            ->assertSessionHasErrors('driver');
    }

    #[Test]
    public function maintenance_log_preserves_previous_odometer_start_and_return_does_not_regress_odometer(): void
    {
        $service = app(BookingService::class);

        $service->recordMaintenance($this->carJkt, $this->adminJkt, [
            'service_date' => '2026-12-10',
            'odometer_at_service' => 10250,
            'description' => 'Ganti oli & pengecekan rem',
            'cost' => 500000,
            'restore_available' => true,
        ]);

        $maintLog = VehicleLog::query()->where('log_type', 'maintenance')->latest('id')->firstOrFail();
        $this->assertSame(10000, $maintLog->odometer_start);
        $this->assertSame(10250, $maintLog->odometer_end);

        $booking = Booking::create([
            'booking_code' => 'BK-202612-ODO01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji odometer',
            'destination' => 'Bogor',
            'start_time' => '2026-12-10 09:00:00',
            'end_time' => '2026-12-10 12:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        VehicleLog::create([
            'vehicle_id' => $this->carJkt->id,
            'booking_id' => $booking->id,
            'recorded_by' => $this->driverUser->id,
            'log_type' => 'checked_out',
            'odometer_start' => 10100,
            'logged_at' => Carbon::now(),
        ]);

        // Odometer kendaraan saat ini 10250; check-in 10200 (>= checkout 10100) tidak boleh memundurkan odometer kendaraan
        $service->checkInTrip($booking, $this->driverUser, [
            'end_odometer' => 10200,
            'fuel_level' => 'full',
            'condition_status' => 'good',
        ]);

        $this->assertSame(10250, $this->carJkt->fresh()->current_odometer);
    }

    #[Test]
    public function malformed_query_parameters_never_cause_500_on_admin_export_or_employee_search(): void
    {
        $this->actingAs($this->adminJkt);

        $this->get('/admin/dashboard?month=invalid&branch_id=abc')->assertOk();
        $this->get('/admin/dashboard?month=&branch_id=0')->assertOk();
        $this->get('/admin/dashboard?month=2026-13')->assertOk();

        $csvRes = $this->get('/admin/reports/export-csv?month=not-a-month');
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));

        $this->actingAs($this->employeeJkt);
        $empRes = $this->get('/employee/bookings?start_time=not-a-date&end_time=bad-date');
        $empRes->assertOk();
        $this->assertNotNull($empRes->viewData('availabilityError'));
    }

    #[Test]
    public function blades_escape_xss_payloads_in_data_attributes_and_render_driver_statuses_cleanly(): void
    {
        $xssVehicle = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => "B');alert(1);//",
            'name' => 'Unit Uji XSS',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 5,
            'current_odometer' => 5000,
            'last_service_odometer' => 0,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        Booking::create([
            'booking_code' => 'BK-202612-XSS01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $xssVehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Dinas luar kota',
            'destination' => "Cikarang');alert('xss');//",
            'start_time' => '2026-12-11 08:00:00',
            'end_time' => '2026-12-12 17:00:00',
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        Booking::create([
            'booking_code' => 'BK-202612-XSS02',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $xssVehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Dinas ditolak',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-13 09:00:00',
            'end_time' => '2026-12-13 12:00:00',
            'status' => Booking::STATUS_REJECTED,
            'rejection_reason' => 'Jadwal dibatalkan',
        ]);

        Booking::create([
            'booking_code' => 'BK-202612-ACT01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $xssVehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Dinas 2 hari',
            'destination' => 'Bandung',
            'start_time' => '2026-12-14 08:00:00',
            'end_time' => '2026-12-15 17:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        // Division Head view tidak boleh mengandung interpolasi string JS inline pada onclick
        $headHtml = $this->actingAs($this->kadivOps)
            ->get(route('division-head.approvals.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString("openHeadRejectModal('", $headHtml);
        $this->assertStringContainsString('onclick="openHeadRejectModal(this)"', $headHtml);

        // Admin dashboard tidak boleh mengandung interpolasi string JS inline
        $adminHtml = $this->actingAs($this->adminJkt)
            ->get(route('admin.dashboard', ['month' => '2026-12']))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString("openReturnModal('", $adminHtml);
        $this->assertStringNotContainsString("openMaintenanceModal('", $adminHtml);
        $this->assertStringNotContainsString("openRejectModal('", $adminHtml);

        // Driver portal menampilkan status terjemahan bersih, tanggal lintas hari lengkap, dan tanpa label "Menunggu Approval" untuk booking ditolak
        $driverHtml = $this->actingAs($this->driverUser)
            ->get(route('driver.trips.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString("openCheckOutModal('", $driverHtml);
        $this->assertStringContainsString('14 Dec, 08:00 – 15 Dec, 17:00', $driverHtml);
        $this->assertStringContainsString('Ditolak', $driverHtml);
        $this->assertStringContainsString('Menunggu Kadiv', $driverHtml);
    }

    #[Test]
    public function inactive_authenticated_user_is_logged_out_at_root_and_login_without_403_loop(): void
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
    public function unread_notification_badge_counts_accurately_beyond_ten_and_reminder_command_handles_failures(): void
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
            'start_time' => '2026-12-10 08:30:00',
            'end_time' => '2026-12-10 08:20:00', // overridden below
            'status' => Booking::STATUS_APPROVED,
        ]);
        $booking->update(['end_time' => '2026-12-10 08:20:00']);

        // Buat 12 notifikasi dan tandai notifikasi terbaru (ke-12) sebagai dibaca -> tersisa 11 unread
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

        // Mark all read menandai seluruh 11 notifikasi menjadi 0 unread
        $this->post(route('notifications.read-all'))->assertSessionHas('success');
        $this->assertSame(0, $this->employeeJkt->fresh()->unreadNotifications()->count());

        // Simulasikan kegagalan channel pada return reminder command untuk booking pertama, booking kedua tetap diproses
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

        $exitCode = $this->artisan('app:send-return-reminders');
        $this->assertSame(0, $exitCode);
        $this->assertNotNull($booking2->fresh()->return_reminder_sent_at);
    }

    #[Test]
    public function schema_auto_upgrade_returns_false_when_core_tables_missing_and_form_requests_bound_numeric_limits(): void
    {
        $this->actingAs($this->adminJkt);

        $this->post(route('admin.vehicles.store'), [
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 9999 MAX',
            'name' => 'Test Overflow',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2025,
            'capacity' => 5,
            'current_odometer' => 99999999999,
        ])->assertSessionHasErrors('current_odometer');

        $this->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
            'service_date' => '2026-12-10',
            'odometer_at_service' => 11000,
            'description' => 'Over cost',
            'cost' => 999999999999,
        ])->assertSessionHasErrors('cost');

        // Form employee availability search menyertakan data-self-name dan data-license-type untuk sinkronisasi UI
        $empHtml = $this->actingAs($this->employeeJkt)
            ->get(route('employee.bookings.index', [
                'start_time' => '2026-12-11 09:00',
                'end_time' => '2026-12-11 12:00',
            ]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-self-name="Rina Wijaya"', $empHtml);
        $this->assertStringContainsString('data-license-type="SIM_B1"', $empHtml);

        $this->assertTrue(app(SchemaAutoUpgradeService::class)->ensureUpgraded());

        Schema::dropIfExists('vehicle_logs');
        $this->assertFalse(app(SchemaAutoUpgradeService::class)->ensureUpgraded());
    }
}
