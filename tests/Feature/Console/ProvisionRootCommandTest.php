<?php

namespace Tests\Feature\Console;

use App\Enums\IdentityType;
use App\Enums\RoleCode;
use App\Enums\UserAdministrationAuditAction;
use App\Enums\UserAdministrationAuditResult;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAdministrationAudit;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProvisionRootCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_interactive_provisioning_creates_and_audits_the_first_root_account(): void
    {
        $this->seed(RbacSeeder::class);

        $this->artisan('rbac:provision-root', ['--confirm' => true])
            ->expectsQuestion('Nombre de la primera persona administradora', 'Admin DATAella')
            ->expectsQuestion('Correo de la cuenta interna', 'root@example.test')
            ->expectsQuestion('Identificador de la persona operadora', 'release-operator-42')
            ->expectsQuestion('Contraseña inicial (mínimo 12 caracteres)', 'SecurePassword123!')
            ->expectsQuestion('Confirma la contraseña inicial', 'SecurePassword123!')
            ->expectsOutputToContain('La primera cuenta Root fue creada y el cambio quedó auditado.')
            ->assertExitCode(0);

        $user = User::query()->where('email', 'root@example.test')->sole();
        $rootRole = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $audit = UserAdministrationAudit::query()->sole();

        $this->assertSame(User::ACTIVE_STATE_ID, (int) $user->idEstado);
        $this->assertSame(IdentityType::DataellaEmployee, $user->identity_type);
        $this->assertSame($rootRole->getKey(), $user->role_id);
        $this->assertTrue(Hash::check('SecurePassword123!', $user->password));
        $this->assertSame('release-operator-42', $audit->actor_identifier);
        $this->assertSame($user->getKey(), $audit->target_user_id);
        $this->assertSame(UserAdministrationAuditAction::RootBootstrapped, $audit->action);
        $this->assertSame(UserAdministrationAuditResult::Succeeded, $audit->result);
        $this->assertSame('first_root_provisioned', $audit->reason);
    }

    public function test_provisioning_requires_explicit_confirmation_before_prompting(): void
    {
        $this->artisan('rbac:provision-root')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_provisioning_refuses_non_interactive_input_to_protect_the_password(): void
    {
        $this->seed(RbacSeeder::class);

        $this->artisan('rbac:provision-root', [
            '--confirm' => true,
            '--no-interaction' => true,
        ])
            ->expectsOutputToContain('Este comando requiere una terminal interactiva')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_provisioning_is_one_time_only(): void
    {
        $this->seed(RbacSeeder::class);
        $rootRole = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $existingRoot = User::factory()->active()->internal()->create([
            'role_id' => $rootRole->getKey(),
        ]);

        $this->artisan('rbac:provision-root', ['--confirm' => true])
            ->expectsOutputToContain('Root ya está inicializado; no se creó ningún usuario.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
        $this->assertModelExists($existingRoot);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_provisioning_rejects_mismatched_passwords_without_creating_an_account(): void
    {
        $this->seed(RbacSeeder::class);

        $this->artisan('rbac:provision-root', ['--confirm' => true])
            ->expectsQuestion('Nombre de la primera persona administradora', 'Admin DATAella')
            ->expectsQuestion('Correo de la cuenta interna', 'root@example.test')
            ->expectsQuestion('Identificador de la persona operadora', 'release-operator-42')
            ->expectsQuestion('Contraseña inicial (mínimo 12 caracteres)', 'SecurePassword123!')
            ->expectsQuestion('Confirma la contraseña inicial', 'DifferentPassword123!')
            ->expectsOutputToContain('Las contraseñas no coinciden.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_provisioning_rejects_a_short_password_without_creating_an_account(): void
    {
        $this->seed(RbacSeeder::class);

        $this->artisan('rbac:provision-root', ['--confirm' => true])
            ->expectsQuestion('Nombre de la primera persona administradora', 'Admin DATAella')
            ->expectsQuestion('Correo de la cuenta interna', 'root@example.test')
            ->expectsQuestion('Identificador de la persona operadora', 'release-operator-42')
            ->expectsQuestion('Contraseña inicial (mínimo 12 caracteres)', 'TooShort!')
            ->expectsQuestion('Confirma la contraseña inicial', 'TooShort!')
            ->expectsOutputToContain('La contraseña debe tener al menos 12 caracteres.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }
}
