<?php

namespace Tests\Feature;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pruebas de vistas del portal DATAella.
 *
 * Con la autenticación real implementada, el portal (/) y los módulos
 * requieren un usuario autenticado. Se usa actingAs() para simular la sesión.
 */
class PortalViewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.otp_email_driver' => null]);
    }

    /**
     * Test que el portal principal responde correctamente con Inertia.
     */
    public function test_portal_home_screen_can_be_rendered(): void
    {
        $user = User::factory()->active()->create();
        $module = Module::factory()->create([
            'code' => 'proyectos-dataella',
            'name' => 'Proyectos Dataella',
        ]);
        $inactiveModule = Module::factory()->create([
            'code' => 'modulo-inactivo',
            'name' => 'Módulo inactivo',
            'status' => RecordStatus::Inactive->value,
        ]);

        $response = $this->actingAs($user)->get('/');

        $response->assertStatus(200);
        $response->assertSee('Dataella');
        $response->assertDontSee('Euroetika S.A.S.');
        $response->assertDontSee('Registro de demostración');
        $response->assertInertia(fn ($page) => $page
            ->component('Inicio')
            ->where('moduleCatalog.0.code', $inactiveModule->code)
            ->where('moduleCatalog.0.isActive', false)
            ->where('moduleCatalog.1.code', $module->code)
            ->where('moduleCatalog.1.isAvailable', false));
    }

    /**
     * Test que la pantalla de login responde correctamente con Inertia.
     */
    public function test_portal_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Dataella');
    }

    /**
     * Test que el logout redirige a la pantalla de login.
     */
    public function test_logout_redirects_to_login(): void
    {
        $user = User::factory()->active()->create();

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->get('/login')->assertOk();
    }

    public function test_module_routes_reject_unknown_modules_and_unassigned_identities(): void
    {
        $module = Module::factory()->create(['code' => 'proyectos-dataella']);
        $companyUser = User::factory()->active()->create([
            'identity_type' => IdentityType::CompanyEmployee->value,
        ]);
        $dataellaEmployee = User::factory()->active()->create([
            'identity_type' => IdentityType::DataellaEmployee->value,
        ]);

        $this->actingAs($companyUser)
            ->get(route('modulo', $module->code))
            ->assertForbidden();

        $this->actingAs($dataellaEmployee)
            ->get(route('modulo', $module->code))
            ->assertForbidden();

        $this->actingAs($dataellaEmployee)
            ->get(route('modulo', 'proyectos-configuracion'))
            ->assertForbidden();

        $this->actingAs($companyUser)
            ->get('/?modulo=proyectos-dataella')
            ->assertRedirect(route('modulo', $module->code));

        $this->actingAs($companyUser)
            ->get(route('modulo', 'unknown-module'))
            ->assertNotFound();

        $inactiveModule = Module::factory()->create([
            'code' => 'inactive-module',
            'status' => RecordStatus::Inactive->value,
        ]);
        $this->actingAs($companyUser)
            ->get(route('modulo', $inactiveModule->code))
            ->assertNotFound();

        $whiteLabelUser = User::factory()->active()->create([
            'identity_type' => IdentityType::WhiteLabelEndUser->value,
        ]);
        $this->actingAs($whiteLabelUser)
            ->get(route('modulo', $module->code))
            ->assertForbidden();
    }

    public function test_root_can_access_active_modules_without_company_assignments(): void
    {
        $this->seed(RbacSeeder::class);
        $rootRole = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $root = User::factory()->active()->create([
            'identity_type' => IdentityType::DataellaEmployee->value,
        ]);
        $root->role()->associate($rootRole);
        $root->save();

        $activeModule = Module::factory()->create([
            'name' => 'A active module',
            'code' => 'root-active-module',
        ]);
        $inactiveModule = Module::factory()->create([
            'name' => 'Z inactive module',
            'code' => 'root-inactive-module',
            'status' => RecordStatus::Inactive->value,
        ]);

        $this->actingAs($root)
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Inicio')
                ->where('moduleCatalog.0.code', $activeModule->code)
                ->where('moduleCatalog.0.isAvailable', true)
                ->where('moduleCatalog.1.code', $inactiveModule->code)
                ->where('moduleCatalog.1.isAvailable', false));

        $this->actingAs($root)
            ->get(route('modulo', $activeModule->code))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Inicio')
                ->where('activeModule', $activeModule->code));

        $this->actingAs($root)
            ->get(route('modulo', 'proyectos-configuracion'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Inicio')
                ->where('activeModule', 'proyectos-configuracion')
                ->where('moduleName', 'Proyectos Configuración'));

        $this->actingAs($root)
            ->get(route('modulo', $inactiveModule->code))
            ->assertNotFound();
    }
}
