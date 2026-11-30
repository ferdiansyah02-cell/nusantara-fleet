<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Division;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BookingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Division $opsDivision;
    private Division $itDivision;
    private User $admin;
    private User $employee;
    private Vehicle $vehicleA;
    private Vehicle $vehicleB;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 11, 10, 8, 0, 0));

        $this->opsDivision = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);
        $this->itDivision  = Division::create(['code' => 'ITD', 'name' => 'Teknologi Informasi']);

        $this->admin = User::create([
            'division_id'   => $this->opsDivision->id,
            'employee_code' => 'ADM-001',
            'name'          => 'Budi Santoso',
            'email'         => 'admin@nusantaralogistik.co.id',
            'password'      => 'password123',
            'role'          => User::ROLE_ADMIN,
            'is_active'     => true,
        ]);

        $this->employee = User::create([
            'division_id'   => $this->opsDivision->id,
            'employee_code' => 'EMP-001',
            'name'          => 'Rina Wijaya',
            'email'         => 'rina.wijaya@nusantaralogistik.co.id',
            'password'      => 'password123',
            'role'          => User::ROLE_EMPLOYEE,
            'is_active'     => true,
        ]);

        $this->vehicleA = Vehicle::create([
            'plate_number'     => 'B 1021 NLG',
            'name'             => 'Toyota Avanza 1.5 G',
            'type'             => 'mobil_dinas',
            'brand'            => 'Toyota',
            'year'             => 2023,
            'capacity'         => 7,
            'current_odometer' => 24500,
            'status'           => Vehicle::STATUS_AVAILABLE,
        ]);

        $this->vehicleB = Vehicle::create([
            'plate_number'     => 'B 9101 NLG',
            'name'             => 'Daihatsu Gran Max Blind Van',
            'type'             => 'van_logistik',
            'brand'            => 'Daihatsu',
            'year'             => 2023,
            'capacity'         => 2,
            'current_odometer' => 42150,
            'status'           => Vehicle::STATUS_AVAILABLE,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function employee_can_login_submit_booking_and_vehicle_disappears_from_same_slot(): void
    {
        $loginResponse = $this->post(route('login.attempt'), [
            'email'    => 'rina.wijaya@nusantaralogistik.co.id',
            'password' => 'password123',
        ]);
        $loginResponse->assertRedirect(route('employee.bookings.index'));
        $this->assertAuthenticatedAs($this->employee);

        $storeResponse = $this->post(route('employee.bookings.store'), [
            'vehicle_id'  => $this->vehicleA->id,
            'driver_name' => 'Rina Wijaya',
            'purpose'     => 'Kunjungan klien strategis',
            'destination' => 'SCBD Jakarta Selatan',
            'start_time'  => '2026-11-12 09:00:00',
            'end_time'    => '2026-11-12 14:00:00',
        ]);

        $storeResponse->assertRedirect(route('employee.bookings.index'));
        $storeResponse->assertSessionHas('success');

        $this->assertDatabaseHas('bookings', [
            'user_id'     => $this->employee->id,
            'vehicle_id'  => $this->vehicleA->id,
            'division_id' => $this->opsDivision->id,
            'status'      => Booking::STATUS_PENDING,
        ]);

        $availabilityResponse = $this->get(route('employee.bookings.index', [
            'start_time' => '2026-11-12 10:00:00',
            'end_time'   => '2026-11-12 13:00:00',
        ]));

        $availabilityResponse->assertOk();
        $availableVehicles = $availabilityResponse->viewData('availableVehicles');

        $this->assertFalse($availableVehicles->contains('id', $this->vehicleA->id));
        $this->assertTrue($availableVehicles->contains('id', $this->vehicleB->id));
    }

    #[Test]
    public function employee_is_forbidden_from_accessing_admin_dashboard_and_reports(): void
    {
        $this->actingAs($this->employee);

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.reports.export', ['month' => '2026-11']))->assertForbidden();
    }

    #[Test]
    public function admin_approving_booking_updates_division_and_utilization_reports_accurately(): void
    {
        $booking = Booking::create([
            'booking_code' => 'BK-202611-TEST01',
            'user_id'      => $this->employee->id,
            'vehicle_id'   => $this->vehicleA->id,
            'division_id'  => $this->opsDivision->id,
            'driver_name'  => 'Rina Wijaya',
            'purpose'      => 'Pengiriman dokumen tender',
            'destination'  => 'Cikarang',
            'start_time'   => '2026-11-12 09:00:00',
            'end_time'     => '2026-11-12 14:00:00',
            'status'       => Booking::STATUS_PENDING,
        ]);

        $this->actingAs($this->admin);

        $beforeResponse = $this->get(route('admin.dashboard', ['month' => '2026-11']));
        $opsBefore = collect($beforeResponse->viewData('divisionReport'))->firstWhere('division_code', 'OPS');
        $this->assertSame(0, $opsBefore['total_bookings']);

        $this->patch(route('admin.bookings.approve', $booking))->assertSessionHas('success');

        $afterResponse = $this->get(route('admin.dashboard', ['month' => '2026-11']));
        $divisionReport = collect($afterResponse->viewData('divisionReport'));
        $opsAfter = $divisionReport->firstWhere('division_code', 'OPS');
        $itAfter  = $divisionReport->firstWhere('division_code', 'ITD');

        $this->assertSame(1, $opsAfter['total_bookings']);
        $this->assertSame(5.0, $opsAfter['total_hours']);
        $this->assertSame(0, $itAfter['total_bookings']);

        $utilizationReport = collect($afterResponse->viewData('utilizationReport'));
        $vehicleAReport = $utilizationReport->firstWhere('plate_number', 'B 1021 NLG');
        $this->assertSame(2.27, $vehicleAReport['utilization_percent']);
    }
}
