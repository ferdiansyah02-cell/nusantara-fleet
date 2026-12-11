<?php

namespace Tests\Feature;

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
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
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
    private User $employee;
    private User $driverUser;
    private Driver $driver;
    private Vehicle $carJkt;
    private Vehicle $carJktTwo;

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
            'name' => 'Super Admin Uji',
            'email' => 'super.uji@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->adminJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-900',
            'name' => 'Admin Jakarta Uji',
            'email' => 'admin.uji@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->employee = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-900',
            'name' => 'Karyawan Uji',
            'email' => 'emp.uji@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-900',
            'name' => 'Slamet Driver Pool',
            'email' => 'drv.uji@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driver = Driver::create([
            'user_id' => $this->driverUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-B1-900',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->carJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 9001 NLG',
            'name' => 'Toyota Innova',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 10000,
            'last_service_odometer' => 5000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->carJktTwo = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 9002 NLG',
            'name' => 'Honda BR-V',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Honda',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 8000,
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
    public function schema_auto_upgrade_returns_false_when_core_tables_are_missing_and_seeder_handles_existing_divisions(): void
    {
        $service = app(SchemaAutoUpgradeService::class);
        $this->assertTrue($service->ensureUpgraded());

        // Simulasi DB dengan sebagian tabel inti hilang (DDL SQLite rollback otomatis oleh RefreshDatabase)
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('vehicle_logs');
        Schema::enableForeignKeyConstraints();

        $this->assertFalse($service->ensureUpgraded());
    }

    #[Test]
    public function database_seeder_handles_preexisting_divisions_idempotently(): void
    {
        DB::table('booking_approvals')->delete();
        DB::table('vehicle_logs')->delete();
        DB::table('maintenance_records')->delete();
        DB::table('bookings')->delete();
        DB::table('drivers')->delete();
        DB::table('vehicles')->delete();
        DB::table('users')->delete();

        // Divisi OPS sudah ada sebelum DatabaseSeeder dijalankan
        (new DatabaseSeeder())->run();

        $this->assertSame(1, Division::query()->where('code', 'OPS')->count());
        $this->assertSame(4, Division::query()->count());
        $this->assertGreaterThan(0, User::query()->count());
    }

    #[Test]
    public function admin_dashboard_and_csv_export_handle_malformed_month_and_branch_id_safely_without_tab_leak(): void
    {
        $this->actingAs($this->superAdmin);

        foreach (['', 'not-a-month', '2026-13', '2026-02-01'] as $badMonth) {
            $res = $this->get(route('admin.dashboard', [
                'month' => $badMonth,
                'branch_id' => '0',
                'tab' => 'reports',
            ]));
            $res->assertOk();
            $this->assertSame('2026-12', $res->viewData('selectedMonth'));
            $this->assertNull($res->viewData('selectedBranchId'));
            $this->assertSame('reports', $res->viewData('activeTab'));
        }

        // Array query values tidak melempar TypeError
        $arrayRes = $this->get('/admin/dashboard?month[]=2026-12&branch_id[]=abc');
        $arrayRes->assertOk();
        $this->assertSame('2026-12', $arrayRes->viewData('selectedMonth'));
        $this->assertNull($arrayRes->viewData('selectedBranchId'));

        $csvRes = $this->get('/admin/reports/export-csv?month=invalid&branch_id=-5');
        $csvRes->assertOk();
        $this->assertStringContainsString('laporan-armada-2026-12.csv', (string) $csvRes->headers->get('content-disposition'));

        // Pagination links tidak mewarisi ?tab=reports
        for ($i = 1; $i <= 21; $i++) {
            Booking::create([
                'booking_code' => sprintf('BK-PAGE-%03d', $i),
                'branch_id' => $this->jktBranch->id,
                'user_id' => $this->employee->id,
                'vehicle_id' => $this->carJkt->id,
                'division_id' => $this->opsDivision->id,
                'driver_name' => 'Karyawan Uji',
                'purpose' => 'Uji halaman',
                'destination' => 'Jakarta',
                'start_time' => Carbon::create(2026, 12, 11, 8, 0)->addMinutes($i),
                'end_time' => Carbon::create(2026, 12, 11, 9, 0)->addMinutes($i),
                'status' => Booking::STATUS_PENDING,
            ]);
        }

        $paged = $this->get(route('admin.dashboard', ['tab' => 'reports', 'month' => '2026-12']));
        $paged->assertOk();
        $nextPageUrl = $paged->viewData('bookings')->nextPageUrl();
        $this->assertNotNull($nextPageUrl);
        $this->assertStringNotContainsString('tab=reports', $nextPageUrl);
    }

    #[Test]
    public function employee_portal_handles_malformed_queries_formats_datetime_local_and_syncs_stale_old_inputs(): void
    {
        $this->actingAs($this->employee);

        $badQuery = $this->get('/employee/bookings?start_time=invalid&end_time[]=bad');
        $badQuery->assertOk();
        $this->assertNotNull($badQuery->viewData('availabilityError'));

        $spaceFormatted = $this->get(route('employee.bookings.index', [
            'start_time' => '2026-12-12 09:00:00',
            'end_time' => '2026-12-12 12:00:00',
        ]));
        $spaceFormatted->assertOk();
        $this->assertSame('2026-12-12T09:00', $spaceFormatted->viewData('startTimeInput'));
        $this->assertSame('2026-12-12T12:00', $spaceFormatted->viewData('endTimeInput'));
        $spaceFormatted->assertSee('value="2026-12-12T09:00"', false);

        // Bila old('vehicle_id') atau old('driver_id') sudah tidak tersedia, card/select dan driver_name tetap sinkron
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);

        $staleRes = $this->withSession([
            '_old_input' => [
                'start_time' => '2026-12-12T09:00',
                'end_time' => '2026-12-12T12:00',
                'vehicle_id' => (string) $this->carJkt->id,
                'driver_id' => (string) $this->driver->id,
                'driver_name' => 'Slamet Driver Pool',
            ],
        ])->get(route('employee.bookings.index'));

        $staleRes->assertOk();
        $html = $staleRes->getContent();
        $this->assertStringContainsString('data-vehicle-id="'.$this->carJktTwo->id.'"', $html);
        $this->assertStringContainsString('is-selected', $html);
        $this->assertStringContainsString('value="Karyawan Uji"', $html);
        $this->assertStringContainsString('data-default-name="Karyawan Uji"', $html);
    }

    #[Test]
    public function pool_driver_active_guards_canonical_name_approval_readiness_and_concurrent_checkout_work(): void
    {
        $bookingService = app(BookingService::class);

        // 1. User driver nonaktif tidak muncul di pool dan ditolak saat booking
        $this->driverUser->update(['is_active' => false]);
        $available = $bookingService->getAvailableDrivers(
            Carbon::parse('2026-12-12 09:00:00'),
            Carbon::parse('2026-12-12 12:00:00'),
            $this->jktBranch->id
        );
        $this->assertFalse($available->contains('id', $this->driver->id));

        try {
            $bookingService->createBooking($this->employee, [
                'vehicle_id' => $this->carJkt->id,
                'driver_id' => $this->driver->id,
                'driver_name' => 'Karyawan Uji',
                'purpose' => 'Uji driver nonaktif',
                'destination' => 'Bekasi',
                'start_time' => '2026-12-12 09:00:00',
                'end_time' => '2026-12-12 12:00:00',
            ]);
            $this->fail('Seharusnya menolak driver dengan user nonaktif.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('tidak aktif', $e->getMessage());
        }

        // 2. Aktifkan lagi: driver_name selalu memakai nama kanonikal pengemudi pool
        $this->driverUser->update(['is_active' => true]);
        $booking1 = $bookingService->createBooking($this->employee, [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driver->id,
            'driver_name' => 'Nama Karyawan Prefill',
            'purpose' => 'Antar dokumen',
            'destination' => 'Tangerang',
            'start_time' => '2026-12-12 09:00:00',
            'end_time' => '2026-12-12 11:00:00',
        ]);
        $this->assertSame('Slamet Driver Pool', $booking1->driver_name);

        // 3. approveBooking() menolak apabila kendaraan masuk maintenance setelah pengajuan dibuat
        $this->carJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        try {
            $bookingService->approveBooking($booking1, $this->adminJkt);
            $this->fail('Seharusnya menolak persetujuan kendaraan maintenance.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('maintenance', $e->getMessage());
        }
        $this->carJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);

        $bookingService->approveBooking($booking1, $this->adminJkt);

        // Buat booking ke-2 back-to-back dengan driver yang sama pada kendaraan kedua
        $booking2 = $bookingService->createBooking($this->employee, [
            'vehicle_id' => $this->carJktTwo->id,
            'driver_id' => $this->driver->id,
            'purpose' => 'Antar dokumen sesi 2',
            'destination' => 'Depok',
            'start_time' => '2026-12-12 11:00:00',
            'end_time' => '2026-12-12 13:00:00',
        ]);
        $bookingService->approveBooking($booking2, $this->adminJkt);

        // 4. Driver check-out booking1, lalu coba check-out booking2 bersamaan -> DITOLAK (driver on_duty)
        $bookingService->checkOutTrip($booking1, $this->driverUser, ['start_odometer' => 10000]);

        try {
            $bookingService->checkOutTrip($booking2, $this->driverUser, ['start_odometer' => 8000]);
            $this->fail('Seharusnya menolak check-out ganda ketika pengemudi masih on_duty.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('perjalanan aktif', $e->getMessage());
        }

        // 5. Jika admin menonaktifkan driver di tengah perjalanan, check-in tidak boleh mengaktifkan kembali
        // dan odometer kendaraan tidak boleh mundur apabila servis sempat menaikkan odometer
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $this->carJkt->update(['current_odometer' => 10500]);

        $bookingService->checkInTrip($booking1, $this->driverUser, [
            'end_odometer' => 10120,
            'fuel_level' => 'half',
            'condition_status' => 'good',
            'fuel_cost' => 52500.50,
            'toll_cost' => 13500,
            'other_cost' => 0,
        ]);

        $this->assertSame(Driver::STATUS_INACTIVE, $this->driver->fresh()->status);
        $this->assertSame(10500, $this->carJkt->fresh()->current_odometer);
    }

    #[Test]
    public function checkout_prevents_double_checkout_on_same_vehicle_and_maintenance_logs_previous_odometer(): void
    {
        $bookingService = app(BookingService::class);

        $driverUser2 = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-901',
            'name' => 'Agus Driver Kedua',
            'email' => 'drv2.uji@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);
        $driver2 = Driver::create([
            'user_id' => $driverUser2->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-B1-901',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $b1 = $bookingService->createBooking($this->employee, [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driver->id,
            'purpose' => 'Trip 1',
            'destination' => 'Bogor',
            'start_time' => '2026-12-12 08:00:00',
            'end_time' => '2026-12-12 10:00:00',
        ]);
        $b2 = $bookingService->createBooking($this->employee, [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $driver2->id,
            'purpose' => 'Trip 2',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-12 10:00:00',
            'end_time' => '2026-12-12 12:00:00',
        ]);
        $bookingService->approveBooking($b1, $this->adminJkt);
        $bookingService->approveBooking($b2, $this->adminJkt);

        $bookingService->checkOutTrip($b1, $this->driverUser, ['start_odometer' => 10000]);

        try {
            $bookingService->checkOutTrip($b2, $driverUser2, ['start_odometer' => 10000]);
            $this->fail('Seharusnya menolak check-out kendaraan yang belum dikembalikan dari trip sebelumnya.');
        } catch (BookingDomainException $e) {
            $this->assertStringContainsString('belum dikembalikan', $e->getMessage());
        }

        // Maintenance mencatat odometer_start sebelum update
        $bookingService->recordMaintenance($this->carJktTwo, $this->adminJkt, [
            'service_date' => '2026-12-10',
            'odometer_at_service' => 8350,
            'description' => 'Ganti kampas rem',
            'cost' => 475500.25,
        ]);

        $this->assertDatabaseHas('vehicle_logs', [
            'vehicle_id' => $this->carJktTwo->id,
            'log_type' => 'maintenance',
            'odometer_start' => 8000,
            'odometer_end' => 8350,
        ]);
    }

    #[Test]
    public function numeric_overflow_bounds_and_decimal_costs_are_validated_properly(): void
    {
        $this->actingAs($this->adminJkt);

        $this->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 9999 OVR',
            'name' => 'Overflow Test',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2025,
            'capacity' => 7,
            'current_odometer' => 99999999999,
        ])->assertSessionHasErrors('current_odometer');

        $this->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
            'service_date' => '2026-12-10',
            'odometer_at_service' => 10000,
            'description' => 'Over budget',
            'cost' => 999999999999.99,
        ])->assertSessionHasErrors('cost');

        // Biaya non-kelipatan 1000 diterima dengan baik dan HTML tidak memakai step="1000"
        $booking = Booking::create([
            'booking_code' => 'BK-DEC-001',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => 'Karyawan Uji',
            'purpose' => 'Uji desimal',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-10 09:00:00',
            'end_time' => '2026-12-10 12:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->post(route('admin.bookings.return', $booking), [
            'end_odometer' => 10050,
            'fuel_level' => 'three_quarters',
            'condition_status' => 'good',
            'fuel_cost' => 52500.50,
            'toll_cost' => 13500,
            'other_cost' => 2750,
        ])->assertSessionHas('success');

        $dashHtml = $this->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('step="1000"', $dashHtml);
        $this->assertStringContainsString('step="0.01"', $dashHtml);
    }

    #[Test]
    public function notifications_badge_counts_older_unread_items_and_return_reminders_isolate_failures(): void
    {
        // Uji notification badge > 10 notifikasi dengan 5 unread lama + 10 terbaru sudah dibaca
        for ($i = 1; $i <= 5; $i++) {
            $this->employee->notify(new class($i) extends Notification
            {
                public function __construct(private int $n)
                {
                }

                public function via(object $notifiable): array
                {
                    return [DatabaseChannel::class];
                }

                public function toArray(object $notifiable): array
                {
                    return ['title' => "Old {$this->n}", 'message' => 'Unread'];
                }
            });
        }
        for ($i = 1; $i <= 10; $i++) {
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => BookingStatusNotification::class,
                'notifiable_type' => User::class,
                'notifiable_id' => $this->employee->id,
                'data' => json_encode(['title' => "New {$i}", 'message' => 'Read']),
                'read_at' => Carbon::now(),
                'created_at' => Carbon::now()->addMinutes($i),
                'updated_at' => Carbon::now()->addMinutes($i),
            ]);
        }

        $empRes = $this->actingAs($this->employee)->get(route('employee.bookings.index'));
        $empRes->assertOk();
        $empRes->assertSee('5 belum dibaca');

        $this->post(route('notifications.read-all'))->assertSessionHas('success');
        $this->assertSame(0, $this->employee->fresh()->unreadNotifications()->count());

        // Uji SendReturnRemindersCommand mengisolasi kegagalan per penerima
        $failingUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-902',
            'name' => 'Pemohon Gagal Channel',
            'email' => 'fail.uji@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081200009999',
            'is_active' => true,
        ]);

        $bFail = Booking::create([
            'booking_code' => 'BK-REM-FAIL',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $failingUser->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => 'Pemohon Gagal Channel',
            'purpose' => 'Test fail',
            'destination' => 'JKT',
            'start_time' => '2026-12-10 07:00:00',
            'end_time' => '2026-12-10 08:20:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $bOk = Booking::create([
            'booking_code' => 'BK-REM-OK',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJktTwo->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => 'Karyawan Uji',
            'purpose' => 'Test ok',
            'destination' => 'JKT',
            'start_time' => '2026-12-10 07:00:00',
            'end_time' => '2026-12-10 08:25:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->app->bind(\App\Contracts\NotificationChannelInterface::class, function () use ($failingUser) {
            return new class($failingUser->id) implements \App\Contracts\NotificationChannelInterface
            {
                public function __construct(private int $failUserId)
                {
                }

                public function send(User $recipient, string $title, string $message, array $metadata = []): bool
                {
                    if ($recipient->id === $this->failUserId) {
                        throw new RuntimeException('Simulated gateway outage');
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
    public function ui_views_prevent_xss_render_accurate_status_labels_and_preserve_admin_vehicles_tab(): void
    {
        $xssDestination = 'Gudang "Timur" \'); alert(1); // <script>';

        Booking::create([
            'booking_code' => 'BK-XSS-001',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => null,
            'driver_name' => 'Karyawan Uji',
            'purpose' => 'Uji XSS & label',
            'destination' => $xssDestination,
            'start_time' => '2026-12-12 08:00:00',
            'end_time' => '2026-12-12 10:00:00',
            'status' => Booking::STATUS_PENDING,
        ]);

        Booking::create([
            'booking_code' => 'BK-XSS-HEAD',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJktTwo->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => 'Karyawan Uji',
            'purpose' => 'Uji XSS Kadiv',
            'destination' => $xssDestination,
            'start_time' => '2026-12-15 08:00:00',
            'end_time' => '2026-12-15 18:00:00',
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        Booking::create([
            'booking_code' => 'BK-REJ-001',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJktTwo->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => 'Slamet Driver Pool',
            'purpose' => 'Uji label ditolak',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-13 08:00:00',
            'end_time' => '2026-12-13 10:00:00',
            'status' => Booking::STATUS_REJECTED,
            'rejection_reason' => 'Ditolak test',
        ]);

        // Admin dashboard: tidak ada inline onclick addslashes, label rejected bukan 'Selesai', old() form kendaraan tidak mencemari form pengemudi
        $adminRes = $this->actingAs($this->adminJkt)->withSession([
            '_old_input' => [
                '_form' => 'create_vehicle',
                'name' => 'Toyota Fortuner',
            ],
        ])->get(route('admin.dashboard'));

        $adminRes->assertOk();
        $adminHtml = $adminRes->getContent();
        $this->assertStringNotContainsString('onclick="openRejectModal(', $adminHtml);
        $this->assertStringContainsString('data-reject-btn', $adminHtml);
        $this->assertStringContainsString('Ditolak', $adminHtml);
        // Nilai old('name') hanya muncul di form kendaraan, tidak di input nama pengemudi
        $this->assertSame(1, substr_count($adminHtml, 'value="Toyota Fortuner"'));

        // Aksi VehicleController dan validation error mempertahankan fragment #vehicles
        $storeRes = $this->from(route('admin.dashboard'))->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 7777 TAB',
            'name' => 'Suzuki XL7',
            'type' => 'mobil_dinas',
            'brand' => 'Suzuki',
            'year' => 2025,
            'capacity' => 7,
            'current_odometer' => 100,
        ]);
        $storeRes->assertRedirect(route('admin.dashboard').'#vehicles');

        $invalidStoreRes = $this->from(route('admin.dashboard'))->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 7777 TAB', // duplikat
            'name' => 'Duplikat',
            'type' => 'mobil_dinas',
            'brand' => 'Suzuki',
            'year' => 2025,
            'capacity' => 7,
            'current_odometer' => 100,
        ]);
        $invalidStoreRes->assertRedirect(route('admin.dashboard').'#vehicles');

        // Division Head portal: tidak ada inline onclick addslashes
        $kadiv = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'HD-900',
            'name' => 'Kadiv Uji',
            'email' => 'kadiv.uji@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'is_active' => true,
        ]);
        $kadivRes = $this->actingAs($kadiv)->get(route('division-head.approvals.index'));
        $kadivRes->assertOk();
        $kadivHtml = $kadivRes->getContent();
        $this->assertStringNotContainsString('onclick="openHeadRejectModal(', $kadivHtml);
        $this->assertStringContainsString('data-head-reject-btn', $kadivHtml);

        // Driver portal: status rejected tidak berlabel 'Menunggu Approval', multi-day card menampilkan tanggal selesai
        Booking::create([
            'booking_code' => 'BK-MULTI-001',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employee->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => 'Slamet Driver Pool',
            'purpose' => 'Perjalanan lintas hari',
            'destination' => 'Bandung',
            'start_time' => '2026-12-14 08:00:00',
            'end_time' => '2026-12-16 17:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $driverRes = $this->actingAs($this->driverUser)->get(route('driver.trips.index'));
        $driverRes->assertOk();
        $driverHtml = $driverRes->getContent();
        $this->assertStringNotContainsString('Menunggu Approval', $driverHtml);
        $this->assertStringContainsString('Ditolak', $driverHtml);
        $this->assertStringContainsString('14 Dec, 08:00 – 16 Dec, 17:00', $driverHtml);
        $this->assertStringContainsString('data-checkout-btn', $driverHtml);
    }
}
