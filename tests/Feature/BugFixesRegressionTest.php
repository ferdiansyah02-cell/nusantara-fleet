<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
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
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class BugFixesRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $jktBranch;
    private Branch $bdgBranch;
    private Division $opsDivision;
    private User $superAdmin;
    private User $adminJkt;
    private User $kadivOps;
    private User $employeeJkt;
    private User $driverUser;
    private Driver $driver;
    private Vehicle $carJkt;
    private Vehicle $vanJkt;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 8, 0, 0));

        (new BranchSeeder())->run();

        $this->jktBranch = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->bdgBranch = Branch::query()->where('code', 'BDG')->firstOrFail();
        $this->opsDivision = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);

        $this->superAdmin = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'SUP-900',
            'name' => 'Super Admin',
            'email' => 'super.reg@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->adminJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-900',
            'name' => 'Admin Jakarta',
            'email' => 'admin.reg@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->kadivOps = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'HD-900',
            'name' => 'Kadiv OPS',
            'email' => 'kadiv.reg@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'is_active' => true,
        ]);

        $this->employeeJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-900',
            'name' => 'Rina Pemohon',
            'email' => 'rina.reg@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-900',
            'name' => 'Slamet Pengemudi',
            'email' => 'driver.reg@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driver = Driver::create([
            'user_id' => $this->driverUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-REG-001',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2029-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->carJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 5001 REG',
            'name' => 'Toyota Avanza',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 20000,
            'last_service_odometer' => 15000,
            'service_interval_km' => 10000,
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->vanJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 9001 REG',
            'name' => 'Daihatsu Gran Max',
            'type' => Vehicle::TYPE_VAN_LOGISTIK,
            'brand' => 'Daihatsu',
            'year' => 2024,
            'capacity' => 2,
            'current_odometer' => 30000,
            'last_service_odometer' => 25000,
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
    public function schema_auto_upgrade_returns_false_on_incomplete_schema_and_seeder_handles_existing_divisions(): void
    {
        $upgradeService = app(SchemaAutoUpgradeService::class);
        $this->assertTrue($upgradeService->ensureUpgraded());

        // Uji DatabaseSeeder idempoten ketika tabel divisions sudah terisi namun users masih kosong
        Schema::disableForeignKeyConstraints();
        DB::table('booking_approvals')->truncate();
        DB::table('maintenance_records')->truncate();
        DB::table('bookings')->truncate();
        DB::table('drivers')->truncate();
        DB::table('vehicles')->truncate();
        DB::table('users')->truncate();
        Schema::enableForeignKeyConstraints();

        (new DatabaseSeeder())->run();

        $this->assertGreaterThan(0, User::query()->count());
        $this->assertSame(4, Division::query()->count());

        // Simulasikan database parsial: hanya divisions & users ada, tabel inti lain hilang
        Schema::dropIfExists('vehicle_logs');
        $this->assertFalse($upgradeService->ensureUpgraded());
    }

    #[Test]
    public function admin_dashboard_and_csv_export_safely_handle_malformed_query_parameters_and_pagination_tab(): void
    {
        for ($i = 1; $i <= 22; $i++) {
            Booking::create([
                'booking_code' => sprintf('BK-202612-%04d', $i),
                'branch_id' => $this->jktBranch->id,
                'user_id' => $this->employeeJkt->id,
                'vehicle_id' => $this->carJkt->id,
                'division_id' => $this->opsDivision->id,
                'driver_name' => 'Rina Pemohon',
                'purpose' => 'Operasional',
                'destination' => 'Jakarta',
                'start_time' => sprintf('2026-12-%02d 09:00:00', min(28, $i)),
                'end_time' => sprintf('2026-12-%02d 11:00:00', min(28, $i)),
                'status' => Booking::STATUS_PENDING,
            ]);
        }

        $this->actingAs($this->superAdmin);

        // Parameter month kosong, invalid, rollover (2026-13), array, dan branch_id=0/abc tidak boleh menyebabkan HTTP 500 atau filter branch_id=0
        foreach ([
            ['month' => '', 'branch_id' => '0'],
            ['month' => 'invalid-month', 'branch_id' => 'abc'],
            ['month' => '2026-13', 'branch_id' => '-1'],
            ['month' => ['2026-12'], 'branch_id' => ['1']],
        ] as $params) {
            $res = $this->get(route('admin.dashboard', $params));
            $res->assertOk();
            $this->assertNull($res->viewData('selectedBranchId'));
            $this->assertSame('2026-12', $res->viewData('selectedMonth'));

            $csv = $this->get(route('admin.reports.export', $params));
            $csv->assertOk();
            $this->assertStringContainsString('Cost per KM', $csv->streamedContent());
        }

        // Parameter tab=reports tidak boleh bocor ke tautan paginasi
        $paged = $this->get(route('admin.dashboard', ['month' => '2026-12', 'tab' => 'reports']));
        $paged->assertOk();
        $nextPageUrl = $paged->viewData('bookings')->nextPageUrl();
        $this->assertNotNull($nextPageUrl);
        $this->assertStringNotContainsString('tab=reports', $nextPageUrl);
    }

    #[Test]
    public function employee_portal_safely_handles_malformed_dates_and_formats_datetime_local_inputs(): void
    {
        $this->actingAs($this->employeeJkt);

        $bad = $this->get(route('employee.bookings.index', [
            'start_time' => 'bukan-tanggal',
            'end_time' => 'juga-salah',
        ]));
        $bad->assertOk();
        $this->assertNotNull($bad->viewData('availabilityError'));

        $arr = $this->get(route('employee.bookings.index', [
            'start_time' => ['2026-12-09'],
            'end_time' => ['2026-12-09'],
        ]));
        $arr->assertOk();
        $this->assertNotNull($arr->viewData('availabilityError'));

        $spaceFormat = $this->get(route('employee.bookings.index', [
            'start_time' => '2026-12-09 09:00:00',
            'end_time' => '2026-12-09 12:00:00',
        ]));
        $spaceFormat->assertOk();
        $spaceFormat->assertSee('value="2026-12-09T09:00"', false);
        $spaceFormat->assertSee('value="2026-12-09T12:00"', false);
    }

    #[Test]
    public function numeric_upper_bounds_and_decimal_cost_steps_are_enforced_across_forms(): void
    {
        $this->actingAs($this->adminJkt);

        $this->post(route('admin.vehicles.store'), [
            'plate_number' => 'B 7777 MAX',
            'name' => 'Overflow Test',
            'type' => 'mobil_dinas',
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => '4294967296',
        ])->assertSessionHasErrors('current_odometer');

        $this->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
            'service_date' => '2026-12-08',
            'odometer_at_service' => '4294967296',
            'description' => 'Over limit',
            'cost' => '99999999999.99',
        ])->assertSessionHasErrors(['odometer_at_service', 'cost']);

        $booking = Booking::create([
            'booking_code' => 'BK-202612-NUM1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji batas numerik',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-09 09:00:00',
            'end_time' => '2026-12-09 12:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->post(route('admin.bookings.return', $booking), [
            'end_odometer' => '4294967296',
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'fuel_cost' => '10000000000.00',
        ])->assertSessionHasErrors(['end_odometer', 'fuel_cost']);

        $this->actingAs($this->driverUser);
        $this->post(route('driver.trips.checkout', $booking), [
            'start_odometer' => '4294967296',
        ])->assertSessionHasErrors('start_odometer');

        $this->post(route('driver.trips.checkin', $booking), [
            'end_odometer' => '4294967296',
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'toll_cost' => '10000000000.00',
        ])->assertSessionHasErrors(['end_odometer', 'toll_cost']);

        // Pastikan input biaya HTML memakai step="0.01" agar nominal seperti Rp 13.500 tidak ditolak browser
        $this->actingAs($this->adminJkt)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('step="0.01"', false)
            ->assertDontSee('step="1000"', false);

        $this->actingAs($this->driverUser)->get(route('driver.trips.index'))
            ->assertOk()
            ->assertSee('step="0.01"', false)
            ->assertDontSee('step="1000"', false);
    }

    #[Test]
    public function domain_guards_enforce_active_users_available_vehicles_canonical_driver_name_and_monotonic_odometer(): void
    {
        $service = app(BookingService::class);
        $start = Carbon::parse('2026-12-10 09:00:00');
        $end = Carbon::parse('2026-12-10 12:00:00');

        // 1. Driver dengan User is_active=false tidak muncul di getAvailableDrivers & ditolak createBooking
        $this->driverUser->update(['is_active' => false]);
        $this->assertFalse($service->getAvailableDrivers($start, $end, $this->jktBranch->id)->contains('id', $this->driver->id));

        $this->actingAs($this->employeeJkt)->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Tes driver nonaktif',
            'destination' => 'Depok',
            'start_time' => $start->format('Y-m-d H:i:s'),
            'end_time' => $end->format('Y-m-d H:i:s'),
        ])->assertSessionHasErrors('booking');

        // 2. Driver aktif -> driver_name harus menggunakan nama driver pool (mengabaikan prefill karyawan)
        $this->driverUser->update(['is_active' => true]);
        $this->actingAs($this->employeeJkt)->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->vanJkt->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Pengiriman kargo',
            'destination' => 'Tanjung Priok',
            'start_time' => $start->format('Y-m-d H:i:s'),
            'end_time' => $end->format('Y-m-d H:i:s'),
        ])->assertSessionHas('success');

        $booking = Booking::query()->firstOrFail();
        $this->assertSame($this->driverUser->name, $booking->driver_name);

        // 3. approveBooking menolak jika kendaraan berubah menjadi maintenance atau driver dinonaktifkan setelah submit
        $this->vanJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->actingAs($this->adminJkt)->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');

        $this->vanJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $this->actingAs($this->adminJkt)->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');

        // Setujui secara valid
        $this->driver->update(['status' => Driver::STATUS_AVAILABLE]);
        $this->actingAs($this->adminJkt)->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHas('success');

        // 4. checkOutTrip menolak jika kendaraan pindah ke maintenance atau driver inactive setelah approval
        $this->vanJkt->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->actingAs($this->driverUser)->post(route('driver.trips.checkout', $booking), [
            'start_odometer' => 30000,
        ])->assertSessionHasErrors('driver');

        $this->vanJkt->update(['status' => Vehicle::STATUS_AVAILABLE]);
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $this->actingAs($this->driverUser)->post(route('driver.trips.checkout', $booking), [
            'start_odometer' => 30000,
        ])->assertSessionHasErrors('driver');

        // Check-out valid -> driver menjadi on_duty
        $this->driver->update(['status' => Driver::STATUS_AVAILABLE]);
        $this->actingAs($this->driverUser)->post(route('driver.trips.checkout', $booking), [
            'start_odometer' => 30000,
        ])->assertSessionHas('success');
        $this->assertSame(Driver::STATUS_ON_DUTY, $this->driver->fresh()->status);

        // 5. Jika admin menonaktifkan driver di tengah trip, checkInTrip TIDAK boleh mengaktifkan kembali menjadi available
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);

        // Simulasikan odometer kendaraan sudah lebih tinggi akibat trip/servis lain (30500)
        $this->vanJkt->update(['current_odometer' => 30500]);

        $this->actingAs($this->driverUser)->post(route('driver.trips.checkin', $booking), [
            'end_odometer' => 30120,
            'fuel_level' => 'half',
            'condition_status' => 'good',
            'fuel_cost' => 52500.50,
        ])->assertSessionHas('success');

        $this->assertSame(Driver::STATUS_INACTIVE, $this->driver->fresh()->status);
        $this->assertSame(30500, $this->vanJkt->fresh()->current_odometer);

        // 6. recordMaintenance mencatat odometer_start sebelum current_odometer dinaikkan
        $this->actingAs($this->adminJkt)->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
            'service_date' => '2026-12-08',
            'odometer_at_service' => 20500,
            'description' => 'Servis 20rb',
            'cost' => 500000,
        ])->assertSessionHas('success');

        $maintLog = VehicleLog::query()
            ->where('vehicle_id', $this->carJkt->id)
            ->where('log_type', 'maintenance')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(20000, $maintLog->odometer_start);
        $this->assertSame(20500, $maintLog->odometer_end);
    }

    #[Test]
    public function return_reminders_isolate_per_recipient_failures_and_notifications_count_older_unread(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-REM1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vanJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji reminder',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-08 06:00:00',
            'end_time' => '2026-12-08 08:20:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        // Ganti DatabaseChannel sementara agar gagal pada pemohon namun berhasil pada pengemudi
        $this->app->bind(DatabaseChannel::class, function () {
            return new class extends DatabaseChannel
            {
                public function send($notifiable, Notification $notification)
                {
                    if ((int) $notifiable->id === (int) User::query()->where('role', User::ROLE_EMPLOYEE)->value('id')) {
                        throw new RuntimeException('Simulated failure for employee');
                    }

                    return parent::send($notifiable, $notification);
                }
            };
        });

        $exitCode = $this->artisan('app:send-return-reminders');
        $this->assertSame(0, $exitCode);

        $this->assertNotNull($booking->fresh()->return_reminder_sent_at);
        $this->assertSame(1, $this->driverUser->unreadNotifications()->count());

        // Buat 12 notifikasi untuk pemohon: 10 terbaru sudah dibaca, 2 terlama belum dibaca -> badge tetap harus menampilkan 2
        for ($i = 1; $i <= 12; $i++) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'App\Notifications\BookingStatusNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->employeeJkt->id,
                'data' => json_encode(['title' => "Notif {$i}", 'message' => "Pesan {$i}"]),
                'read_at' => $i > 2 ? now() : null,
                'created_at' => Carbon::now()->subMinutes(20 - $i),
                'updated_at' => Carbon::now()->subMinutes(20 - $i),
            ]);
        }

        $res = $this->actingAs($this->employeeJkt)->get(route('employee.bookings.index'));
        $res->assertOk();
        $res->assertSee('2 belum dibaca');
        $res->assertSee('/assets/app.js?v=4', false);

        $this->actingAs($this->employeeJkt)->post(route('notifications.read-all'))->assertSessionHas('success');
        $this->assertSame(0, $this->employeeJkt->unreadNotifications()->count());
    }

    #[Test]
    public function ui_prevents_xss_injection_preserves_tab_and_old_inputs_and_fixes_status_and_self_drive(): void
    {
        $xssDest = "Gudang '; alert(1); //\nBarisBaru";
        $bookingPending = Booking::create([
            'booking_code' => 'BK-202612-XSS1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Pengiriman dokumen',
            'destination' => $xssDest,
            'start_time' => '2026-12-09 08:00:00',
            'end_time' => '2026-12-09 17:00:00',
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        $bookingRejected = Booking::create([
            'booking_code' => 'BK-202612-REJ1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vanJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Batal/Ditolak',
            'destination' => 'Bogor',
            'start_time' => '2026-12-10 09:00:00',
            'end_time' => '2026-12-10 12:00:00',
            'status' => Booking::STATUS_REJECTED,
            'rejection_reason' => 'Tidak disetujui',
        ]);

        // Kepala Divisi page menggunakan data-destination & tidak menyisipkan string mentah ke onclick
        $kadivPage = $this->actingAs($this->kadivOps)->get(route('division-head.approvals.index'));
        $kadivPage->assertOk();
        $kadivPage->assertDontSee("openHeadRejectModal('", false);
        $kadivPage->assertSee('onclick="openHeadRejectModal(this)"', false);
        $kadivPage->assertSee('data-destination="', false);

        // Admin page: tidak ada inline string interpolation, rejected row tidak menampilkan "Selesai"
        $bookingPending->update(['status' => Booking::STATUS_PENDING_ADMIN_APPROVAL]);
        $adminPage = $this->actingAs($this->adminJkt)->get(route('admin.dashboard'));
        $adminPage->assertOk();
        $adminPage->assertDontSee("openRejectModal('", false);
        $adminPage->assertSee('onclick="openRejectModal(this)"', false);
        $adminPage->assertSee('name="tab"', false);
        $adminPage->assertSee('name="_tab"', false);
        $adminPage->assertDontSee('<span class="xs subtle">Selesai</span>', false);

        // Driver page: rejected row menampilkan "Ditolak" dan bukan "Menunggu Approval"
        $bookingPending->update(['driver_id' => null]);
        $driverPage = $this->actingAs($this->driverUser)->get(route('driver.trips.index'));
        $driverPage->assertOk();
        $driverPage->assertSee('Ditolak');
        $driverPage->assertDontSee('Menunggu Approval');

        // Vehicle/Driver validation & POST redirects mempertahankan #vehicles
        $this->actingAs($this->adminJkt)
            ->from(route('admin.dashboard'))
            ->post(route('admin.vehicles.store'), [
                'plate_number' => '',
                'name' => 'Preserved Unit Name',
            ])
            ->assertRedirect(route('admin.dashboard').'#vehicles')
            ->assertSessionHasInput('name', 'Preserved Unit Name');

        $this->actingAs($this->adminJkt)
            ->from(route('admin.dashboard'))
            ->patch(route('admin.vehicles.status', $this->carJkt), ['status' => 'maintenance'])
            ->assertRedirect(route('admin.dashboard').'#vehicles');

        $this->actingAs($this->adminJkt)
            ->from(route('admin.dashboard'))
            ->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
                '_tab' => 'reports',
                'service_date' => '2026-12-08',
                'odometer_at_service' => 20100,
                'description' => 'Cek rutin',
                'cost' => 150000,
            ])
            ->assertRedirect(route('admin.dashboard').'#reports');

        // Employee portal memiliki data-default-name untuk revert Self-Drive
        $empPage = $this->actingAs($this->employeeJkt)->get(route('employee.bookings.index', [
            'start_time' => '2026-12-11T09:00',
            'end_time' => '2026-12-11T12:00',
        ]));
        $empPage->assertOk();
        $empPage->assertSee('data-default-name="Rina Pemohon"', false);
    }

    #[Test]
    public function serverless_asset_entrypoint_handles_head_and_rejects_missing_or_traversal_assets_with_404(): void
    {
        $apiIndex = base_path('api/index.php');

        $runEntrypoint = function (string $method, string $uri) use ($apiIndex): array {
            $script = sprintf(
                'http_response_code(200); $_SERVER["REQUEST_METHOD"]=%s; $_SERVER["REQUEST_URI"]=%s; ob_start(); register_shutdown_function(function(){ $body=ob_get_clean(); echo json_encode(["code"=>http_response_code(), "len"=>strlen($body)]); }); require %s;',
                var_export($method, true),
                var_export($uri, true),
                var_export($apiIndex, true)
            );
            $cmd = PHP_BINARY.' -r '.escapeshellarg($script);
            $output = shell_exec($cmd);

            return json_decode((string) $output, true) ?? [];
        };

        $getCss = $runEntrypoint('GET', '/assets/app.css?v=4');
        $this->assertSame(200, $getCss['code'] ?? null);
        $this->assertGreaterThan(1000, $getCss['len'] ?? 0);

        $headCss = $runEntrypoint('HEAD', '/assets/app.css?v=4');
        $this->assertSame(200, $headCss['code'] ?? null);
        $this->assertSame(0, $headCss['len'] ?? null);

        $missing = $runEntrypoint('GET', '/assets/tidak-ada.css');
        $this->assertSame(404, $missing['code'] ?? null);

        $traversal = $runEntrypoint('GET', '/assets/../.env');
        $this->assertSame(404, $traversal['code'] ?? null);
    }
}
