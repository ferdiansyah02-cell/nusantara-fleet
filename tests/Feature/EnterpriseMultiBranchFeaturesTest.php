<?php

namespace Tests\Feature;

use App\Contracts\NotificationChannelInterface;
use App\Models\Booking;
use App\Models\BookingApproval;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EnterpriseMultiBranchFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $jktBranch;
    private Branch $bdgBranch;
    private Division $opsDivision;
    private Division $finDivision;
    private User $superAdmin;
    private User $adminJkt;
    private User $adminBdg;
    private User $kadivOpsJkt;
    private User $kadivFinJkt;
    private User $employeeJkt;
    private User $driverUserB1;
    private User $driverUserA;
    private Driver $driverB1;
    private Driver $driverA;
    private Vehicle $carJkt;
    private Vehicle $vanJkt;
    private Vehicle $carBdg;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 5, 8, 0, 0));

        (new BranchSeeder())->run();

        $this->jktBranch = Branch::query()->where('code', 'JKT')->firstOrFail();
        $this->bdgBranch = Branch::query()->where('code', 'BDG')->firstOrFail();

        $this->opsDivision = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);
        $this->finDivision = Division::create(['code' => 'FIN', 'name' => 'Keuangan & Umum']);

        $this->superAdmin = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'SUP-100',
            'name' => 'Super Admin Nasional',
            'email' => 'super@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_SUPER_ADMIN,
            'phone' => '081200000100',
            'is_active' => true,
        ]);

        $this->adminJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-101',
            'name' => 'Admin Jakarta',
            'email' => 'admin.jkt@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'phone' => '081200000101',
            'is_active' => true,
        ]);

        $this->adminBdg = User::create([
            'branch_id' => $this->bdgBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'ADM-102',
            'name' => 'Admin Bandung',
            'email' => 'admin.bdg@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'phone' => '081200000102',
            'is_active' => true,
        ]);

        $this->kadivOpsJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'HD-101',
            'name' => 'Kepala Divisi OPS',
            'email' => 'kadiv.ops@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'phone' => '081200000103',
            'is_active' => true,
        ]);

        $this->kadivFinJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->finDivision->id,
            'employee_code' => 'HD-102',
            'name' => 'Kepala Divisi FIN',
            'email' => 'kadiv.fin@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DIVISION_HEAD,
            'is_active' => true,
        ]);

        $this->employeeJkt = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'EMP-101',
            'name' => 'Karyawan Jakarta',
            'email' => 'emp.jkt@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'phone' => '081200000104',
            'is_active' => true,
        ]);

        $this->driverUserB1 = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-101',
            'name' => 'Slamet Driver B1',
            'email' => 'drv.b1@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'phone' => '081200000105',
            'is_active' => true,
        ]);

        $this->driverUserA = User::create([
            'branch_id' => $this->jktBranch->id,
            'division_id' => $this->opsDivision->id,
            'employee_code' => 'DRV-102',
            'name' => 'Andi Driver A',
            'email' => 'drv.a@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_DRIVER,
            'is_active' => true,
        ]);

        $this->driverB1 = Driver::create([
            'user_id' => $this->driverUserB1->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-B1-0001',
            'license_type' => Driver::LICENSE_SIM_B1,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->driverA = Driver::create([
            'user_id' => $this->driverUserA->id,
            'branch_id' => $this->jktBranch->id,
            'license_number' => 'SIM-A-0002',
            'license_type' => Driver::LICENSE_SIM_A,
            'license_expiry' => '2028-12-31',
            'status' => Driver::STATUS_AVAILABLE,
        ]);

        $this->carJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 1111 NLG',
            'name' => 'Toyota Innova Zenix',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Toyota',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 20500,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'stnk_expiry' => '2026-12-20',
            'insurance_expiry' => '2027-08-01',
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->vanJkt = Vehicle::create([
            'branch_id' => $this->jktBranch->id,
            'plate_number' => 'B 9222 NLG',
            'name' => 'Isuzu Traga Box',
            'type' => Vehicle::TYPE_VAN_LOGISTIK,
            'brand' => 'Isuzu',
            'year' => 2024,
            'capacity' => 3,
            'current_odometer' => 15000,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'stnk_expiry' => '2027-10-01',
            'kir_expiry' => '2027-06-01',
            'insurance_expiry' => '2027-10-01',
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->carBdg = Vehicle::create([
            'branch_id' => $this->bdgBranch->id,
            'plate_number' => 'D 1333 NLG',
            'name' => 'Mitsubishi Xpander',
            'type' => Vehicle::TYPE_MOBIL_DINAS,
            'brand' => 'Mitsubishi',
            'year' => 2024,
            'capacity' => 7,
            'current_odometer' => 12000,
            'last_service_odometer' => 10000,
            'service_interval_km' => 10000,
            'stnk_expiry' => '2027-10-01',
            'insurance_expiry' => '2027-10-01',
            'status' => Vehicle::STATUS_AVAILABLE,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function branch_scoping_isolates_employees_and_branch_admins_while_super_admin_compares_all_branches(): void
    {
        $this->assertSame(5, Branch::query()->count());

        $this->actingAs($this->employeeJkt);

        $searchRes = $this->get(route('employee.bookings.index', [
            'start_time' => '2026-12-07 09:00:00',
            'end_time' => '2026-12-07 12:00:00',
        ]));
        $searchRes->assertOk();
        $available = $searchRes->viewData('availableVehicles');

        $this->assertTrue($available->contains('id', $this->carJkt->id));
        $this->assertFalse($available->contains('id', $this->carBdg->id));

        // Employee Jakarta tidak dapat meminjam kendaraan Cabang Bandung
        $crossBranchPost = $this->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carBdg->id,
            'driver_name' => 'Karyawan Jakarta',
            'purpose' => 'Uji lintas cabang',
            'destination' => 'Bandung',
            'start_time' => '2026-12-07 09:00:00',
            'end_time' => '2026-12-07 12:00:00',
        ]);
        $crossBranchPost->assertSessionHasErrors('booking');

        // Booking valid di Jakarta tidak boleh disetujui oleh Admin Bandung
        $this->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carJkt->id,
            'driver_name' => 'Karyawan Jakarta',
            'purpose' => 'Rapat koordinasi',
            'destination' => 'Kuningan Jakarta',
            'start_time' => '2026-12-07 09:00:00',
            'end_time' => '2026-12-07 12:00:00',
        ])->assertSessionHas('success');

        $jktBooking = Booking::query()->firstOrFail();

        $this->actingAs($this->adminBdg)
            ->patch(route('admin.bookings.approve', $jktBooking))
            ->assertSessionHasErrors('admin');

        // Super Admin dapat memantau seluruh 5 cabang dan memfilter per cabang
        $this->actingAs($this->superAdmin);
        $superDash = $this->get(route('admin.dashboard', ['month' => '2026-12']));
        $superDash->assertOk();
        $this->assertCount(5, $superDash->viewData('branchComparisonReport'));
        $this->assertCount(3, $superDash->viewData('vehicles'));

        $filteredDash = $this->get(route('admin.dashboard', [
            'month' => '2026-12',
            'branch_id' => $this->bdgBranch->id,
        ]));
        $filteredDash->assertOk();
        $this->assertCount(1, $filteredDash->viewData('vehicles'));
    }

    #[Test]
    public function booking_over_six_hours_requires_division_head_approval_before_admin_approval(): void
    {
        $this->actingAs($this->employeeJkt);

        // Durasi 9 jam (08:00 - 17:00) -> wajib melalui Kepala Divisi
        $this->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carJkt->id,
            'driver_name' => 'Karyawan Jakarta',
            'purpose' => 'Audit gudang Cikarang seharian',
            'destination' => 'Cikarang',
            'start_time' => '2026-12-08 08:00:00',
            'end_time' => '2026-12-08 17:00:00',
        ])->assertSessionHas('success');

        $booking = Booking::query()->firstOrFail();
        $this->assertSame(Booking::STATUS_PENDING_HEAD_APPROVAL, $booking->status);

        // Admin tidak bisa lompat menyetujui sebelum Kepala Divisi
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHasErrors('admin');

        // Kepala Divisi dari divisi berbeda (FIN) ditolak menyetujui pengajuan OPS
        $this->actingAs($this->kadivFinJkt)
            ->patch(route('division-head.approvals.approve', $booking), ['notes' => 'Bukan divisi saya'])
            ->assertSessionHasErrors('approval');

        // Kepala Divisi OPS menyetujui tahap 1
        $this->actingAs($this->kadivOpsJkt);
        $this->get(route('division-head.approvals.index'))
            ->assertOk()
            ->assertSee($booking->booking_code);

        $this->patch(route('division-head.approvals.approve', $booking), [
            'notes' => 'Disetujui untuk audit gudang',
        ])->assertSessionHas('success');

        $this->assertSame(Booking::STATUS_PENDING_ADMIN_APPROVAL, $booking->fresh()->status);
        $this->assertDatabaseHas('booking_approvals', [
            'booking_id' => $booking->id,
            'approver_id' => $this->kadivOpsJkt->id,
            'level' => BookingApproval::LEVEL_DIVISION_HEAD,
            'decision' => BookingApproval::DECISION_APPROVED,
        ]);

        // Admin Cabang Jakarta menyetujui tahap akhir
        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking), ['notes' => 'Unit siap'])
            ->assertSessionHas('success');

        $this->assertSame(Booking::STATUS_APPROVED, $booking->fresh()->status);
        $this->assertDatabaseHas('booking_approvals', [
            'booking_id' => $booking->id,
            'approver_id' => $this->adminJkt->id,
            'level' => BookingApproval::LEVEL_ADMIN,
            'decision' => BookingApproval::DECISION_APPROVED,
        ]);
    }

    #[Test]
    public function driver_pool_prevents_driver_double_booking_expired_license_and_incompatible_license_type(): void
    {
        $this->actingAs($this->employeeJkt);

        // 1. SIM_A ditolak untuk van_logistik (minimal SIM_B1)
        $this->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->vanJkt->id,
            'driver_id' => $this->driverA->id,
            'purpose' => 'Kirim kargo logistik',
            'destination' => 'Tanjung Priok',
            'start_time' => '2026-12-09 09:00:00',
            'end_time' => '2026-12-09 13:00:00',
        ])->assertSessionHasErrors('booking');

        // 2. SIM_B1 berhasil untuk van_logistik
        $this->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->vanJkt->id,
            'driver_id' => $this->driverB1->id,
            'purpose' => 'Kirim kargo logistik',
            'destination' => 'Tanjung Priok',
            'start_time' => '2026-12-09 09:00:00',
            'end_time' => '2026-12-09 13:00:00',
        ])->assertSessionHas('success');

        // 3. Anti-overlap ganda: kendaraan berbeda (carJkt), namun pengemudi sama (driverB1) di jam beririsan -> DITOLAK
        $this->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driverB1->id,
            'purpose' => 'Jemput tamu direksi',
            'destination' => 'Bandara Soekarno-Hatta',
            'start_time' => '2026-12-09 10:00:00',
            'end_time' => '2026-12-09 12:00:00',
        ])->assertSessionHasErrors('booking');

        // 4. SIM kedaluwarsa sebelum end_time -> DITOLAK
        $this->driverA->update(['license_expiry' => '2026-12-08']);
        $this->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carJkt->id,
            'driver_id' => $this->driverA->id,
            'purpose' => 'Rapat klien',
            'destination' => 'Sudirman',
            'start_time' => '2026-12-09 14:00:00',
            'end_time' => '2026-12-09 17:00:00',
        ])->assertSessionHasErrors('booking');
    }

    #[Test]
    public function driver_portal_allows_assigned_driver_to_check_out_and_check_in_with_operational_costs(): void
    {
        $this->actingAs($this->employeeJkt)->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->vanJkt->id,
            'driver_id' => $this->driverB1->id,
            'purpose' => 'Distribusi paket hub timur',
            'destination' => 'Pulogadung',
            'start_time' => '2026-12-06 09:00:00',
            'end_time' => '2026-12-06 13:00:00',
        ])->assertSessionHas('success');

        $booking = Booking::query()->firstOrFail();

        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHas('success');

        // Login sebagai pengemudi -> redirect ke /driver/trips
        $this->post(route('logout'));
        $this->post(route('login.attempt'), [
            'email' => 'drv.b1@nusantaralogistik.co.id',
            'password' => 'password123',
        ])->assertRedirect(route('driver.trips.index'));

        $this->get(route('driver.trips.index'))
            ->assertOk()
            ->assertSee($booking->booking_code);

        // Check-out catat KM awal
        $this->post(route('driver.trips.checkout', $booking), [
            'start_odometer' => 15000,
            'notes' => 'Unit siap berangkat',
        ])->assertSessionHas('success');

        $this->assertSame(Driver::STATUS_ON_DUTY, $this->driverB1->fresh()->status);

        // Check-in catat KM akhir & biaya perjalanan
        $this->post(route('driver.trips.checkin', $booking), [
            'end_odometer' => 15080,
            'fuel_level' => 'three_quarters',
            'condition_status' => 'good',
            'fuel_cost' => 120000,
            'toll_cost' => 40000,
            'other_cost' => 0,
            'notes' => 'Pengiriman selesai tepat waktu',
        ])->assertSessionHas('success');

        $this->assertSame(Booking::STATUS_COMPLETED, $booking->fresh()->status);
        $this->assertSame(15080, $this->vanJkt->fresh()->current_odometer);
        $this->assertSame(Driver::STATUS_AVAILABLE, $this->driverB1->fresh()->status);
    }

    #[Test]
    public function admin_dashboard_flags_service_overdue_and_expiring_documents_and_clears_after_maintenance(): void
    {
        $this->actingAs($this->adminJkt);

        // carJkt memiliki odometer 20500, last_service 10000 (selisih 10500 >= 10000) & STNK 2026-12-20 (15 hari lagi)
        $dashBefore = $this->get(route('admin.dashboard', ['month' => '2026-12']));
        $dashBefore->assertOk();
        $alertsBefore = $dashBefore->viewData('maintenanceAlerts');

        $carAlert = $alertsBefore->firstWhere('vehicle_id', $this->carJkt->id);
        $this->assertNotNull($carAlert);
        $this->assertTrue($carAlert['is_service_due']);
        $this->assertNotEmpty($carAlert['expiring_documents']);

        // Catat servis berkala pada KM 20500 -> is_service_due menjadi false
        $this->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
            'service_date' => '2026-12-05',
            'odometer_at_service' => 20500,
            'description' => 'Servis berkala 20.000 km',
            'cost' => 800000,
            'restore_available' => 1,
        ])->assertSessionHas('success');

        $this->assertSame(20500, $this->carJkt->fresh()->last_service_odometer);
        $this->assertFalse($this->carJkt->fresh()->isServiceDue());
    }

    #[Test]
    public function notifications_and_return_reminder_command_work_end_to_end(): void
    {
        $sentGatewayMessages = [];
        $this->app->bind(NotificationChannelInterface::class, function () use (&$sentGatewayMessages) {
            return new class($sentGatewayMessages) implements NotificationChannelInterface
            {
                /** @param array<int, array<string, mixed>> $bag */
                public function __construct(private array &$bag)
                {
                }

                public function send(User $recipient, string $title, string $message, array $metadata = []): bool
                {
                    $this->bag[] = ['email' => $recipient->email, 'title' => $title];

                    return true;
                }
            };
        });

        $this->actingAs($this->employeeJkt)->post(route('employee.bookings.store'), [
            'vehicle_id' => $this->carJkt->id,
            'driver_name' => 'Karyawan Jakarta',
            'purpose' => 'Kunjungan mitra',
            'destination' => 'Kemayoran',
            'start_time' => '2026-12-05 09:00:00',
            'end_time' => '2026-12-05 11:00:00',
        ])->assertSessionHas('success');

        $booking = Booking::query()->firstOrFail();

        // Admin Jakarta menerima notifikasi database pengajuan baru & WhatsApp gateway terpanggil
        $this->assertGreaterThan(0, $this->adminJkt->unreadNotifications()->count());
        $this->assertNotEmpty($sentGatewayMessages);

        $this->actingAs($this->adminJkt)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertSessionHas('success');

        // Pemohon menerima notifikasi persetujuan
        $this->assertGreaterThan(0, $this->employeeJkt->unreadNotifications()->count());

        // Majukan waktu ke 20 menit sebelum end_time (10:40:00) -> jalankan scheduler pengingat
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 40, 0));
        $unreadBeforeReminder = $this->employeeJkt->unreadNotifications()->count();

        $this->artisan('app:send-return-reminders');

        $this->assertNotNull($booking->fresh()->return_reminder_sent_at);
        $this->assertSame($unreadBeforeReminder + 1, $this->employeeJkt->fresh()->unreadNotifications()->count());

        // Eksekusi ulang command bersifat idempoten (tidak mengirim duplikat)
        $this->artisan('app:send-return-reminders');
        $this->assertSame($unreadBeforeReminder + 1, $this->employeeJkt->fresh()->unreadNotifications()->count());

        // Tandai semua notifikasi dibaca
        $this->actingAs($this->employeeJkt)
            ->post(route('notifications.read-all'))
            ->assertSessionHas('success');
        $this->assertSame(0, $this->employeeJkt->fresh()->unreadNotifications()->count());
    }

    #[Test]
    public function cost_per_km_aggregates_trip_and_maintenance_costs_and_exports_csv_safely(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202612-COST01',
            'branch_id' => $this->jktBranch->id,
            'user_id' => $this->employeeJkt->id,
            'vehicle_id' => $this->carJkt->id,
            'division_id' => $this->opsDivision->id,
            'driver_name' => 'Karyawan Jakarta',
            'purpose' => 'Dinas korporat',
            'destination' => 'Bogor',
            'start_time' => '2026-12-06 08:00:00',
            'end_time' => '2026-12-06 14:00:00',
            'status' => Booking::STATUS_APPROVED,
            'approved_by' => $this->adminJkt->id,
            'approved_at' => '2026-12-05 10:00:00',
        ]);

        $this->actingAs($this->adminJkt);

        // Jarak = 20600 - 20500 = 100 km; biaya operasional = 150.000 + 50.000 + 0 = 200.000
        $this->post(route('admin.bookings.return', $booking), [
            'end_odometer' => 20600,
            'fuel_level' => 'full',
            'condition_status' => 'good',
            'fuel_cost' => 150000,
            'toll_cost' => 50000,
            'other_cost' => 0,
        ])->assertSessionHas('success');

        // Biaya perawatan = 300.000 -> total biaya unit = 500.000 / 100 km = Rp 5.000 / KM
        $this->post(route('admin.vehicles.maintenance.store', $this->carJkt), [
            'service_date' => '2026-12-06',
            'odometer_at_service' => 20600,
            'description' => 'Ganti oli mesin',
            'cost' => 300000,
        ])->assertSessionHas('success');

        $dash = $this->get(route('admin.dashboard', ['month' => '2026-12']));
        $dash->assertOk();

        $opsRow = collect($dash->viewData('divisionReport'))->firstWhere('division_code', 'OPS');
        $this->assertSame(100, $opsRow['total_distance_km']);
        $this->assertSame(200000.0, $opsRow['total_operational_cost']);
        $this->assertSame(2000.0, $opsRow['cost_per_km']);

        $carRow = collect($dash->viewData('utilizationReport'))->firstWhere('plate_number', 'B 1111 NLG');
        $this->assertSame(500000.0, $carRow['total_cost']);
        $this->assertSame(5000.0, $carRow['cost_per_km']);
        $this->assertSame('Kandidat Relokasi Cabang', $carRow['recommendation']);

        $csvResponse = $this->get(route('admin.reports.export', ['month' => '2026-12']));
        $csvResponse->assertOk();
        $this->assertStringContainsString('Cost per KM', $csvResponse->streamedContent());
    }
}
