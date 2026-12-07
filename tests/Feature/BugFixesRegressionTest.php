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

class BugFixesRegressionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $jktBranch;
    private Division $opsDivision;
    private User $superAdmin;
    private User $adminJkt;
    private User $kadivOps;
    private User $employeeJkt;
    private User $driverUser;
    private Driver $driver;
    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 5, 8, 0, 0));

        (new BranchSeeder())->run();
        $this->jktBranch = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->opsDivision = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);

        $this->superAdmin = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'SUP-200',
            'name' => 'Super Admin Test',
            'email' => 'super.test@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->adminJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-200',
            'name' => 'Admin JKT Test',
            'email' => 'admin.test@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->kadivOps = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'HD-200',
            'name' => 'Kadiv OPS Test',
            'email' => 'kadiv.test@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'is_active' => true,
        ]);

        $this->employeeJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-200',
            'name' => 'Karyawan Test',
            'email' => 'emp.test@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        $this->driverUser = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-200',
            'name' => 'Driver Test',
            'email' => 'drv.test@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driver = Driver::create([
            'user_id' => $this->driverUser->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-B1-TEST',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->vehicle = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 2000 NLG',
            'name' => 'Toyota Avanza Test',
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
    public function schema_auto_upgrade_returns_false_when_core_tables_are_absent_and_seeder_handles_existing_divisions(): void
    {
        $service = app(SchemaAutoUpgradeService::class);
        $this->assertTrue($service->ensureUpgraded());

        // Reset user/vehicle/booking data while preserving pre-seeded OPS division
        Booking::query()->delete();
        Driver::query()->delete();
        Vehicle::query()->delete();
        User::query()->delete();
        (new DatabaseSeeder())->run();
        $this->assertGreaterThan(0, User::query()->count());

        Schema::dropIfExists('booking_approvals');
        Schema::dropIfExists('vehicle_logs');
        Schema::dropIfExists('maintenance_records');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('users');
        Schema::dropIfExists('divisions');

        $this->assertFalse($service->ensureUpgraded());
    }

    #[Test]
    public function invalid_query_parameters_on_admin_employee_and_csv_endpoints_do_not_crash(): void
    {
        $this->actingAs($this->superAdmin);

        foreach (['', 'invalid', '2026-13', '2026-00', '2026-12-01'] as $badMonth) {
            $this->get(route('admin.dashboard', ['month' => $badMonth, 'branch_id' => '0']))
                ->assertOk()
                ->assertViewHas('selectedMonth', '2026-12')
                ->assertViewHas('selectedBranchId', null);

            $this->get(route('admin.reports.export', ['month' => $badMonth, 'branch_id' => 'abc']))
                ->assertOk();
        }

        $this->actingAs($this->employeeJkt);
        $empResponse = $this->get(route('employee.bookings.index', [
            'start_time' => 'bukan-tanggal',
            'end_time' => '2026-12-07 12:00:00',
        ]));

        $empResponse->assertOk();
        $this->assertNotEmpty($empResponse->viewData('availabilityError'));
        $empResponse->assertSee('value="2026-12-07T12:00"', false);

        // Array query parameter tidak menyebabkan TypeError / HTTP 500
        $arrayParamRes = $this->get(route('employee.bookings.index', [
            'start_time' => ['2026-12-07'],
            'end_time' => '2026-12-07 12:00:00',
        ]));
        $arrayParamRes->assertOk();

        // Format spasi pada query parameter tetap dinormalisasi ke format datetime-local
        $spaceResponse = $this->get(route('employee.bookings.index', [
            'start_time' => '2026-12-07 09:00:00',
            'end_time' => '2026-12-07 12:00:00',
        ]));
        $spaceResponse->assertOk();
        $spaceResponse->assertSee('value="2026-12-07T09:00"', false);
        $spaceResponse->assertSee('value="2026-12-07T12:00"', false);
    }

    #[Test]
    public function numeric_upper_bounds_reject_odometer_and_decimal_cost_overflows(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-MAX1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji batas numerik',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-07 09:00:00',
            'end_time' => '2026-12-07 12:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $this->actingAs($this->adminJkt);

        $this->post(route('admin.vehicles.maintenance.store', $this->vehicle), [
            'service_date' => '2026-12-05',
            'odometer_at_service' => 5000000000,
            'description' => 'Overflow odo',
            'cost' => 10000000000.00,
        ])->assertSessionHasErrors(['odometer_at_service', 'cost']);

        $this->post(route('admin.bookings.return', $booking), [
            'end_odometer' => 5000000000,
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'fuel_cost' => 10000000000.00,
        ])->assertSessionHasErrors(['end_odometer', 'fuel_cost']);

        $this->actingAs($this->driverUser);
        $this->post(route('driver.trips.checkout', $booking), [
            'start_odometer' => 5000000000,
        ])->assertSessionHasErrors(['start_odometer']);

        $this->post(route('driver.trips.checkin', $booking), [
            'end_odometer' => 5000000000,
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'toll_cost' => 10000000000.00,
        ])->assertSessionHasErrors(['end_odometer', 'toll_cost']);
    }

    #[Test]
    public function admin_cannot_approve_booking_when_vehicle_becomes_unavailable_or_driver_becomes_inactive_or_expired(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-GUARD1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji validasi saat approval',
            'destination' => 'Bekasi',
            'start_time' => '2026-12-07 09:00:00',
            'end_time' => '2026-12-07 12:00:00',
            'status' => Booking::STATUS_PENDING,
        ]);

        // 1. Kendaraan masuk maintenance sebelum approval
        $this->vehicle->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        // 2. Kendaraan kembali available, namun akun user pengemudi dinonaktifkan
        $this->vehicle->update(['status' => Vehicle::STATUS_AVAILABLE]);
        $this->driverUser->update(['is_active' => false]);

        $availableDrivers = app(BookingService::class)->getAvailableDrivers(
            Carbon::parse('2026-12-07 09:00:00'),
            Carbon::parse('2026-12-07 12:00:00'),
            $this->jktBranch->id
        );
        $this->assertFalse($availableDrivers->contains('id', $this->driver->id));

        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');

        // 3. Pengemudi aktif kembali, namun SIM kedaluwarsa sebelum jadwal berakhir
        $this->driverUser->update(['is_active' => true]);
        $this->driver->update(['license_expiry' => '2026-12-06']);
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');

        // 4. Semua valid -> approval berhasil
        $this->driver->update(['license_expiry' => '2028-12-31']);
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHas('success');
        $this->assertSame(Booking::STATUS_APPROVED, $booking->fresh()->status);
    }

    #[Test]
    public function maintenance_log_records_pre_service_odometer_and_returns_never_regress_odometer(): void
    {
        $this->actingAs($this->adminJkt);

        // Odometer saat ini 10.000, servis dicatat pada 10.500 -> odometer_start harus 10.000, odometer_end 10.500
        $this->post(route('admin.vehicles.maintenance.store', $this->vehicle), [
            'service_date' => '2026-12-05',
            'odometer_at_service' => 10500,
            'description' => 'Servis 10.000 km',
            'cost' => 650000,
        ])->assertSessionHas('success');

        $maintLog = VehicleLog::query()
            ->where('vehicle_id', $this->vehicle->id)
            ->where('log_type', 'maintenance')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(10000, $maintLog->odometer_start);
        $this->assertSame(10500, $maintLog->odometer_end);
        $this->assertSame(10500, $this->vehicle->fresh()->current_odometer);

        // Uji out-of-order return tidak memundurkan current_odometer kendaraan
        $earlierBooking = Booking::create([
            'booking_code' => 'BK-202612-ODO1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Perjalanan 1',
            'destination' => 'Depok',
            'start_time' => '2026-12-05 09:00:00',
            'end_time' => '2026-12-05 11:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        VehicleLog::create([
            'vehicle_id' => $this->vehicle->id,
            'booking_id' => $earlierBooking->id,
            'recorded_by' => $this->driverUser->id,
            'log_type' => 'checked_out',
            'odometer_start' => 10200,
            'logged_at' => Carbon::now(),
        ]);

        // Kendaraan sudah berada di 10.500, namun trip lama dikembalikan pada 10.300 -> current_odometer tetap 10.500
        $this->post(route('admin.bookings.return', $earlierBooking), [
            'end_odometer' => 10300,
            'fuel_level' => 'full',
            'condition_status' => 'good',
        ])->assertSessionHas('success');

        $this->assertSame(10500, $this->vehicle->fresh()->current_odometer);
    }

    #[Test]
    public function pool_driver_booking_uses_canonical_driver_name_and_checkout_checkin_guards_hold(): void
    {
        // Meskipun payload membawa driver_name milik karyawan (mis. jika JS tidak memperbarui input),
        // createBooking harus mencatat nama pengemudi pool resmi.
        $this->actingAs($this->employeeJkt)
            ->post(route('employee.bookings.store'), [
                'vehicle_id' => $this->vehicle->id,
                'driver_id' => $this->driver->id,
                'driver_name' => $this->employeeJkt->name,
                'purpose' => 'Pengiriman dokumen',
                'destination' => 'Jakarta Selatan',
                'start_time' => '2026-12-07 09:00:00',
                'end_time' => '2026-12-07 12:00:00',
            ])
            ->assertSessionHas('success');

        $booking = Booking::query()->firstOrFail();
        $this->assertSame($this->driverUser->name, $booking->driver_name);

        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHas('success');

        // Kendaraan dalam maintenance tidak boleh di-check-out
        $this->vehicle->update(['status' => Vehicle::STATUS_MAINTENANCE]);
        $this->actingAs($this->driverUser)
            ->post(route('driver.trips.checkout', $booking), [
                'start_odometer' => 10000,
            ])
            ->assertSessionHasErrors('driver');
        $this->vehicle->update(['status' => Vehicle::STATUS_AVAILABLE]);

        // Driver berstatus inactive tidak dapat memulai perjalanan baru (check-out)
        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $this->post(route('driver.trips.checkout', $booking), [
            'start_odometer' => 10000,
        ])->assertSessionHasErrors('driver');

        // Aktifkan kembali untuk check-out, lalu nonaktifkan di tengah perjalanan -> check-in tidak boleh mengaktifkan ulang driver
        $this->driver->update(['status' => Driver::STATUS_AVAILABLE]);
        $this->post(route('driver.trips.checkout', $booking), [
            'start_odometer' => 10000,
        ])->assertSessionHas('success');
        $this->assertSame(Driver::STATUS_ON_DUTY, $this->driver->fresh()->status);

        $this->driver->update(['status' => Driver::STATUS_INACTIVE]);
        $this->post(route('driver.trips.checkin', $booking), [
            'end_odometer' => 10050,
            'fuel_level' => 'three_quarters',
            'condition_status' => 'good',
        ])->assertSessionHas('success');

        $this->assertSame(Booking::STATUS_COMPLETED, $booking->fresh()->status);
        $this->assertSame(Driver::STATUS_INACTIVE, $this->driver->fresh()->status);
    }

    #[Test]
    public function notification_bell_badge_counts_unread_accurately_even_when_top_ten_are_already_read(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-NOTIF',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Uji notifikasi',
            'destination' => 'Jakarta',
            'start_time' => '2026-12-07 09:00:00',
            'end_time' => '2026-12-07 11:00:00',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Kirim 12 notifikasi; 2 notifikasi paling lama dibiarkan unread, 10 terbaru ditandai sudah dibaca
        for ($i = 1; $i <= 12; $i++) {
            Carbon::setTestNow(Carbon::create(2026, 12, 5, 8, $i, 0));
            $this->employeeJkt->notify(new BookingStatusNotification(
                $booking,
                'submitted',
                "Notif #{$i}",
                "Pesan notifikasi ke-{$i}"
            ));
        }

        $latestTenIds = $this->employeeJkt->notifications()
            ->latest()
            ->limit(10)
            ->pluck('id');

        $this->employeeJkt->notifications()
            ->whereIn('id', $latestTenIds)
            ->update(['read_at' => Carbon::now()]);

        $response = $this->actingAs($this->employeeJkt)
            ->get(route('employee.bookings.index'));

        $response->assertOk();
        $response->assertSee('2 belum dibaca');
        $response->assertSee('Tandai Semua');
    }

    #[Test]
    public function return_reminder_command_continues_after_notification_channel_exception(): void
    {
        $this->app->bind(NotificationChannelInterface::class, function () {
            return new class implements NotificationChannelInterface
            {
                public function send(User $recipient, string $title, string $message, array $metadata = []): bool
                {
                    if ($recipient->email === 'emp.test@nusantaralogistik.co.id') {
                        throw new RuntimeException('Simulated gateway outage');
                    }

                    return true;
                }
            };
        });

        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 40, 0));

        $booking = Booking::create([
            'booking_code' => 'BK-202612-REM1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Uji reminder resilien',
            'destination' => 'Tangerang',
            'start_time' => '2026-12-05 08:00:00',
            'end_time' => '2026-12-05 11:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $exitCode = $this->artisan('app:send-return-reminders');
        $this->assertSame(0, $exitCode);

        $this->assertNotNull($booking->fresh()->return_reminder_sent_at);
        // Driver masih menerima notifikasi pengingat meskipun kanal ke pemohon sempat gagal
        $this->assertSame(1, $this->driverUser->fresh()->unreadNotifications()->count());

        $this->actingAs($this->driverUser)
            ->post(route('notifications.read-all'))
            ->assertSessionHas('success');
        $this->assertSame(0, $this->driverUser->fresh()->unreadNotifications()->count());
    }

    #[Test]
    public function vehicle_and_driver_forms_preserve_vehicles_tab_and_old_input_and_escape_xss_in_modals(): void
    {
        $this->actingAs($this->adminJkt);

        // Duplikasi plate_number gagal validasi -> redirect ke #vehicles dengan old input
        $failedVehicle = $this->from(route('admin.dashboard'))
            ->post(route('admin.vehicles.store'), [
                'plate_number' => 'B 2000 NLG',
                'name' => 'Unit Duplikat',
                'type' => 'mobil_dinas',
                'brand' => 'Toyota',
                'year' => 2025,
                'capacity' => 7,
                'current_odometer' => 100,
            ]);

        $failedVehicle->assertRedirect(route('admin.dashboard').'#vehicles');
        $failedVehicle->assertSessionHasInput('name', 'Unit Duplikat');

        // Gagal validasi status kendaraan -> redirect kembali ke #vehicles
        $failedStatus = $this->from(route('admin.dashboard'))
            ->patch(route('admin.vehicles.status', $this->vehicle), [
                'status' => 'bogus_status',
            ]);
        $failedStatus->assertRedirect(route('admin.dashboard').'#vehicles');

        // Sukses tambah unit -> redirect ke #vehicles
        $okVehicle = $this->from(route('admin.dashboard'))
            ->post(route('admin.vehicles.store'), [
                'plate_number' => 'B 3000 NLG',
                'name' => 'Honda HR-V',
                'type' => 'mobil_dinas',
                'brand' => 'Honda',
                'year' => 2025,
                'capacity' => 5,
                'current_odometer' => 0,
            ]);
        $okVehicle->assertRedirect(route('admin.dashboard').'#vehicles');

        // Pengajuan dengan karakter berbahaya pada tujuan & jadwal lintas hari tidak merusak HTML / UI
        $xssDestination = 'Gudang "Utama" onclick="alert(1)" <script>';
        Booking::create([
            'booking_code' => 'BK-202612-XSS1',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Audit',
            'destination' => $xssDestination,
            'start_time' => '2026-12-08 08:00:00',
            'end_time' => '2026-12-08 17:00:00',
            'status' => Booking::STATUS_PENDING_HEAD_APPROVAL,
        ]);

        Booking::create([
            'booking_code' => 'BK-202612-XSS2',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => $this->employeeJkt->name,
            'purpose' => 'Audit',
            'destination' => $xssDestination,
            'start_time' => '2026-12-09 09:00:00',
            'end_time' => '2026-12-09 11:00:00',
            'status' => Booking::STATUS_PENDING,
        ]);

        // Perjalanan lintas hari di portal pengemudi harus menampilkan tanggal mulai dan tanggal selesai
        Booking::create([
            'booking_code' => 'BK-202612-MULTI',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->vehicle->id,
            'division_id' => $this->opsDivision->id,
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driverUser->name,
            'purpose' => 'Pengiriman antar kota',
            'destination' => 'Bandung',
            'start_time' => '2026-12-10 08:00:00',
            'end_time' => '2026-12-11 17:00:00',
            'status' => Booking::STATUS_APPROVED,
        ]);

        $adminView = $this->actingAs($this->adminJkt)->get(route('admin.dashboard', ['tab' => 'vehicles']));
        $adminView->assertOk();
        $adminView->assertDontSee('onclick="alert(1)"', false);
        $adminView->assertSee('data-destination="Gudang &quot;Utama&quot; onclick=&quot;alert(1)&quot; &lt;script&gt;"', false);

        $kadivView = $this->actingAs($this->kadivOps)->get(route('division-head.approvals.index'));
        $kadivView->assertOk();
        $kadivView->assertDontSee('onclick="alert(1)"', false);
        $kadivView->assertSee('data-destination="Gudang &quot;Utama&quot; onclick=&quot;alert(1)&quot; &lt;script&gt;"', false);

        $driverView = $this->actingAs($this->driverUser)->get(route('driver.trips.index'));
        $driverView->assertOk();
        $driverView->assertSee('10 Dec, 08:00 – 11 Dec, 17:00');
    }
}
