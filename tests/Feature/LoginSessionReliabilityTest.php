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
}
