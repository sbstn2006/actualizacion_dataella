<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RoleCode;
use App\Enums\SupportAccessSessionEventAction;
use App\Models\Company;
use App\Models\Contract;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Module;
use App\Models\ModuleAction;
use App\Models\Role;
use App\Models\SupportAccessSession;
use App\Models\User;
use App\Services\Contracts\ContractManagementService;
use App\Services\Rbac\UserAccessAssignmentService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportAccessSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_support_access_is_scoped_audited_and_read_only(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $administrator = $this->companyUser(RoleCode::CompanyAdministrator, $company);
        $support = $this->userWithRole(RoleCode::DataellaSupport);
        $target = $this->companyUser(RoleCode::OperationalUser, $company);
        $module = Module::factory()->create();
        $action = ModuleAction::factory()->for($module)->create();
        $this->coverModule($root, $company, $module);
        $this->assignModuleAndAction($administrator, $company, $target, $module, $action);

        $this->actingAsWithCompanyContext($root)
            ->post(route('admin.companies.support-sessions.store', $company->getKey()), [
                'support_user_id' => $support->getKey(),
                'target_user_id' => $target->getKey(),
                'module_ids' => [$module->getKey()],
                'action_ids' => [$action->getKey()],
                'ticket_reference' => 'INC-4102',
                'reason' => 'Investigar una incidencia de lectura.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $session = SupportAccessSession::query()->latest('id')->firstOrFail();
        $this->assertSame('2026-01-15 13:00:00', $session->expires_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('support_access_session_modules', [
            'support_access_session_id' => $session->getKey(),
            'module_id' => $module->getKey(),
        ]);
        $this->assertDatabaseHas('support_access_session_actions', [
            'support_access_session_module_id' => $session->modules()->value('id'),
            'module_action_id' => $action->getKey(),
        ]);
        $this->assertDatabaseHas('support_access_session_events', [
            'support_access_session_id' => $session->getKey(),
            'actor_user_id' => $root->getKey(),
            'action' => SupportAccessSessionEventAction::Created->value,
        ]);

        $this->actingAsWithCompanyContext($root)
            ->get(route('admin.companies.support-sessions.index', $company->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sessions.0.status', 'active'));
        $this->actingAsWithCompanyContext($support)
            ->get(route('support.sessions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sessions.0.status', 'active'));

        $this->actingAsWithCompanyContext($support)
            ->get(route('support.sessions.modules.show', [
                'sessionId' => $session->getKey(),
                'moduleId' => $module->getKey(),
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Support/Sessions/Module')
                ->where('module.id', (int) $module->getKey())
                ->where('actions.0.id', (int) $action->getKey()));

        $this->assertDatabaseHas('support_access_session_events', [
            'support_access_session_id' => $session->getKey(),
            'actor_user_id' => $support->getKey(),
            'action' => SupportAccessSessionEventAction::ModuleAccessed->value,
        ]);
        $this->assertDatabaseCount('user_module_assignments', 1);
        $this->assertDatabaseCount('user_action_assignments', 1);
        $this->assertSame((int) $module->getKey(), app(UserAccessAssignmentService::class)
            ->effectiveAssignmentsFor($target, $company)[0]['id']);

        $this->actingAsWithCompanyContext($root)
            ->patch(route('admin.companies.support-sessions.revoke', [
                'companyId' => $company->getKey(),
                'sessionId' => $session->getKey(),
            ]), ['reason' => 'La incidencia fue resuelta.'])
            ->assertRedirect();
        $this->assertDatabaseHas('support_access_sessions', [
            'id' => $session->getKey(),
            'status' => 'revoked',
            'revoked_by_user_id' => $root->getKey(),
            'revocation_reason' => 'La incidencia fue resuelta.',
        ]);
        $this->actingAsWithCompanyContext($support)
            ->get(route('support.sessions.modules.show', [
                'sessionId' => $session->getKey(),
                'moduleId' => $module->getKey(),
            ]))
            ->assertForbidden();
    }

    public function test_uncovered_modules_foreign_actions_and_unauthorized_roles_cannot_start_support_access(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $administrator = $this->companyUser(RoleCode::CompanyAdministrator, $company);
        $support = $this->userWithRole(RoleCode::DataellaSupport);
        $target = $this->companyUser(RoleCode::OperationalUser, $company);
        $uncoveredModule = Module::factory()->create();
        $selectedModule = Module::factory()->create();
        $foreignModule = Module::factory()->create();
        $selectedAction = ModuleAction::factory()->for($selectedModule)->create();
        $foreignAction = ModuleAction::factory()->for($foreignModule)->create();
        $this->coverModule($root, $company, $selectedModule);
        $this->coverModule($root, $company, $foreignModule);
        $this->assignModuleAndAction($administrator, $company, $target, $selectedModule, $selectedAction);
        $this->assignModuleAndAction($administrator, $company, $target, $foreignModule, $foreignAction);
        $payload = [
            'support_user_id' => $support->getKey(),
            'target_user_id' => $target->getKey(),
            'module_ids' => [$uncoveredModule->getKey()],
            'ticket_reference' => 'INC-4103',
            'reason' => 'Prueba de alcance no válido.',
        ];

        $this->actingAsWithCompanyContext($root)
            ->postJson(route('admin.companies.support-sessions.store', $company->getKey()), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('module_ids');

        $payload['module_ids'] = [$selectedModule->getKey()];
        $payload['action_ids'] = [$foreignAction->getKey()];
        $this->actingAsWithCompanyContext($root)
            ->postJson(route('admin.companies.support-sessions.store', $company->getKey()), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('action_ids');

        $this->actingAsWithCompanyContext($administrator)
            ->get(route('admin.companies.support-sessions.index', $company->getKey()))
            ->assertForbidden();
        $this->actingAsWithCompanyContext($support)
            ->postJson(route('admin.companies.support-sessions.store', $company->getKey()), $payload)
            ->assertForbidden();

        $unauthorizedAdministrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $this->actingAsWithCompanyContext($unauthorizedAdministrator)
            ->get(route('admin.companies.support-sessions.index', $company->getKey()))
            ->assertNotFound();

        $payload['module_ids'] = [$selectedModule->getKey()];
        $payload['action_ids'] = [$selectedAction->getKey()];
        $this->actingAsWithCompanyContext($root)
            ->post(route('admin.companies.support-sessions.store', $company->getKey()), $payload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $session = SupportAccessSession::query()->latest('id')->firstOrFail();
        $this->travelTo('2026-01-15 13:00:00');
        $this->actingAsWithCompanyContext($support)
            ->get(route('support.sessions.modules.show', [
                'sessionId' => $session->getKey(),
                'moduleId' => $selectedModule->getKey(),
            ]))
            ->assertForbidden();

        $this->assertDatabaseHas('support_access_session_events', [
            'support_access_session_id' => $session->getKey(),
            'action' => SupportAccessSessionEventAction::AccessDenied->value,
            'reason' => 'La autorización temporal de soporte venció.',
        ]);
        $this->actingAsWithCompanyContext($support)
            ->patch(route('support.sessions.close', $session->getKey()), [
                'reason' => 'Trabajo concluido.',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('support_access_sessions', [
            'id' => $session->getKey(),
            'status' => 'revoked',
            'revoked_by_user_id' => $support->getKey(),
        ]);
    }

    public function test_dataella_administrator_scope_is_revalidated_for_active_support_sessions(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $company = Company::factory()->create();
        $companyAdministrator = $this->companyUser(RoleCode::CompanyAdministrator, $company);
        $support = $this->userWithRole(RoleCode::DataellaSupport);
        $target = $this->companyUser(RoleCode::OperationalUser, $company);
        $module = Module::factory()->create();
        $action = ModuleAction::factory()->for($module)->create();
        $this->coverModule($root, $company, $module);
        $this->assignModuleAndAction($companyAdministrator, $company, $target, $module, $action);
        $grant = DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $administrator->getKey(),
            'target_company_id' => $company->getKey(),
            'scope_type' => CompanyAccessScope::ClientAdministration->value,
            'starts_at' => now()->subMinute(),
            'assigned_by_user_id' => $root->getKey(),
        ]);

        $this->actingAsWithCompanyContext($administrator)
            ->post(route('admin.companies.support-sessions.store', $company->getKey()), [
                'support_user_id' => $support->getKey(),
                'target_user_id' => $target->getKey(),
                'module_ids' => [$module->getKey()],
                'action_ids' => [$action->getKey()],
                'ticket_reference' => 'INC-4105',
                'reason' => 'Diagnóstico autorizado dentro del alcance vigente.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $session = SupportAccessSession::query()->latest('id')->firstOrFail();

        $grant->forceFill([
            'revoked_at' => now(),
            'revoked_by_user_id' => $root->getKey(),
            'revocation_reason' => 'Fin del alcance administrativo.',
        ])->save();
        $this->actingAsWithCompanyContext($support)
            ->get(route('support.sessions.modules.show', [
                'sessionId' => $session->getKey(),
                'moduleId' => $module->getKey(),
            ]))
            ->assertForbidden();
        $this->actingAsWithCompanyContext($support)
            ->get(route('support.sessions.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sessions.0.status', 'invalid'));
    }

    public function test_support_sessions_enforce_tenant_isolation_and_do_not_restore_access_after_coverage_renewal(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        $support = $this->userWithRole(RoleCode::DataellaSupport);
        $otherSupport = $this->userWithRole(RoleCode::DataellaSupport);
        $target = $this->companyUser(RoleCode::OperationalUser, $company);
        $module = Module::factory()->create();
        $action = ModuleAction::factory()->for($module)->create();
        $contract = $this->coverModule($root, $company, $module, '2026-01-15 12:30:00');
        $administrator = $this->companyUser(RoleCode::CompanyAdministrator, $company);
        $this->assignModuleAndAction($administrator, $company, $target, $module, $action);

        $this->actingAsWithCompanyContext($root)
            ->post(route('admin.companies.support-sessions.store', $company->getKey()), [
                'support_user_id' => $support->getKey(),
                'target_user_id' => $target->getKey(),
                'module_ids' => [$module->getKey()],
                'action_ids' => [$action->getKey()],
                'ticket_reference' => 'INC-4104',
                'reason' => 'Verificar aislamiento de la empresa.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $session = SupportAccessSession::query()->latest('id')->firstOrFail();

        $this->actingAsWithCompanyContext($otherSupport)
            ->get(route('support.sessions.show', $session->getKey()))
            ->assertNotFound();
        $this->actingAsWithCompanyContext($root)
            ->get(route('admin.companies.support-sessions.index', $otherCompany->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sessions', []));

        $this->travelTo('2026-01-15 12:30:00');
        $this->actingAsWithCompanyContext($support)
            ->get(route('support.sessions.modules.show', [
                'sessionId' => $session->getKey(),
                'moduleId' => $module->getKey(),
            ]))
            ->assertForbidden();

        $this->assertDatabaseHas('support_access_session_events', [
            'support_access_session_id' => $session->getKey(),
            'action' => SupportAccessSessionEventAction::AccessDenied->value,
            'result' => 'denied',
        ]);

        app(ContractManagementService::class)->renewContract(
            $root,
            (int) $contract->getKey(),
            '2026-01-16 12:30:00',
            '2027-01-16 12:30:00',
            'Renovación tras interrupción.',
        );

        $this->assertFalse(app(UserAccessAssignmentService::class)->canUseModule($target, (int) $module->getKey()));
        $this->actingAsWithCompanyContext($root)
            ->getJson(route('admin.companies.support-sessions.scope', [
                'companyId' => $company->getKey(),
                'targetUserId' => $target->getKey(),
            ]))
            ->assertOk()
            ->assertJsonPath('modules', []);
    }

    private function coverModule(
        User $root,
        Company $company,
        Module $module,
        string $endsAt = '2027-01-15 12:00:00',
    ): Contract {
        $contract = app(ContractManagementService::class)->createContract($root, (int) $company->getKey(), [
            'name' => 'Contrato de soporte de prueba',
            'starts_at' => '2026-01-15 11:00:00',
            'ends_at' => $endsAt,
            'status' => 'active',
        ]);
        $period = $contract->periods()->firstOrFail();

        app(ContractManagementService::class)->addDirectModule(
            $root,
            (int) $contract->getKey(),
            (int) $period->getKey(),
            (int) $module->getKey(),
            'Cobertura para soporte temporal',
        );

        return $contract;
    }

    private function assignModuleAndAction(
        User $administrator,
        Company $company,
        User $target,
        Module $module,
        ModuleAction $action,
    ): void {
        $this->actingAsWithCompanyContext($administrator)
            ->post(route('admin.companies.user-access.modules.assign', [
                'companyId' => $company->getKey(),
                'userId' => $target->getKey(),
                'moduleId' => $module->getKey(),
            ]), ['reason' => 'Asignación para soporte'])
            ->assertRedirect();
        $this->actingAsWithCompanyContext($administrator)
            ->post(route('admin.companies.user-access.actions.assign', [
                'companyId' => $company->getKey(),
                'userId' => $target->getKey(),
                'moduleId' => $module->getKey(),
                'actionId' => $action->getKey(),
            ]), ['reason' => 'Acción autorizada para soporte'])
            ->assertRedirect();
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
}
