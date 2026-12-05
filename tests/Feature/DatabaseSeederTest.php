<?php

namespace Tests\Feature;

use App\Models\BookingApproval;
use App\Models\Branch;
use App\Models\Driver;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function database_seeder_populates_five_branches_all_roles_drivers_and_maintenance_records(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(5, Branch::query()->count());
        $this->assertSame(12, Vehicle::query()->count());
        $this->assertSame(3, Driver::query()->count());
        $this->assertGreaterThanOrEqual(1, MaintenanceRecord::query()->count());
        $this->assertGreaterThanOrEqual(2, BookingApproval::query()->count());

        $this->assertDatabaseHas('users', ['role' => User::ROLE_SUPER_ADMIN]);
        $this->assertDatabaseHas('users', ['role' => User::ROLE_ADMIN]);
        $this->assertDatabaseHas('users', ['role' => User::ROLE_DIVISION_HEAD]);
        $this->assertDatabaseHas('users', ['role' => User::ROLE_DRIVER]);
        $this->assertDatabaseHas('users', ['role' => User::ROLE_EMPLOYEE]);

        // Pastikan seluruh halaman utama tiap role dapat dirender tanpa error
        $superAdmin = User::query()->where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();
        $kadiv = User::query()->where('role', User::ROLE_DIVISION_HEAD)->firstOrFail();
        $driver = User::query()->where('role', User::ROLE_DRIVER)->firstOrFail();
        $employee = User::query()->where('role', User::ROLE_EMPLOYEE)->firstOrFail();

        $this->actingAs($superAdmin)->get(route('admin.dashboard', ['month' => '2026-11']))->assertOk();
        $this->actingAs($kadiv)->get(route('division-head.approvals.index'))->assertOk();
        $this->actingAs($driver)->get(route('driver.trips.index'))->assertOk();
        $this->actingAs($employee)->get(route('employee.bookings.index'))->assertOk();
    }
}
