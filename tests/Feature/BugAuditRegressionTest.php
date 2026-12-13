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

        Carbon::setTestNow(Carbon::create(2026, 12, 13, 8, 0, 0));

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
            'name' => 'Pengemudi Pool Resmi',
            'email' => 'drv.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'phone' => '081299990001',
            'is_active' => true,
        ]);

        $this->driver = Driver::create([
            'user_id' => $this->driverUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => '3171-B1-990001',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2027-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->car = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 8881 NLG',
            'name' => 'Toyota Avanza Audit',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 20500,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->van = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 9882 NLG',
            'name' => 'Daihatsu Gran Max Audit',
            'type' => Vehicle::TYPE_VAN_LOGISTIK,
            'brand' => 'Daihatsu',
            'year' => 2024,
            'capacity' => 2,
            'current_odometer' => 15000,
            'last_service_odometer' => 10000,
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
    public function approve_booking_blocks_vehicles_in_maintenance_and_inactive_or_expired_drivers(): void
    {
        $this->actingAs($this->employee)->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->van->id,
            'driver_id' => $this->driver->id,
            'driver_name' => 'Nama Palsu Karyawan',
            'purpose' => 'Pengiriman audit',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-14 09:00:00',
            'end_time' => '2026-12-14 13:00:00',
        ])->assertSessionHas('success');

        $booking = Booking::query()->firstOrFail();
        // Pastikan nama driver kanonis dari master driver yang tersimpan, bukan stale input
        $this->assertSame('Pengemudi Pool Resmi', $booking->driver_name);

        // 1. Kendaraan masuk maintenance sebelum approval -> gagal disetujui
        $this->van->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->actingAs($this->admin)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        // Kembalikan kendaraan ke available, lalu SIM driver kedaluwarsa -> gagal disetujui
        $this->van->update(['status' => Vehicle::STATUS_AVAILABLE]);
        $this->driver->update(['license_expiry' => '2026-12-13']);
        $this->actingAs($this->admin)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        // Perpanjang SIM, lalu nonaktifkan user driver -> gagal disetujui
        $this->driver->update(['license_expiry' => '2027-12-31']);
        $this->driverUser->update(['is_active' => false]);
        $this->actingAs($this->admin)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        // Aktifkan kembali -> approval berhasil
        $this->driverUser->update(['is_active' => true]);
        $this->actingAs($this->admin)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHas('success');
        $this->assertSame(Booking::STATUS_APPROVED, $booking->fresh()->status);
    }

    #[Test]
    public function create_booking_excludes_and_rejects_drivers_with_inactive_user_accounts(): void
    {
        $this->driverUser->update(['is_active' => false]);

        $service = app(BookingService::class);
        $available = $service->getAvailableDrivers(
            Carbon::parse('2026-12-14 09:00:00'),
            Carbon::parse('2026-12-14 12:00:00'),
            $this->jktBranch->id
        );
        $this->assertFalse($available->contains('id', $this->driver->id));

        $this->actingAs($this->employee)->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->car->id,
            'driver_id' => $this->driver->id,
            'purpose' => 'Uji driver nonaktif',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-14 09:00:00',
            'end_time' => '2026-12-14 12:00:00',
        ])->assertSessionHasErrors('booking');
    }

    #[Test]
    public function check_out_and_check_in_prevent_odometer_rollback_concurrent_checkout_and_preserve_driver_state(): void
    {
        $booking1 = Booking::create([
            'booking_code' => 'BK-202612-TRIP1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->car->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Trip 1',
            'destination' => 'Tangerang',
            'start_time' => '2026-12-14 08:00:00',
            'end_time' => '2026-12-14 11:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $booking2 = Booking::create([
            'booking_code' => 'BK-202612-TRIP2',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->van->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Trip 2',
            'destination' => 'Depok',
            'start_time' => '2026-12-14 11:00:00',
            'end_time' => '2026-12-14 14:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->actingAs($this->driverUser);

        // Check-out Trip 1 berhasil
        $this->post(route('driver.trips.checkout', $booking1), [
            'start_odometer' => 20500,
        ])->assertSessionHas('success');
        $this->assertSame(Driver::STATUS_ON_DUTY, $this->driver->fresh()->status);

        // Tidak boleh check-out Trip 2 saat driver masih on_duty pada Trip 1
        $this->post(route('driver.trips.checkout', $booking2), [
            'start_odometer' => 15000,
        ])->assertSessionHasErrors('driver');

        // Simulasikan odometer kendaraan tercatat naik menjadi 20800 (mis. dari servis), lalu Trip 1 check-in di 20600
        $this->car->update(['current_odometer' => 20800]);
        $this->post(route('driver.trips.checkin', $booking1), [
            'end_odometer' => 20600,
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'fuel_cost' => 13500.50,
            'toll_cost' => 22500,
            'other_cost' => 0,
        ])->assertSessionHas('success');

        // Odometer kendaraan tidak boleh turun ke 20600 (harus tetap 20800)
        $this->assertSame(20800, $this->car->fresh()->current_odometer);
        $this->assertSame(Driver::STATUS_AVAILABLE, $this->driver->fresh()->status);
    }

    #[Test]
    public function record_maintenance_logs_previous_odometer_as_odometer_start(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.vehicles.maintenance.store', $this->car), [
                'service_date' => '2026-12-13',
                'odometer_at_service' => 22000,
                'description' => 'Servis besar',
                'cost' => 1250000.75,
            ])
            ->assertSessionHas('success');

        $log = VehicleLog::query()
            ->where('vehicle_id', $this->car->id)
            ->where('log_type', 'maintenance')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(20500, $log->odometer_start);
        $this->assertSame(22000, $log->odometer_end);
        $this->assertSame(22000, $this->car->fresh()->current_odometer);
    }

    #[Test]
    public function malformed_query_parameters_never_cause_server_errors(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/dashboard?month=&branch_id[]=bad')->assertOk();
        $this->get('/admin/dashboard?month=2026-13&branch_id=abc')->assertOk();
        $this->get('/admin/reports/export-csv?month=invalid&branch_id[]=1')->assertOk();

        $this->actingAs($this->employee);
        $this->get('/employee/bookings?start_time=not-a-date&end_time=bad')
            ->assertOk()
            ->assertSee('Format tanggal atau jam pencarian tidak valid.');
        $this->get('/employee/bookings?start_time[]=bad&end_time[]=bad')->assertOk();
    }

    #[Test]
    public function form_requests_validate_odometer_and_cost_column_bounds(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 7777 NLG',
            'name' => 'Toyota Innova',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2025,
            'capacity' => 7,
            'current_odometer' => 5000,
            'last_service_odometer' => 9000,
        ])->assertSessionHasErrors('last_service_odometer');

        $this->post(route('admin.vehicles.maintenance.store', $this->car), [
            'service_date' => '2026-12-13',
            'odometer_at_service' => 5000000000,
            'description' => 'Over int limit',
            'cost' => 100000000000,
        ])->assertSessionHasErrors(['odometer_at_service', 'cost']);
    }

    #[Test]
    public function views_encode_xss_payloads_safely_without_inline_onclick_js_interpolation(): void
    {
        $xssPlate = "B 1' ; alert(1); //";
        $xssDest = "Jakarta'); alert('xss'); //";

        $vehicle = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => $xssPlate,
            'name' => 'Unit Uji XSS',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 30000,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        Booking::create([
            'booking_code' => 'BK-202612-XSS01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => 'Karyawan Audit',
            'purpose' => 'Uji keamanan XSS',
            'destination' => $xssDest,
            'start_time' => '2026-12-14 09:00:00',
            'end_time' => '2026-12-14 12:00:00',
            'status' => Booking::STATUS_PENDING,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard', ['month' => '2026-12']));
        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringNotContainsString('onclick="openRejectModal', $html);
        $this->assertStringNotContainsString('onclick="openReturnModal', $html);
        $this->assertStringNotContainsString('onclick="openMaintenanceModal', $html);
        $this->assertStringNotContainsString("alert('xss')", $html);
        $this->assertStringContainsString('data-open-reject', $html);
    }

    #[Test]
    public function schema_auto_upgrade_returns_false_when_core_tables_are_missing_and_seeder_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $vehicleCountFirst = Vehicle::query()->count();
        $userCountFirst = User::query()->count();

        // Menjalankan seeder ulang tidak boleh gagal maupun menggandakan data
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($vehicleCountFirst, Vehicle::query()->count());
        $this->assertSame($userCountFirst, User::query()->count());

        $service = app(SchemaAutoUpgradeService::class);
        $this->assertTrue($service->ensureUpgraded());

        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('vehicle_logs');
        Schema::enableForeignKeyConstraints();

        $this->assertFalse($service->ensureUpgraded());
    }

    #[Test]
    public function unread_badge_counts_all_unread_notifications_when_more_than_ten_exist(): void
    {
        $dummyBooking = Booking::create([
            'booking_code' => 'BK-202612-NOTIF',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->car->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => 'Karyawan Audit',
            'purpose' => 'Uji notifikasi',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-14 09:00:00',
            'end_time' => '2026-12-14 11:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        for ($i = 1; $i <= 12; $i++) {
            $this->employee->notify(new BookingStatusNotification(
                $dummyBooking,
                'submitted',
                "Notif {$i}",
                "Pesan {$i}"
            ));
        }

        // Tandai 2 notifikasi terbaru sebagai dibaca (menyisakan 10 unread)
        $latestTwo = $this->employee->notifications()->latest()->limit(2)->get();
        foreach ($latestTwo as $n) {
            $n->markAsRead();
        }

        $this->actingAs($this->employee)
            ->get(route('employee.bookings.index'))
            ->assertOk()
            ->assertSee('10 belum dibaca');

        $this->post(route('notifications.read-all'))->assertSessionHas('success');
        $this->assertSame(0, $this->employee->fresh()->unreadNotifications()->count());
    }

    #[Test]
    public function return_reminders_isolate_channel_failures_across_bookings(): void
    {
        $emp2 = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-902',
            'name' => 'Karyawan Kedua',
            'email' => 'emp2.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081200009991',
            'is_active' => true,
        ]);
        $this->employee->update(['phone' => '081200009990']);

        $bFail = Booking::create([
            'booking_code' => 'BK-202612-REM1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->car->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employee->name,
            'purpose' => 'Uji gagal notif',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-13 07:00:00',
            'end_time' => '2026-12-13 08:20:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $bOk = Booking::create([
            'booking_code' => 'BK-202612-REM2',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $emp2->id,
            'vehicle_id' => $this->van->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $emp2->name,
            'purpose' => 'Uji sukses notif',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-13 07:00:00',
            'end_time' => '2026-12-13 08:20:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->app->bind(NotificationChannelInterface::class, function () {
            return new class implements NotificationChannelInterface
            {
                public function send(User $recipient, string $title, string $message, array $metadata = []): bool
                {
                    if ($recipient->email === 'emp.audit@nusantaralogistik.co.id') {
                        throw new RuntimeException('Simulasi gateway WhatsApp timeout.');
                    }

                    return true;
                }
            };
        });

        $exitCode = $this->artisan('app:send-return-reminders');
        $this->assertSame(0, $exitCode);

        $this->assertNull($bFail->fresh()->return_reminder_sent_at);
        $this->assertNotNull($bOk->fresh()->return_reminder_sent_at);
    }

    #[Test]
    public function deactivated_user_with_existing_session_is_logged_out_cleanly_on_root_and_login(): void
    {
        $this->actingAs($this->employee);
        $this->employee->update(['is_active' => false]);

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->actingAs($this->employee);
        $this->get(route('login'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test]
    public function authenticated_user_hitting_csrf_mismatch_is_redirected_to_portal_with_session_error(): void
    {
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_test-auth-csrf-expired', function (): void {
            throw new \Illuminate\Session\TokenMismatchException('CSRF token mismatch.');
        });

        $this->actingAs($this->employee)
            ->post('/_test-auth-csrf-expired')
            ->assertRedirect(route('employee.bookings.index'))
            ->assertSessionHasErrors('session');
    }
}
