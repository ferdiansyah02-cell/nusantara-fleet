<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSessionsTableExists;
use App\Models\Branch;
use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCase;

class LoginSessionReliabilityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function database_session_middleware_auto_creates_sessions_table_and_allows_login(): void
    {
        $branch = Branch::create([
            'code' => 'JKT',
            'name' => 'Kantor Pusat Jakarta',
            'city' => 'Jakarta',
            'timezone' => 'Asia/Jakarta',
        ]);
        $division = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);

        $user = User::create([
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'employee_code' => 'EMP-999',
            'name' => 'Pengguna Uji Sesi',
            'email' => 'sesi@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_EMPLOYEE,
            'is_active' => true,
        ]);

        Schema::dropIfExists('sessions');
        $this->assertFalse(Schema::hasTable('sessions'));

        $flag = new ReflectionProperty(EnsureSessionsTableExists::class, 'verified');
        $flag->setValue(null, false);

        config(['session.driver' => 'database']);

        $this->get(route('login'))->assertOk();
        $this->assertTrue(Schema::hasTable('sessions'));

        $this->post(route('login.attempt'), [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertRedirect(route('employee.bookings.index'));

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function expired_csrf_token_redirects_gracefully_back_to_login(): void
    {
        \Illuminate\Support\Facades\Route::middleware('web')->post('/_test-csrf-expired', function (): void {
            throw new \Illuminate\Session\TokenMismatchException('CSRF token mismatch.');
        });

        $response = $this->post('/_test-csrf-expired', [
            'email' => 'rina.wijaya@nusantaralogistik.co.id',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
    }

    #[Test]
    public function schema_auto_upgrade_service_enables_all_v2_demo_accounts_and_dashboards(): void
    {
        $ops = Division::create(['code' => 'OPS', 'name' => 'Operasional & Logistik']);
        $legacyAdmin = User::create([
            'division_id' => $ops->id,
            'employee_code' => 'ADM-001',
            'name' => 'Budi Santoso',
            'email' => 'admin@nusantaralogistik.co.id',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        app(\App\Services\SchemaAutoUpgradeService::class)->ensureUpgraded();

        $this->assertSame(5, Branch::query()->count());
        $this->assertNotNull($legacyAdmin->fresh()->branch_id);

        foreach ([
            'superadmin@nusantaralogistik.co.id' => route('admin.dashboard'),
            'admin@nusantaralogistik.co.id' => route('admin.dashboard'),
            'kadiv.ops@nusantaralogistik.co.id' => route('division-head.approvals.index'),
            'driver.jkt@nusantaralogistik.co.id' => route('driver.trips.index'),
        ] as $email => $expectedRoute) {
            $this->post(route('login.attempt'), [
                'email' => $email,
                'password' => 'password123',
            ])->assertRedirect($expectedRoute);

            $this->get($expectedRoute)->assertOk();
            $this->get('/')->assertRedirect($expectedRoute);
            $this->get(route('login'))->assertRedirect($expectedRoute);
            $this->post(route('logout'));
        }
    }
}
