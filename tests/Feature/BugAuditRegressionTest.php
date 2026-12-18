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
use App\Services\BookingService;
use App\Services\ReportingService;
use App\Services\SchemaAutoUpgradeService;
use Carbon\Carbon;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BugAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $jkt;
    private Branch $bdg;
    private Division $ops;
    private User $superAdmin;
    private User $adminJkt;
    private User $kadivOps;
    private User $employee;
    private User $driverUserB1;
    private User $driverUserA;
    private Driver $driverB1;
    private Driver $driverA;
    private Vehicle $carJkt;
    private Vehicle $vanJkt;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 18, 9, 0, 0, 'Asia/Jakarta'));

        (new BranchSeeder())->run();
        $this->jkt = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->bdg = Branch::query()->where('code', 'BDG')->firstOrFail();
        $this->ops = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);

        $this->superAdmin = User::create([
            'branch_id' => $this->jkt->id,
            'division_id' => $this->ops->id,
            'employee_code' => 'SUP-900',
            'name' => 'Super Admin Test',
            'email' => 'super.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->adminJkt = User::create([
            'branch_id' => $this->jkt->id,
            'division_id' => $this->ops->id,
            'employee_code' => 'ADM-901',
            'name' => 'Admin JKT Test',
            'email' => 'admin.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->kadivOps = User::create([
            'branch_id' => $this->jkt->id,
            'division_id' => $this->ops->id,
            'employee_code' => 'HD-901',
            'name' => 'Kadiv OPS Test',
            'email' => 'kadiv.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'is_active' => true,
        ]);

        $this->employee = User::create([
            'branch_id' => $this->jkt->id,
            'division_id' => $this->ops->id,
            'employee_code' => 'EMP-901',
            'name' => 'Karyawan Test',
            'email' => 'emp.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverUserB1 = User::create([
            'branch_id' => $this->jkt->id,
            'division_id' => $this->ops->id,
            'employee_code' => 'DRV-901',
            'name' => 'Driver B1 Resmi',
            'email' => 'drv.b1.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driverUserA = User::create([
            'branch_id' => $this->jkt->id,
            'division_id' => $this->ops->id,
            'employee_code' => 'DRV-902',
            'name' => 'Driver A Resmi',
            'email' => 'drv.a.audit@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driverB1 = Driver::create([
            'user_id' => $this->driverUserB1->id,
            'branch_id' => $this->jkt->id,
            'license_number' => 'AUDIT-B1-001',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2029-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->driverA = Driver::create([
            'user_id' => $this->driverUserA->id,
            'branch_id' => $this->jkt->id,
            'license_number' => 'AUDIT-A-002',
            'license_type' => Driver::LICENSE_SIM_A,
            'license_expiry' => '2029-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->carJkt = Vehicle::create([
            'branch_id' => $this->jkt->id,
            'plate_number' => 'B 7001 NLG',
            'name' => 'Toyota Avanza Audit',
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
            'branch_id' => $this->jkt->id,
            'plate_number' => 'B 9001 NLG',
            'name' => 'Daihatsu Gran Max Audit',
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
    public function inactive_authenticated_users_are_logged_out_cleanly_without_redirect_loop_or_403_trap(): void
    {
        $this->employee->update(['is_active' => false]);

        $this->actingAs($this->employee)
            ->get('/')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->employee)
            ->get(route('login'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->employee)
            ->get(route('employee.bookings.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->employee)
            ->post(route('notifications.read-all'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    #[Test]
    public function login_normalizes_uppercase_email_on_case_sensitive_database(): void
    {
        $this->post(route('login.attempt'), [
            'email' => 'EMP.AUDIT@NusantaraLogistik.co.id',
            'password' => 'password123',
        ])->assertRedirect(route('employee.bookings.index'));

        $this->assertAuthenticatedAs($this->employee);
    }

    #[Test]
    public function database_seeder_and_schema_auto_upgrade_are_idempotent_and_collision_safe(): void
    {
        $this->seed(DatabaseSeeder::class);
        $userCountAfterFirst = User::query()->count();
        $vehicleCountAfterFirst = Vehicle::query()->count();
        $bookingCountAfterFirst = Booking::query()->count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($userCountAfterFirst, User::query()->count());
        $this->assertSame($vehicleCountAfterFirst, Vehicle::query()->count());
        $this->assertSame($bookingCountAfterFirst, Booking::query()->count());

        // Simulasikan employee_code SUP-001 sudah dipakai user lain & driver tanpa branch_id
        User::query()->where('employee_code', 'SUP-001')->delete();
        User::create([
            'branch_id' => $this->bdg->id,
            'division_id' => $this->ops->id,
            'employee_code' => 'SUP-001',
            'name' => 'Existing Collision User',
            'email' => 'collision@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverB1->update(['branch_id' => null]);

        $upgrader = app(SchemaAutoUpgradeService::class);
        $this->assertTrue($upgrader->ensureUpgraded());
        $this->assertSame($this->jkt->id, $this->driverB1->fresh()->branch_id);

        // Jika tabel inti v1 tidak ada, ensureUpgraded harus mengembalikan false agar tidak prematurely markReady
        Schema::dropIfExists('vehicle_logs');
        $this->assertFalse($upgrader->ensureUpgraded());
    }

    #[Test]
    public function schedule_window_enforces_second_level_operational_boundaries(): void
    {
        $service = app(BookingService::class);
        $now = Carbon::create(2026, 12, 18, 8, 0, 0, 'Asia/Jakarta');

        // 07:00:00 - 20:00:00 diizinkan
        $service->validateScheduleWindow(
            Carbon::create(2026, 12, 19, 7, 0, 0, 'Asia/Jakarta'),
            Carbon::create(2026, 12, 19, 20, 0, 0, 'Asia/Jakarta'),
            $now
        );

        foreach ([
            ['2026-12-19 06:59:59', '2026-12-19 10:00:00'],
            ['2026-12-19 09:00:00', '2026-12-19 20:00:01'],
            ['2026-12-19 09:00:00', '2026-12-19 20:00:59'],
        ] as [$start, $end]) {
            try {
                $service->validateScheduleWindow(
                    Carbon::parse($start, 'Asia/Jakarta'),
                    Carbon::parse($end, 'Asia/Jakarta'),
                    $now
                );
                $this->fail("Seharusnya menolak rentang {$start} - {$end}.");
            } catch (BookingDomainException $e) {
                $this->assertStringContainsString('jam operasional', $e->getMessage());
            }
        }
    }

    #[Test]
    public function booking_service_enforces_active_users_canonical_driver_name_and_whitespace_trimming(): void
    {
        $service = app(BookingService::class);

        $this->driverUserA->update(['is_active' => false]);
        $availableDrivers = $service->getAvailableDrivers(
            Carbon::parse('2026-12-20 09:00:00', 'Asia/Jakarta'),
            Carbon::parse('2026-12-20 12:00:00', 'Asia/Jakarta'),
            $this->jkt->id
        );
        $this->assertFalse($availableDrivers->contains('id', $this->driverA->id));
        $this->assertTrue($availableDrivers->contains('id', $this->driverB1->id));

        // Driver pool yang dipilih harus selalu menyimpan nama kanonis user driver
        $booking = $service->createBooking($this->employee, [
            'vehicle_id' => $this->vanJkt->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => 'Nama Palsu',
            'purpose' => '  Antar dokumen penting  ',
            'destination' => '  Bekasi Hub  ',
            'start_time' => '2026-12-20 09:00:00',
            'end_time' => '2026-12-20 12:00:00',
        ]);
        $this->assertSame('Driver B1 Resmi', $booking->driver_name);
        $this->assertSame('Antar dokumen penting', $booking->purpose);
        $this->assertSame('Bekasi Hub', $booking->destination);

        // Purpose whitespace-only ditolak
        $this->expectException(BookingDomainException::class);
        $service->createBooking($this->employee, [
            'vehicle_id' => $this->carJkt->id,
            'driver_name' => 'Karyawan Test',
            'purpose' => '   ',
            'destination' => 'Jakarta Pusat',
            'start_time' => '2026-12-20 13:00:00',
            'end_time' => '2026-12-20 15:00:00',
        ]);
    }

    #[Test]
    public function approve_and_checkout_block_unavailable_vehicles_inactive_or_expired_drivers_and_active_trip_overlap(): void
    {
        $service = app(BookingService::class);

        $booking = $service->createBooking($this->employee, [
            'vehicle_id' => $this->vanJkt->id,
            'driver_id' => $this->driverB1->id,
            'purpose' => 'Distribusi barang',
            'destination' => 'Tangerang',
            'start_time' => '2026-12-20 09:00:00',
            'end_time' => '2026-12-20 12:00:00',
        ]);

        // Kendaraan masuk maintenance sebelum approve -> approve ditolak
        $this->vanJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        try {
            $service->approveBooking($booking, $this->adminJkt);
            $this->fail('Seharusnya menolak approve saat kendaraan maintenance.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('tersedia', $e->getMessage());
        }
        $this->vanJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);

        // SIM kedaluwarsa sebelum approve -> approve ditolak
        $this->driverB1->update(['license_expiry' => '2026-12-19']);
        try {
            $service->approveBooking($booking, $this->adminJkt);
            $this->fail('Seharusnya menolak approve saat SIM kedaluwarsa.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('SIM', $e->getMessage());
        }
        $this->driverB1->update(['license_expiry' => '2029-12-31']);

        $service->approveBooking($booking, $this->adminJkt);

        // Check-out trip pertama
        $service->checkOutTrip($booking, $this->driverUserB1, ['start_odometer' => 20000]);

        // Buat trip kedua untuk driver yang sama di jam berbeda -> coba check-out sebelum trip pertama check-in -> ditolak
        $secondBooking = $service->createBooking($this->employee, [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driverB1->id,
            'purpose' => 'Kunjungan lanjutan',
            'destination' => 'Depok',
            'start_time' => '2026-12-20 13:00:00',
            'end_time' => '2026-12-20 16:00:00',
        ]);
        $service->approveBooking($secondBooking, $this->adminJkt);

        try {
            $service->checkOutTrip($secondBooking, $this->driverUserB1, ['start_odometer' => 15000]);
            $this->fail('Seharusnya menolak check-out saat driver masih punya perjalanan aktif.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('perjalanan aktif', $e->getMessage());
        }

        // Odometer kendaraan naik karena servis sebelum check-in -> check-in tidak boleh meregresikan odometer
        $this->vanJkt->update(['current_odometer' => 20500]);
        $this->driverB1->update(['status' => Driver::STATUS_INACTIVE]);
        $service->checkInTrip($booking, $this->driverUserB1, [
            'end_odometer' => 20120,
            'fuel_level' => 'half',
            'condition_status' => 'good',
            'fuel_cost' => 100000,
        ]);

        $this->assertSame(20500, $this->vanJkt->fresh()->current_odometer);
        $this->assertSame(Driver::STATUS_INACTIVE, $this->driverB1->fresh()->status);
    }

    #[Test]
    public function record_maintenance_logs_previous_odometer_and_preserves_inactive_vehicle_status(): void
    {
        $service = app(BookingService::class);
        $this->carJkt->update(['status' => Vehicle::STATUS_INACTIVE, 'current_odometer' => 15000]);

        $service->recordMaintenance($this->carJkt, $this->adminJkt, [
            'service_date' => '2026-12-18',
            'odometer_at_service' => 16200,
            'description' => 'Overhaul terakhir sebelum lelang',
            'cost' => 1500000,
            'restore_available' => 1,
        ]);

        $log = VehicleLog::query()
            ->where('vehicle_id', $this->carJkt->id)
            ->where('log_type', 'maintenance')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(15000, $log->odometer_start);
        $this->assertSame(16200, $log->odometer_end);
        $this->assertSame(Vehicle::STATUS_INACTIVE, $this->carJkt->fresh()->status);
    }

    #[Test]
    public function csv_sanitizer_neutralizes_leading_newline_and_whitespace_prefixed_formulas(): void
    {
        $reporting = new ReportingService();

        $this->assertSame("'\n=SUM(A1:A2)", $reporting->sanitizeCsvCell("\n=SUM(A1:A2)"));
        $this->assertSame("'  =CMD()", $reporting->sanitizeCsvCell('  =CMD()'));
        $this->assertSame("' \t+1+2", $reporting->sanitizeCsvCell(" \t+1+2"));
        $this->assertSame("'@HYPERLINK()", $reporting->sanitizeCsvCell('@HYPERLINK()'));
        $this->assertSame('Jakarta Selatan', $reporting->sanitizeCsvCell('Jakarta Selatan'));
    }

    #[Test]
    public function controllers_handle_malformed_query_params_and_preserve_tab_state_and_utf8_csv(): void
    {
        $this->actingAs($this->superAdmin);

        $this->get('/admin/dashboard?month[]=bad&branch_id[]=1')->assertOk();
        $this->get('/admin/dashboard?month=2026-13&branch_id=abc')->assertOk();

        $csvRes = $this->get('/admin/reports/export-csv?month=2026-13&branch_id=-5');
        $csvRes->assertOk();
        $this->assertStringContainsString('charset=UTF-8', (string) $csvRes->headers->get('Content-Type'));

        $this->actingAs($this->employee)
            ->get('/employee/bookings?start_time[]=bad&end_time=not-a-date')
            ->assertOk()
            ->assertSee('Format tanggal dan jam tidak valid');

        // StoreVehicleRequest menolak last_service_odometer > current_odometer & overflow odometer
        $this->actingAs($this->adminJkt)
            ->post(route('admin.vehicles.store'), [
                '_active_tab' => 'vehicles',
                'plate_number' => 'B 7777 NLG',
                'name' => 'Unit Uji',
                'type' => 'mobil_dinas',
                'brand' => 'Toyota',
                'year' => 2025,
                'capacity' => 7,
                'current_odometer' => 5000,
                'last_service_odometer' => 10000,
            ])
            ->assertSessionHasErrors('last_service_odometer');

        // VehicleController status update mempertahankan session active_tab
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.vehicles.status', $this->carJkt), [
                '_active_tab' => 'vehicles',
                'status' => Vehicle::STATUS_MAINTENANCE,
            ])
            ->assertSessionHas('active_tab', 'vehicles')
            ->assertSessionHas('success');
    }

    #[Test]
    public function blade_views_escape_xss_payloads_show_accurate_driver_labels_and_accurate_unread_count(): void
    {
        $payload = "SCBD');alert(1);//";

        $headBooking = Booking::create([
            'booking_code' => 'BK-202612-XSS01',
            'branch_id' => $this->jkt->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->ops->id,
            'driver_name' => 'Karyawan Test',
            'purpose' => 'Uji XSS',
            'destination' => $payload,
            'start_time' => '2026-12-21 08:00:00',
            'end_time' => '2026-12-22 17:00:00',
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        $adminBooking = Booking::create([
            'booking_code' => 'BK-202612-XSS02',
            'branch_id' => $this->jkt->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->ops->id,
            'driver_id' => $this->driverB1->id,
            'driver_name' => $this->driverUserB1->name,
            'purpose' => 'Uji Status Driver',
            'destination' => $payload,
            'start_time' => '2026-12-23 09:00:00',
            'end_time' => '2026-12-24 12:00:00',
            'status' => Booking::STATUS_REJECTED,
        ]);

        // Tambah 11 notifikasi: 10 terbaru (1 read + 9 unread) + 1 lama (unread) -> total unread = 10 -> badge "9+"
        for ($i = 0; $i < 11; $i++) {
            DatabaseNotification::create([
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\BookingStatusNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->adminJkt->id,
                'data' => ['title' => "Notif {$i}", 'message' => 'Pesan uji'],
                'read_at' => $i === 10 ? Carbon::now() : null,
                'created_at' => Carbon::now()->addSeconds($i),
                'updated_at' => Carbon::now()->addSeconds($i),
            ]);
        }

        $kadivHtml = $this->actingAs($this->kadivOps)
            ->get(route('division-head.approvals.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('onclick=', $kadivHtml);
        $this->assertStringContainsString('data-destination="SCBD&#039;);alert(1);//"', $kadivHtml);

        $adminHtml = $this->actingAs($this->adminJkt)
            ->get(route('admin.dashboard', ['month' => '2026-12']))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('onclick=', $adminHtml);
        $this->assertStringContainsString('10 belum dibaca', $adminHtml);
        $this->assertStringContainsString('9+', $adminHtml);

        $driverHtml = $this->actingAs($this->driverUserB1)
            ->get(route('driver.trips.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Ditolak', $driverHtml);
        $this->assertStringNotContainsString('Menunggu Approval', $driverHtml);

        // Bulk markAllRead hanya mengeksekusi 1 UPDATE query
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->adminJkt)->post(route('notifications.read-all'))->assertRedirect();
        $updateQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q): bool => str_starts_with(strtolower(ltrim($q['query'])), 'update'));
        $this->assertCount(1, $updateQueries);
        DB::disableQueryLog();

        unset($headBooking, $adminBooking);
    }

    #[Test]
    public function reminder_command_skips_non_approved_and_rolls_back_claim_on_delivery_failure(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-REM01',
            'branch_id' => $this->jkt->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->ops->id,
            'driver_name' => 'Karyawan Test',
            'purpose' => 'Uji reminder',
            'destination' => 'Senayan',
            'start_time' => '2026-12-18 07:00:00',
            'end_time' => '2026-12-18 09:20:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        // Paksa notifikasi database gagal dengan menghapus tabel notifications sementara
        Schema::dropIfExists('notifications');

        $this->assertSame(0, $this->artisan('app:send-return-reminders'));

        // Klaim harus di-rollback karena pengiriman gagal (QueryException tabel notifications)
        $this->assertNull($booking->fresh()->return_reminder_sent_at);

        // Pastikan pula form request biaya dan odometer menolak angka overflow
        $this->actingAs($this->adminJkt)
            ->post(route('admin.bookings.return', $booking), [
                'end_odometer' => 4294967296,
                'fuel_level' => 'full',
                'condition_status' => 'good',
                'fuel_cost' => 10000000000.00,
            ])
            ->assertSessionHasErrors(['end_odometer', 'fuel_cost']);
    }
}
