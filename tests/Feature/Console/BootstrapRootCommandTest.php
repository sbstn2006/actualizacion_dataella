<?php

namespace Tests\Feature\Console;

use App\Enums\IdentityType;
use App\Enums\RoleCode;
use App\Enums\UserAdministrationAuditAction;
use App\Enums\UserAdministrationAuditResult;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAdministrationAudit;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class BootstrapRootCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_bootstrap_assigns_first_root_and_audits_operator_and_target(): void
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->active()->create();

        $this->artisan('rbac:bootstrap-root', [
            'email' => $user->email,
            'operator' => 'release-operator-42',
            '--confirm' => true,
        ])->assertExitCode(0);

        $rootRole = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $audit = UserAdministrationAudit::query()->sole();
        $user->refresh();

        $this->assertSame($rootRole->getKey(), $user->role_id);
        $this->assertSame(IdentityType::DataellaEmployee, $user->identity_type);
        $this->assertSame('release-operator-42', $audit->actor_identifier);
        $this->assertNull($audit->actor_user_id);
        $this->assertSame($user->getKey(), $audit->target_user_id);
        $this->assertSame(UserAdministrationAuditAction::RootBootstrapped, $audit->action);
        $this->assertSame($rootRole->getKey(), $audit->new_role_id);
        $this->assertSame(IdentityType::DataellaEmployee->value, $audit->new_identity_type);
        $this->assertSame(UserAdministrationAuditResult::Succeeded, $audit->result);
        $this->assertSame('first_root_bootstrapped', $audit->reason);
        $this->assertNotNull($audit->created_at);
    }

    public function test_bootstrap_selects_the_internal_account_when_a_company_user_shares_its_email(): void
    {
        $this->seed(RbacSeeder::class);
        $internalUser = User::factory()->active()->create([
            'email' => 'shared@example.test',
        ]);
        $company = Company::factory()->create();
        $companyUser = User::factory()->active()->create([
            'email' => 'shared@example.test',
            'company_id' => $company->getKey(),
            'identity_type' => IdentityType::CompanyEmployee,
        ]);

        $this->artisan('rbac:bootstrap-root', [
            'email' => 'shared@example.test',
            'operator' => 'release-operator-42',
            '--confirm' => true,
        ])->assertExitCode(0);

        $this->assertSame(
            RoleCode::Root->value,
            $internalUser->refresh()->role()->value('code'),
        );
        $this->assertNull($companyUser->refresh()->role_id);
    }

    public function test_bootstrap_requires_explicit_confirmation_and_does_not_change_the_account(): void
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->active()->create();

        $this->artisan('rbac:bootstrap-root', [
            'email' => $user->email,
            'operator' => 'release-operator-42',
        ])->assertExitCode(1);

        $this->assertNull($user->refresh()->role_id);
        $this->assertNull($user->identity_type);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_bootstrap_is_one_time_only(): void
    {
        $this->seed(RbacSeeder::class);
        $firstUser = User::factory()->active()->create();
        $secondUser = User::factory()->active()->create();

        $this->artisan('rbac:bootstrap-root', [
            'email' => $firstUser->email,
            'operator' => 'release-operator-42',
            '--confirm' => true,
        ])->assertExitCode(0);

        $this->artisan('rbac:bootstrap-root', [
            'email' => $secondUser->email,
            'operator' => 'release-operator-43',
            '--confirm' => true,
        ])->assertExitCode(1);

        $this->assertNull($secondUser->refresh()->role_id);
        $this->assertDatabaseCount('user_administration_audits', 1);
    }

    public function test_bootstrap_rejects_inactive_assigned_or_company_scoped_accounts(): void
    {
        $this->seed(RbacSeeder::class);
        $inactiveUser = User::factory()->create();
        $assignedUser = User::factory()->active()->create();
        $assignedUser->role()->associate(Role::query()->where('code', RoleCode::OperationalUser->value)->firstOrFail());
        $assignedUser->save();
        $companyAssignedUser = User::factory()->active()->create([
            'company_id' => Company::factory()->create()->getKey(),
        ]);

        foreach ([$inactiveUser, $assignedUser, $companyAssignedUser] as $user) {
            $this->artisan('rbac:bootstrap-root', [
                'email' => $user->email,
                'operator' => 'release-operator-42',
                '--confirm' => true,
            ])->assertExitCode(1);
        }

        $this->assertNull($inactiveUser->refresh()->role_id);
        $this->assertNull($inactiveUser->identity_type);
        $this->assertSame(RoleCode::OperationalUser->value, $assignedUser->refresh()->role->code);
        $this->assertNull($companyAssignedUser->refresh()->role_id);
        $this->assertNull($companyAssignedUser->identity_type);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_bootstrap_rolls_back_role_and_identity_if_audit_recording_fails(): void
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->active()->create();

        UserAdministrationAudit::creating(static function (UserAdministrationAudit $audit): void {
            throw new RuntimeException('Simulated audit persistence failure.');
        });

        try {
            $this->artisan('rbac:bootstrap-root', [
                'email' => $user->email,
                'operator' => 'release-operator-42',
                '--confirm' => true,
            ]);
            $this->fail('The audit failure should abort the Root bootstrap.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated audit persistence failure.', $exception->getMessage());
        } finally {
            UserAdministrationAudit::flushEventListeners();
        }

        $this->assertNull($user->refresh()->role_id);
        $this->assertNull($user->identity_type);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }
}
