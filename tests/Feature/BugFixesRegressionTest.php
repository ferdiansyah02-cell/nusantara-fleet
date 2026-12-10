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
use App\Notifications\BookingStatusNotification;
use App\Services\BookingService;
use App\Services\SchemaAutoUpgradeService;
use Carbon\Carbon;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class BugFixesRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $jktBranch;
    private Division $opsDivision;
    private User $superAdmin;
    private User $adminJkt;
    private User $kadivOps;
    private User $employee;
    private User $driverUser;
    private Driver $driver;
    private Vehicle $carJkt;
    private Vehicle $vanJkt;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 10, 8, 0, 0));

        (new BranchSeeder())->run();
        $this->jktBranch = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->opsDivision = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);

        $this->superAdmin = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'SUP-900',
            'name' => 'Super Admin',
            'email' => 'super.bug@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'phone' => '081290000001',
            'is_active' => true,
        ]);

        $this->adminJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-900',
            'name' => 'Admin Jakarta',
            'email' => 'admin.bug@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'phone' => '081290000002',
            'is_active' => true,
        ]);

        $this->kadivOps = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'HD-900',
            'name' => 'Kadiv OPS',
            'email' => 'kadiv.bug@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'phone' => '081290000003',
            'is_active' => true,
        ]);

        $this->employee = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-900',
            'name' => 'Karyawan Uji',
            'email' => 'emp.bug@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081290000004',
            'is_active' => true,
        ]);

        $this->driverUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-900',
            'name' => 'Slamet Pengemudi',
            'email' => 'drv.bug@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'phone' => '081290000005',
            'is_active' => true,
        ]);

        $this->driver = Driver::create([
            'user_id' => $this->driverUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => '3171-B1-999001',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->carJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 7001 NLG',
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
            'plate_number' => 'B 9001 NLG',
            'name' => 'Daihatsu Gran Max',
            'type' => Vehicle::TYPE_VAN_LOGISTIK,
            'brand' => 'Daihatsu',
            'year' => 2024,
            'capacity' => 2,
            'current_odometer' => 22000,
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
    public function schema_auto_upgrade_returns_false_when_core_v1_tables_missing_and_seeder_handles_existing_divisions(): void
    {
        // Kosongkan data anak lalu uji DatabaseSeeder ketika tabel divisions sudah terisi
        \App\Models\VehicleLog::query()->delete();
        \App\Models\Booking::query()->delete();
        \App\Models\Driver::query()->delete();
        Vehicle::query()->delete();
        User::query()->delete();

        $this->seed(DatabaseSeeder::class);
        $this->assertSame(4, Division::query()->count());
        $this->assertTrue(app(SchemaAutoUpgradeService::class)->ensureUpgraded());

        // Bila core table belum lengkap (mis. tabel vehicles belum ada), ensureUpgraded() harus mengembalikan false
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('vehicle_logs');
        Schema::dropIfExists('maintenance_records');
        Schema::dropIfExists('booking_approvals');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('vehicles');
        Schema::enableForeignKeyConstraints();

        $this->assertFalse(app(SchemaAutoUpgradeService::class)->ensureUpgraded());
    }

    #[Test]
    public function admin_dashboard_and_csv_export_handle_malformed_query_parameters_without_crashing(): void
    {
        $this->actingAs($this->superAdmin);

        foreach ([
            ['month' => ''],
            ['month' => 'invalid-month'],
            ['month' => '2026-13'],
            ['month' => ['2026-12']],
            ['branch_id' => '0'],
            ['branch_id' => '-3'],
            ['branch_id' => 'abc'],
            ['branch_id' => ['1']],
            ['month' => '', 'branch_id' => 'abc', 'tab' => 'reports'],
        ] as $params) {
            $res = $this->get(route('admin.dashboard', $params));
            $res->assertOk();

            $csv = $this->get(route('admin.reports.export', $params));
            $csv->assertOk();
            $this->assertStringContainsString('LAPORAN PEMAKAIAN', $csv->streamedContent());
        }

        // Pastikan parameter ?tab= tidak terbawa ke link pagination
        for ($i = 1; $i <= 22; $i++) {
            Booking::create([
                'booking_code' => sprintf('BK-202612-%04d', $i),
                'branch_id' => $this->jktBranch->id,
                'user_id' => $this->employee->id,
                'vehicle_id' => $this->carJkt->id,
                'division_id' => $this->opsDivision->id,
                'driver_name' => $this->employee->name,
                'purpose' => 'Uji pagination '.$i,
                'destination' => 'Jakarta',
                'start_time' => Carbon::create(2026, 12, 11, 8, 0, 0)->addHours($i),
                'end_time' => Carbon::create(2026, 12, 11, 9, 0, 0)->addHours($i),
                'status' => Booking::STATUS_CANCELLED,
            ]);
        }

        $pageRes = $this->get(route('admin.dashboard', ['tab' => 'bookings', 'month' => '2026-12']));
        $pageRes->assertOk();
        $page2Url = $pageRes->viewData('bookings')->url(2);
        $this->assertStringNotContainsString('tab=', $page2Url);
    }

    #[Test]
    public function employee_portal_handles_invalid_and_space_separated_query_dates_safely(): void
    {
        $this->actingAs($this->employee);

        $invalidRes = $this->get(route('employee.bookings.index', [
            'start_time' => 'not-a-date',
            'end_time' => 'also-invalid',
        ]));
        $invalidRes->assertOk();
        $this->assertNotEmpty($invalidRes->viewData('availabilityError'));

        $arrayRes = $this->get('/employee/bookings?start_time[]=2026-12-11&end_time[]=2026-12-11');
        $arrayRes->assertOk();

        $spaceRes = $this->get(route('employee.bookings.index', [
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 12:00:00',
        ]));
        $spaceRes->assertOk();
        $this->assertSame('2026-12-11T09:00', $spaceRes->viewData('startTime'));
        $this->assertSame('2026-12-11T12:00', $spaceRes->viewData('endTime'));
        $spaceRes->assertSee('value="2026-12-11T09:00"', false);
    }

    #[Test]
    public function booking_service_enforces_vehicle_and_driver_readiness_on_creation_approval_and_checkout(): void
    {
        /** @var BookingService $service */
        $service = app(BookingService::class);

        // 1. Ketika akun user pengemudi dinonaktifkan, pengemudi hilang dari daftar & ditolak di createBooking
        $this->driverUser->update(['is_active' => false]);
        $availableDrivers = $service->getAvailableDrivers(
            Carbon::parse('2026-12-12 09:00:00'),
            Carbon::parse('2026-12-12 12:00:00'),
            $this->jktBranch->id
        );
        $this->assertFalse($availableDrivers->contains('id', $this->driver->id));

        try {
            $service->createBooking($this->employee, [
                'vehicle_id' => $this->carJkt->id,
                'driver_id' => $this->driver->id,
                'purpose' => 'Uji driver nonaktif',
                'destination' => 'Bekasi',
                'start_time' => '2026-12-12 09:00:00',
                'end_time' => '2026-12-12 12:00:00',
            ]);
            $this->fail('Seharusnya menolak pengemudi dengan user is_active=false.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('tidak aktif', $e->getMessage());
        }

        // Aktifkan kembali -> createBooking dengan driver_id harus memakai nama kanonik driver
        $this->driverUser->update(['is_active' => true]);
        $booking = $service->createBooking($this->employee, [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driver->id,
            'driver_name' => 'Nama Palsu Dari Form',
            'purpose' => 'Kunjungan klien',
            'destination' => 'Cikarang',
            'start_time' => '2026-12-12 09:00:00',
            'end_time' => '2026-12-12 12:00:00',
        ]);
        $this->assertSame('Slamet Pengemudi', $booking->driver_name);

        // 2. Bila kendaraan masuk maintenance setelah diajukan, approveBooking wajib menolak
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        try {
            $service->approveBooking($booking, $this->adminJkt);
            $this->fail('Seharusnya menolak approval jika kendaraan sedang maintenance.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('perawatan', $e->getMessage());
        }
        $this->carJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);

        // 3. Bila SIM pengemudi kedaluwarsa sebelum jadwal berakhir, approveBooking wajib menolak
        $this->driver->update(['license_expiry' => '2026-12-11']);
        try {
            $service->approveBooking($booking, $this->adminJkt);
            $this->fail('Seharusnya menolak approval jika SIM pengemudi sudah kedaluwarsa.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('SIM', $e->getMessage());
        }
        $this->driver->update(['license_expiry' => '2028-12-31']);

        // 4. Approve sukses -> lalu kendaraan masuk maintenance -> checkOutTrip wajib ditolak
        $service->approveBooking($booking, $this->adminJkt);
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        try {
            $service->checkOutTrip($booking, $this->driverUser, ['start_odometer' => 15000]);
            $this->fail('Seharusnya menolak check-out saat kendaraan berstatus maintenance.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('perawatan', $e->getMessage());
        }

        // 5. Check-out saat available, lalu driver dinonaktifkan -> checkInTrip tidak mengaktifkan kembali driver
        $this->carJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);
        $service->checkOutTrip($booking, $this->driverUser, ['start_odometer' => 15000]);
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $service->checkInTrip($booking, $this->driverUser, [
            'end_odometer' => 15040,
            'fuel_level' => 'full',
            'condition_status' => 'good',
        ]);
        $this->assertSame(Driver::STATUS_INACTIVE, $this->driver->fresh()->status);
    }

    #[Test]
    public function maintenance_records_pre_update_odometer_and_returns_never_regress_vehicle_odometer(): void
    {
        /** @var BookingService $service */
        $service = app(BookingService::class);

        // Pre-update odometer = 15000, service odometer = 15250 -> log odometer_start harus 15000
        $service->recordMaintenance($this->carJkt, $this->adminJkt, [
            'service_date' => '2026-12-10',
            'odometer_at_service' => 15250,
            'description' => 'Tune up berkala',
            'cost' => 450500,
        ]);

        $this->assertDatabaseHas('vehicle_logs', [
            'vehicle_id' => $this->carJkt->id,
            'log_type' => 'maintenance',
            'odometer_start' => 15000,
            'odometer_end' => 15250,
        ]);

        // Simulasi dua perjalanan: Trip 1 check-out pada 15250, Trip 2 selesai dan menaikkan odometer ke 15600
        $booking1 = Booking::create([
            'booking_code' => 'BK-202612-ODO1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Perjalanan 1',
            'destination' => 'Depok',
            'start_time' => '2026-12-10 09:00:00',
            'end_time' => '2026-12-10 11:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);
        $service->checkOutTrip($booking1, $this->driverUser, ['start_odometer' => 15250]);

        // Kendaraan sudah melaju lebih jauh (mis. dari trip lain) ke 15600
        $this->carJkt->update(['current_odometer' => 15600]);

        // Trip 1 selesai dengan end_odometer 15320 (>= 15250) -> current_odometer kendaraan tetap 15600 (tidak mundur)
        $service->checkInTrip($booking1, $this->driverUser, [
            'end_odometer' => 15320,
            'fuel_level' => 'three_quarters',
            'condition_status' => 'good',
            'fuel_cost' => 52750.50,
        ]);

        $this->assertSame(15600, $this->carJkt->fresh()->current_odometer);
    }

    #[Test]
    public function form_requests_reject_database_overflow_values_via_validation(): void
    {
        $this->actingAs($this->adminJkt);

        $this->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 8888 NLG',
            'name' => 'Toyota Rush',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 9999999999,
            'last_service_odometer' => 1000,
        ])->assertSessionHasErrors('current_odometer');

        $this->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 8889 NLG',
            'name' => 'Toyota Rush',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 1000,
            'last_service_odometer' => 5000,
        ])->assertSessionHasErrors('last_service_odometer');

        $this->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
            'service_date' => '2026-12-10',
            'odometer_at_service' => 15000,
            'description' => 'Overhaul',
            'cost' => 99999999999.99,
        ])->assertSessionHasErrors('cost');
    }

    #[Test]
    public function return_reminder_command_isolates_recipient_failures_and_continues_remaining_bookings(): void
    {
        $otherEmployee = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-901',
            'name' => 'Karyawan Kedua',
            'email' => 'emp2.bug@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081290000099',
            'is_active' => true,
        ]);

        // Gateway akan melempar exception hanya untuk $this->employee, namun sukses untuk $otherEmployee
        $this->app->bind(NotificationChannelInterface::class, function () {
            return new class($this->employee->id) implements NotificationChannelInterface
            {
                public function __construct(private int $failingUserId)
                {
                }

                public function send(User $recipient, string $title, string $message, array $metadata = []): bool
                {
                    if ($recipient->id === $this->failingUserId) {
                        throw new RuntimeException('Simulasi gangguan webhook WhatsApp.');
                    }

                    return true;
                }
            };
        });

        $failingBooking = Booking::create([
            'booking_code' => 'BK-202612-REM1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employee->name,
            'purpose' => 'Dinas 1',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-10 07:00:00',
            'end_time' => '2026-12-10 08:20:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $healthyBooking = Booking::create([
            'booking_code' => 'BK-202612-REM2',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $otherEmployee->id,
            'vehicle_id' => $this->vanJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $otherEmployee->name,
            'purpose' => 'Dinas 2',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-10 07:00:00',
            'end_time' => '2026-12-10 08:25:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $exitCode = $this->artisan('app:send-return-reminders');
        $this->assertSame(0, $exitCode);

        $this->assertNull($failingBooking->fresh()->return_reminder_sent_at);
        $this->assertNotNull($healthyBooking->fresh()->return_reminder_sent_at);
        $this->assertSame(1, $otherEmployee->unreadNotifications()->count());
    }

    #[Test]
    public function notification_badge_counts_unread_beyond_latest_read_items_and_marks_all_read(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-NOTIF',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employee->name,
            'purpose' => 'Uji notifikasi',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-11 09:00:00',
            'end_time' => '2026-12-11 11:00:00',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Buat 12 notifikasi; 3 yang paling baru ditandai sudah dibaca -> tersisa 9 belum dibaca
        for ($i = 1; $i <= 12; $i++) {
            Carbon::setTestNow(Carbon::create(2026, 12, 10, 8, $i, 0));
            $this->employee->notify(new BookingStatusNotification(
                $booking,
                'submitted',
                "Notif {$i}",
                "Pesan notifikasi ke-{$i}"
            ));
        }

        $this->employee->notifications()->latest()->limit(3)->get()->each->markAsRead();

        $this->actingAs($this->employee);
        $res = $this->get(route('employee.bookings.index'));
        $res->assertOk();
        $res->assertSee('9 belum dibaca');
        $res->assertSee('Tandai Semua');

        $this->post(route('notifications.read-all'))->assertSessionHas('success');
        $this->assertSame(0, $this->employee->fresh()->unreadNotifications()->count());
    }

    #[Test]
    public function views_escape_special_characters_and_render_accurate_status_labels(): void
    {
        $xssDestination = 'PT. O\'Reilly "Logistik" <script>alert(1)</script>';

        $pendingHead = Booking::create([
            'booking_code' => 'BK-202612-XSS1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji XSS',
            'destination' => $xssDestination,
            'start_time' => '2026-12-12 08:00:00',
            'end_time' => '2026-12-13 17:00:00',
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        $rejectedBooking = Booking::create([
            'booking_code' => 'BK-202612-REJ1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->vanJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji label ditolak',
            'destination' => 'Tangerang',
            'start_time' => '2026-12-14 09:00:00',
            'end_time' => '2026-12-14 12:00:00',
            'status' => Booking::STATUS_REJECTED,
            'rejection_reason' => 'Jadwal tidak tersedia',
        ]);

        $pendingAdmin = Booking::create([
            'booking_code' => 'BK-202612-XSS2',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employee->name,
            'purpose' => 'Uji XSS Admin',
            'destination' => $xssDestination,
            'start_time' => '2026-12-15 09:00:00',
            'end_time' => '2026-12-15 12:00:00',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Division Head view: data-* ter-escape dan tidak ada onclick=openHeadRejectModal
        $headHtml = $this->actingAs($this->kadivOps)->get(route('division-head.approvals.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('onclick="openHeadRejectModal', $headHtml);
        $this->assertStringContainsString('data-head-reject-trigger', $headHtml);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $headHtml);

        // Admin view: data-* ter-escape, tidak ada label Selesai palsu di baris rejected, cost step=0.01
        $adminHtml = $this->actingAs($this->adminJkt)->get(route('admin.dashboard', ['month' => '2026-12']))->assertOk()->getContent();
        $this->assertStringNotContainsString('onclick="openRejectModal', $adminHtml);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $adminHtml);
        $this->assertStringContainsString('data-reject-trigger', $adminHtml);
        $this->assertStringContainsString('step="0.01"', $adminHtml);

        // Driver view: baris rejected menampilkan Ditolak (bukan Menunggu Approval)
        $driverHtml = $this->actingAs($this->driverUser)->get(route('driver.trips.index'))->assertOk()->getContent();
        $this->assertStringContainsString('badge-red">Ditolak', $driverHtml);
        $this->assertStringContainsString($pendingHead->booking_code, $driverHtml);
        $this->assertStringContainsString($rejectedBooking->booking_code, $driverHtml);
        $this->assertStringContainsString($pendingAdmin->booking_code, $adminHtml);
    }

    #[Test]
    public function admin_tab_state_and_old_inputs_persist_across_validation_errors_and_status_updates(): void
    {
        $this->actingAs($this->adminJkt);

        // 1. Validasi tambah kendaraan gagal -> redirect ke #vehicles dengan input lama (tanpa bocor ke form driver)
        $vehicleFail = $this->from(route('admin.dashboard'))
            ->post(route('admin.vehicles.store'), [
                '_tab' => 'vehicles',
                '_form' => 'vehicle',
                'plate_number' => $this->carJkt->plate_number, // duplikat
                'name' => 'Unit Uji Coba',
                'type' => 'mobil_dinas',
                'brand' => 'Honda',
                'year' => 2025,
                'capacity' => 7,
                'current_odometer' => 500,
            ]);
        $vehicleFail->assertRedirect(route('admin.dashboard').'#vehicles');
        $vehicleFail->assertSessionHasErrors('plate_number');

        // 2. Validasi tambah pengemudi gagal -> redirect ke #vehicles
        $driverFail = $this->from(route('admin.dashboard'))
            ->post(route('admin.drivers.store'), [
                '_tab' => 'vehicles',
                '_form' => 'driver',
                'division_id' => $this->opsDivision->id,
                'employee_code' => $this->driverUser->employee_code, // duplikat
                'name' => 'Calon Pengemudi',
                'email' => 'calon@nusantaralogistik.co.id',
                'license_number' => '3171-B1-000123',
                'license_type' => 'SIM_B1',
                'license_expiry' => '2029-01-01',
            ]);
        $driverFail->assertRedirect(route('admin.dashboard').'#vehicles');
        $driverFail->assertSessionHasErrors('employee_code');

        // 3. Update status kendaraan -> redirect dengan #vehicles
        $statusOk = $this->from(route('admin.dashboard'))
            ->patch(route('admin.vehicles.status', $this->carJkt), [
                '_tab' => 'vehicles',
                'status' => Vehicle::STATUS_MAINTENANCE,
            ]);
        $statusOk->assertRedirect(route('admin.dashboard').'#vehicles');

        // 4. Parameter ?tab=reports merender tab reports aktif secara server-side
        $reportsRes = $this->get(route('admin.dashboard', ['tab' => 'reports', 'month' => '2026-12']));
        $reportsRes->assertOk();
        $reportsRes->assertSee('data-tab-panel="reports" class="stack" >', false);
    }

    #[Test]
    public function authenticated_csrf_mismatch_redirects_directly_to_portal_instead_of_login(): void
    {
        Route::middleware('web')->post('/_test-auth-csrf-expired', function (): void {
            throw new TokenMismatchException('CSRF token mismatch.');
        });

        $response = $this->actingAs($this->employee)->post('/_test-auth-csrf-expired');
        $response->assertRedirect(route('employee.bookings.index'));
        $response->assertSessionHasErrors('session');
    }
}
