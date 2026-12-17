<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RoleCode;
use App\Enums\UserAccessAssignmentEventAction;
use App\Models\Company;
use App\Models\CompanyGroup;
use App\Models\Contract;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Module;
use App\Models\ModuleAction;
use App\Models\Role;
use App\Models\User;
use App\Services\Contracts\ContractManagementService;
use App\Services\Rbac\UserAccessAssignmentService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserModuleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_administrator_assigns_a_covered_module_and_its_own_actions(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $administrator = $this->companyUser(RoleCode::CompanyAdministrator, $company);
        $operator = $this->companyUser(RoleCode::OperationalUser, $company);
        $firstModule = Module::factory()->create();
        $secondModule = Module::factory()->create();
        $action = ModuleAction::factory()->for($firstModule)->create();
        $foreignAction = ModuleAction::factory()->for($secondModule)->create();
        $this->coverModules($root, $company, [$firstModule, $secondModule]);

        $this->actingAsWithCompanyContext($operator)
            ->get(route('modulo', $firstModule->code))
            ->assertForbidden();

        $this->actingAsWithCompanyContext($administrator)
            ->post(route('admin.companies.user-access.modules.assign', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $firstModule->getKey(),
            ]), ['reason' => 'Acceso operativo requerido'])
            ->assertRedirect();

        $access = app(UserAccessAssignmentService::class);
        $this->assertTrue($access->canUseModule($operator, (int) $firstModule->getKey()));
        $this->assertFalse($access->canUseAction($operator, (int) $action->getKey()));
        $this->actingAsWithCompanyContext($operator)
            ->get(route('modulo', $firstModule->code))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Inicio')
                ->where('moduleName', $firstModule->name)
                ->where('activeModule', $firstModule->code));

        $this->actingAsWithCompanyContext($administrator)
            ->post(route('admin.companies.user-access.actions.assign', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $firstModule->getKey(),
                'actionId' => $action->getKey(),
            ]), ['reason' => 'Acción solicitada'])
            ->assertRedirect();

        $this->assertTrue($access->canUseAction($operator, (int) $action->getKey()));

        $this->actingAsWithCompanyContext($administrator)
            ->postJson(route('admin.companies.user-access.actions.assign', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $firstModule->getKey(),
                'actionId' => $foreignAction->getKey(),
            ]), ['reason' => 'Acción de otro módulo'])
            ->assertNotFound();
    }

    public function test_uncovered_modules_cannot_be_assigned_and_company_access_page_shows_coverage(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $company = Company::factory()->create();
        $administrator = $this->companyUser(RoleCode::CompanyAdministrator, $company);
        $operator = $this->companyUser(RoleCode::OperationalUser, $company);
        $module = Module::factory()->create();

        $this->actingAsWithCompanyContext($administrator)
            ->postJson(route('admin.companies.user-access.modules.assign', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $module->getKey(),
            ]), ['reason' => 'Asignación sin contrato'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('module');

        $this->actingAsWithCompanyContext($administrator)
            ->get(route('admin.companies.user-access.index', $company->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Companies/UserAccess')
                ->where('canManage', true)
                ->where('coverage', []));

        $this->assertDatabaseCount('user_module_assignments', 0);
    }

    public function test_revocation_is_audited_and_renewal_requires_explicit_reconfirmation(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $administrator = $this->companyUser(RoleCode::CompanyAdministrator, $company);
        $operator = $this->companyUser(RoleCode::OperationalUser, $company);
        $module = Module::factory()->create();
        $action = ModuleAction::factory()->for($module)->create();
        $contract = $this->createContract(
            $root,
            $company,
            '2026-01-01 00:00:00',
            '2026-02-01 00:00:00',
        );
        $this->addDirectModule($root, $contract, $module);
        $route = route('admin.companies.user-access.modules.assign', [
            'companyId' => $company->getKey(),
            'userId' => $operator->getKey(),
            'moduleId' => $module->getKey(),
        ]);
        $access = app(UserAccessAssignmentService::class);

        $this->actingAsWithCompanyContext($administrator)->post($route, ['reason' => 'Acceso aprobado'])->assertRedirect();
        $this->assertTrue($access->canUseModule($operator, (int) $module->getKey()));

        $this->actingAsWithCompanyContext($administrator)
            ->patch(route('admin.companies.user-access.modules.revoke', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $module->getKey(),
            ]), ['reason' => 'Cambio de funciones'])
            ->assertRedirect();

        $this->assertFalse($access->canUseModule($operator, (int) $module->getKey()));
        $this->assertDatabaseHas('user_access_assignment_events', [
            'actor_user_id' => $administrator->getKey(),
            'target_user_id' => $operator->getKey(),
            'action' => UserAccessAssignmentEventAction::ModuleRevoked->value,
            'reason' => 'Cambio de funciones',
        ]);

        $this->actingAsWithCompanyContext($administrator)->post($route, ['reason' => 'Renovación de acceso'])->assertRedirect();
        $this->actingAsWithCompanyContext($administrator)
            ->post(route('admin.companies.user-access.actions.assign', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $module->getKey(),
                'actionId' => $action->getKey(),
            ]), ['reason' => 'Acción solicitada'])
            ->assertRedirect();
        $this->assertTrue($access->canUseAction($operator, (int) $action->getKey()));
        $this->travelTo('2026-02-01 00:00:00');
        $this->assertFalse($access->canUseModule($operator, (int) $module->getKey()));
        $this->assertFalse($access->canUseAction($operator, (int) $action->getKey()));

        $this->actingAsWithCompanyContext($root);
        $appContractService = app(ContractManagementService::class);
        $appContractService->renewContract(
            $root,
            (int) $contract->getKey(),
            '2026-02-02 00:00:00',
            '2026-03-02 00:00:00',
            'Renovación con interrupción',
        );

        $this->assertFalse($access->canUseModule($operator, (int) $module->getKey()));
        $this->travelTo('2026-02-02 00:00:00');
        $this->assertFalse($access->canUseModule($operator, (int) $module->getKey()));

        $this->actingAsWithCompanyContext($administrator)->post($route, ['reason' => 'Confirmación posterior a renovación'])->assertRedirect();

        $this->assertTrue($access->canUseModule($operator, (int) $module->getKey()));
        $this->assertFalse($access->canUseAction($operator, (int) $action->getKey()));
        $this->actingAsWithCompanyContext($administrator)
            ->post(route('admin.companies.user-access.actions.assign', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $module->getKey(),
                'actionId' => $action->getKey(),
            ]), ['reason' => 'Confirmación de acción posterior a renovación'])
            ->assertRedirect();
        $this->assertTrue($access->canUseAction($operator, (int) $action->getKey()));
    }

    public function test_company_administrator_cannot_manage_another_company_or_operational_users_self_manage(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $firstCompany = Company::factory()->create();
        $secondCompany = Company::factory()->create();
        $administrator = $this->companyUser(RoleCode::CompanyAdministrator, $firstCompany);
        $otherOperator = $this->companyUser(RoleCode::OperationalUser, $secondCompany);
        $whiteLabelUser = $this->companyUser(
            RoleCode::OperationalUser,
            $firstCompany,
            IdentityType::WhiteLabelEndUser,
        );
        $module = Module::factory()->create();

        $this->actingAsWithCompanyContext($administrator)
            ->postJson(route('admin.companies.user-access.modules.assign', [
                'companyId' => $secondCompany->getKey(),
                'userId' => $otherOperator->getKey(),
                'moduleId' => $module->getKey(),
            ]), ['reason' => 'Cruce de empresa'])
            ->assertNotFound();

        $this->actingAsWithCompanyContext($otherOperator)
            ->postJson(route('admin.companies.user-access.modules.assign', [
                'companyId' => $secondCompany->getKey(),
                'userId' => $otherOperator->getKey(),
                'moduleId' => $module->getKey(),
            ]), ['reason' => 'Autogestión no permitida'])
            ->assertForbidden();

        $this->actingAsWithCompanyContext($administrator)
            ->postJson(route('admin.companies.user-access.modules.assign', [
                'companyId' => $firstCompany->getKey(),
                'userId' => $whiteLabelUser->getKey(),
                'moduleId' => $module->getKey(),
            ]), ['reason' => 'Identidad incompatible'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user');

        $this->assertDatabaseCount('user_module_assignments', 0);
    }

    public function test_commercial_can_only_read_companies_in_its_portfolio_and_group_membership_does_not_inherit_coverage(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $support = $this->userWithRole(RoleCode::DataellaSupport);
        $company = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        $group = CompanyGroup::factory()->create();
        $company->companyGroups()->attach($group);
        $otherCompany->companyGroups()->attach($group);
        $this->grantCommercialScope($commercial, $company, $root);
        $operator = $this->companyUser(RoleCode::OperationalUser, $otherCompany);
        $module = Module::factory()->create();
        $this->coverModules($root, $company, [$module]);

        $this->actingAsWithCompanyContext($commercial)
            ->get(route('admin.companies.user-access.index', $company->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('canManage', false));

        $this->actingAsWithCompanyContext($commercial)
            ->get(route('admin.companies.user-access.index', $otherCompany->getKey()))
            ->assertNotFound();

        $this->actingAsWithCompanyContext($commercial)
            ->postJson(route('admin.companies.user-access.modules.assign', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $module->getKey(),
            ]), ['reason' => 'Intento comercial'])
            ->assertForbidden();

        $this->actingAsWithCompanyContext($support)
            ->postJson(route('admin.companies.user-access.modules.assign', [
                'companyId' => $company->getKey(),
                'userId' => $operator->getKey(),
                'moduleId' => $module->getKey(),
            ]), ['reason' => 'Permiso permanente no permitido'])
            ->assertForbidden();

        $this->assertFalse(app(UserAccessAssignmentService::class)->canUseModule(
            $operator,
            (int) $module->getKey(),
        ));
    }

    public function test_existing_identity_can_be_associated_explicitly_and_audited(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $company = Company::factory()->create();
        $administrator = $this->companyUser(RoleCode::CompanyAdministrator, $company);
        $unassociated = $this->companyUser(RoleCode::OperationalUser, null);

        $this->actingAsWithCompanyContext($administrator)
            ->post(route('admin.companies.user-access.users.associate', $company->getKey()), [
                'user_id' => $unassociated->getKey(),
                'reason' => 'Alta autorizada',
            ])
            ->assertRedirect();

        $this->assertSame((int) $company->getKey(), (int) $unassociated->refresh()->company_id);
        $this->assertDatabaseHas('user_access_assignment_events', [
            'actor_user_id' => $administrator->getKey(),
            'target_user_id' => $unassociated->getKey(),
            'action' => UserAccessAssignmentEventAction::CompanyUserAssociated->value,
            'reason' => 'Alta autorizada',
        ]);
    }

    /**
     * @param  list<Module>  $modules
     */
    private function coverModules(User $root, Company $company, array $modules): Contract
    {
        $contract = $this->createContract(
            $root,
            $company,
            '2026-01-01 00:00:00',
            '2027-01-01 00:00:00',
        );

        foreach ($modules as $module) {
            $this->addDirectModule($root, $contract, $module);
        }

        return $contract;
    }

    private function createContract(
        User $root,
        Company $company,
        string $startsAt,
        string $endsAt,
    ): Contract {
        return app(ContractManagementService::class)->createContract($root, (int) $company->getKey(), [
            'name' => 'Contrato de asignaciones',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => 'active',
        ]);
    }

    private function addDirectModule(User $root, Contract $contract, Module $module): void
    {
        $period = $contract->periods()->firstOrFail();
        app(ContractManagementService::class)->addDirectModule(
            $root,
            (int) $contract->getKey(),
            (int) $period->getKey(),
            (int) $module->getKey(),
            'Módulo de prueba',
        );
    }

    private function userWithRole(RoleCode $roleCode): User
    {
        return $this->companyUser($roleCode, null, IdentityType::DataellaEmployee);
    }

    private function companyUser(
        RoleCode $roleCode,
        ?Company $company,
        IdentityType $identityType = IdentityType::CompanyEmployee,
    ): User {
        $user = User::factory()->active()->create([
            'identity_type' => $identityType->value,
            'company_id' => $company?->getKey(),
        ]);
        $user->role()->associate(Role::query()->where('code', $roleCode->value)->firstOrFail());
        $user->save();

        return $user;
    }

    private function actingAsWithCompanyContext(User $user): static
    {
        $companyId = $user->identity_type === IdentityType::CompanyEmployee
            ? $user->company_id
            : null;

        return $this->withSession(['auth.company_id' => $companyId])
            ->actingAs($user);
    }

    private function grantCommercialScope(User $commercial, Company $company, User $root): void
    {
        DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $commercial->getKey(),
            'target_company_id' => $company->getKey(),
            'scope_type' => CompanyAccessScope::Commercial->value,
            'starts_at' => now()->subMinute(),
            'assigned_by_user_id' => $root->getKey(),
            'revoked_at' => null,
        ]);
    }
}
