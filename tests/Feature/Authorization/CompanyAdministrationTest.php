<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\CompanyAdministrationAuditAction;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\CompanyAdministrationAudit;
use App\Models\CompanyGroup;
use App\Models\CompanyRole;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Role;
use App\Models\SystemPermission;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CompanyAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_can_create_and_consult_a_company_with_audit(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);

        $this->actingAs($root)
            ->post(route('admin.companies.store'), [
                'name' => 'Acme Example',
                'nit' => '900373913',
                'dv' => '4',
                'country' => 'Colombia',
                'city' => 'Bogotá',
                'address' => 'Calle 1 # 2-3',
                'phone' => '+57 601 555 0100',
                'website' => 'https://acme.example',
                'prefix' => 'ACM',
                'notes' => 'Cuenta de pruebas',
                'commercial_status' => 'lead',
                'reason' => 'Alta inicial',
            ])
            ->assertRedirect();

        $company = Company::query()->where('name', 'Acme Example')->firstOrFail();
        $createAudit = CompanyAdministrationAudit::query()
            ->where('action', CompanyAdministrationAuditAction::CompanyCreated->value)
            ->sole();

        $this->assertSame(RecordStatus::Active, $company->status);
        $this->assertSame('900373913', $company->nit);
        $this->assertSame('4', $company->dv);
        $this->assertSame('Colombia', $company->country);
        $this->assertSame('Bogotá', $company->city);
        $this->assertSame('Calle 1 # 2-3', $company->address);
        $this->assertSame('+57 601 555 0100', $company->phone);
        $this->assertSame('https://acme.example', $company->website);
        $this->assertSame('ACM', $company->prefix);
        $this->assertSame('Cuenta de pruebas', $company->notes);
        $this->assertSame('lead', $company->commercial_status);
        $this->assertSame('4', $createAudit->metadata['dv']);
        $this->assertSame($root->getKey(), $createAudit->actor_user_id);
        $this->assertSame($company->getKey(), $createAudit->company_id);
        $this->assertSame('Alta inicial', $createAudit->reason);

        $this->actingAs($root)
            ->get(route('admin.companies.show', $company->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Companies/Show')
                ->where('company.id', $company->getKey())
                ->where('company.name', 'Acme Example'));

        $viewAudit = CompanyAdministrationAudit::query()
            ->where('action', CompanyAdministrationAuditAction::CompanyViewed->value)
            ->sole();

        $this->assertSame($root->getKey(), $viewAudit->actor_user_id);
        $this->assertSame($company->getKey(), $viewAudit->company_id);
    }

    public function test_company_user_creation_populates_the_legacy_company_id_when_present(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();

        Schema::table('users', function (Blueprint $table): void {
            $table->integer('idEmpresa')->nullable();
        });

        $companyRole = CompanyRole::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Empleado',
            'status' => RecordStatus::Active,
            'created_by_user_id' => $root->getKey(),
        ]);

        $this->actingAs($root)
            ->post(route('admin.companies.users.store', $company->getKey()), [
                'name' => 'Usuario de empresa',
                'email' => 'usuario@empresa.example',
                'password' => 'SecurePassword123!',
                'password_confirmation' => 'SecurePassword123!',
                'company_role_id' => $companyRole->getKey(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'El usuario fue creado y recibió los accesos del rol seleccionado.');

        $this->assertDatabaseHas('users', [
            'email' => 'usuario@empresa.example',
            'idEmpresa' => $company->getKey(),
            'company_id' => $company->getKey(),
            'identity_type' => IdentityType::CompanyEmployee->value,
        ]);
    }

    public function test_company_nit_can_be_omitted_but_a_dv_cannot_be_submitted_alone(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);

        $this->actingAs($root)
            ->post(route('admin.companies.store'), [
                'name' => 'Company Without NIT',
                'nit' => '',
                'dv' => '',
            ])
            ->assertRedirect();

        $company = Company::query()->where('name', 'Company Without NIT')->firstOrFail();
        $this->assertNull($company->nit);
        $this->assertNull($company->dv);

        $this->actingAs($root)
            ->postJson(route('admin.companies.store'), [
                'name' => 'Company With DV Only',
                'dv' => '4',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('dv');

        $this->assertDatabaseMissing('companies', ['name' => 'Company With DV Only']);
    }

    public function test_company_creation_rejects_an_incorrect_nit_verification_digit(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);

        $this->actingAs($root)
            ->postJson(route('admin.companies.store'), [
                'name' => 'Invalid DV Company',
                'nit' => '900373913',
                'dv' => '5',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'dv' => 'El dígito de verificación no corresponde al NIT.',
            ]);

        $this->assertDatabaseMissing('companies', ['name' => 'Invalid DV Company']);
    }

    public function test_company_email_addresses_continue_to_sync_on_create_and_update(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $service = $this->app->make(CompanyAdministrationService::class);

        $company = $service->createCompany($root, [
            'name' => 'Email Sync Company',
            'emails' => [
                ['email' => 'first@example.test', 'is_primary' => true],
            ],
        ]);
        $this->assertSame(['first@example.test'], $company->emails->pluck('email')->all());

        $updatedCompany = $service->updateCompany($root, (int) $company->getKey(), [
            'name' => 'Email Sync Company',
            'emails' => [
                ['email' => 'second@example.test', 'is_primary' => true],
            ],
        ]);

        $this->assertSame(['second@example.test'], $updatedCompany->emails->pluck('email')->all());
        $this->assertDatabaseMissing('company_emails', [
            'company_id' => $company->getKey(),
            'email' => 'first@example.test',
        ]);
        $this->assertDatabaseHas('company_emails', [
            'company_id' => $company->getKey(),
            'email' => 'second@example.test',
            'is_primary' => true,
        ]);
    }

    public function test_clearing_company_nit_also_clears_its_verification_digit(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create([
            'nit' => '900373913',
            'dv' => '4',
        ]);

        $this->actingAs($root)
            ->put(route('admin.companies.update', $company->getKey()), [
                'name' => $company->name,
                'nit' => '',
                'dv' => '',
            ])
            ->assertRedirect();

        $this->assertNull($company->refresh()->nit);
        $this->assertNull($company->dv);
    }

    public function test_administrator_can_manage_an_assigned_company_and_assign_a_commercial_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $clientAdministrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create([
            'name' => 'Assigned Company',
            'nit' => '900373913',
            'dv' => '4',
        ]);
        $this->grant(
            $administrator,
            $company,
            CompanyAccessScope::ClientAdministration,
            $root,
        );

        $this->actingAs($administrator)
            ->put(route('admin.companies.update', $company->getKey()), [
                'name' => 'Updated Company',
                'nit' => '900373913',
                'dv' => '4',
                'country' => 'Colombia',
                'city' => 'Medellín',
                'address' => 'Carrera 10 # 20-30',
                'phone' => '+57 604 555 0100',
                'website' => 'https://updated.example',
                'prefix' => 'UPD',
                'notes' => 'Datos actualizados',
                'commercial_status' => 'lead',
                'reason' => 'Cambio de razón comercial',
            ])
            ->assertRedirect();

        $this->actingAs($administrator)
            ->post(route('admin.companies.access-grants.store', $company->getKey()), [
                'user_id' => $commercial->getKey(),
                'scope_type' => CompanyAccessScope::Commercial->value,
                'starts_at' => now()->subMinute()->format('Y-m-d\TH:i'),
                'expires_at' => null,
                'reason' => 'Asignación de cartera',
                'role_id' => $this->role(RoleCode::Root)->getKey(),
                'identity_type' => IdentityType::WhiteLabelEndUser->value,
            ])
            ->assertRedirect();

        $this->actingAs($administrator)
            ->post(route('admin.companies.access-grants.store', $company->getKey()), [
                'user_id' => $clientAdministrator->getKey(),
                'scope_type' => CompanyAccessScope::ClientAdministration->value,
                'starts_at' => now()->subMinute()->toIso8601String(),
                'reason' => 'Delegación administrativa',
            ])
            ->assertRedirect();

        $grant = DataellaCompanyAccessGrant::query()
            ->where('actor_user_id', $commercial->getKey())
            ->sole();
        $assignmentAudit = CompanyAdministrationAudit::query()
            ->where('action', CompanyAdministrationAuditAction::AccessAssigned->value)
            ->where('target_user_id', $commercial->getKey())
            ->sole();

        $this->assertSame('Updated Company', $company->refresh()->name);
        $this->assertSame('900373913', $company->nit);
        $this->assertSame('4', $company->dv);
        $this->assertSame('Colombia', $company->country);
        $this->assertSame('Medellín', $company->city);
        $this->assertSame('Carrera 10 # 20-30', $company->address);
        $this->assertSame('+57 604 555 0100', $company->phone);
        $this->assertSame('https://updated.example', $company->website);
        $this->assertSame('UPD', $company->prefix);
        $this->assertSame('Datos actualizados', $company->notes);
        $this->assertSame('lead', $company->commercial_status);
        $updateAudit = CompanyAdministrationAudit::query()
            ->where('action', CompanyAdministrationAuditAction::CompanyUpdated->value)
            ->firstOrFail();
        $this->assertSame('4', $updateAudit->metadata['previous']['dv']);
        $this->assertSame('4', $updateAudit->metadata['new']['dv']);
        $this->assertSame($commercial->getKey(), $grant->actor_user_id);
        $this->assertSame(CompanyAccessScope::Commercial, $grant->scope_type);
        $this->assertDatabaseCount('dataella_company_access_grants', 3);
        $this->assertSame(RoleCode::DataellaCommercial->value, $commercial->refresh()->role->code);
        $this->assertSame(IdentityType::DataellaEmployee, $commercial->identity_type);
        $this->assertSame($administrator->getKey(), $assignmentAudit->actor_user_id);
        $this->assertSame($commercial->getKey(), $assignmentAudit->target_user_id);
        $this->assertSame('Asignación de cartera', $assignmentAudit->reason);
        $this->assertDatabaseHas('dataella_company_access_grants', [
            'actor_user_id' => $clientAdministrator->getKey(),
            'target_company_id' => $company->getKey(),
            'scope_type' => CompanyAccessScope::ClientAdministration->value,
        ]);
        $this->assertDatabaseCount('dataella_company_access_grants', 3);
        $this->assertDatabaseCount('company_administration_audits', 3);
    }

    public function test_repeating_an_active_scope_assignment_does_not_create_duplicates(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create();
        $payload = [
            'user_id' => $commercial->getKey(),
            'scope_type' => CompanyAccessScope::Commercial->value,
            'starts_at' => now()->subMinute()->toIso8601String(),
            'reason' => 'Asignación',
        ];

        $this->actingAs($root)
            ->post(route('admin.companies.access-grants.store', $company->getKey()), $payload)
            ->assertRedirect();
        $this->actingAs($root)
            ->post(route('admin.companies.access-grants.store', $company->getKey()), $payload)
            ->assertRedirect();

        $this->assertDatabaseCount('dataella_company_access_grants', 1);
        $this->assertDatabaseCount('company_administration_audits', 2);
        $this->assertDatabaseHas('company_administration_audits', [
            'action' => CompanyAdministrationAuditAction::AccessAssigned->value,
            'result' => 'unchanged',
        ]);
    }

    public function test_root_can_assign_client_administration_scope_to_another_administrator(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $company = Company::factory()->create();

        $this->actingAs($root)
            ->post(route('admin.companies.access-grants.store', $company->getKey()), [
                'user_id' => $administrator->getKey(),
                'scope_type' => CompanyAccessScope::ClientAdministration->value,
                'starts_at' => now()->subMinute()->toIso8601String(),
                'reason' => 'Alta de administrador',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('dataella_company_access_grants', [
            'actor_user_id' => $administrator->getKey(),
            'target_company_id' => $company->getKey(),
            'scope_type' => CompanyAccessScope::ClientAdministration->value,
        ]);
        $this->assertDatabaseHas('company_administration_audits', [
            'actor_user_id' => $root->getKey(),
            'target_user_id' => $administrator->getKey(),
            'company_id' => $company->getKey(),
            'scope_type' => CompanyAccessScope::ClientAdministration->value,
            'action' => CompanyAdministrationAuditAction::AccessAssigned->value,
        ]);
    }

    public function test_administrator_can_change_company_status_with_auditing(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $company = Company::factory()->create();
        $this->grant($administrator, $company, CompanyAccessScope::ClientAdministration, $root);

        $this->actingAs($administrator)
            ->patch(route('admin.companies.status.update', $company->getKey()), [
                'status' => RecordStatus::Inactive->value,
                'reason' => 'Cierre de cuenta',
            ])
            ->assertRedirect();

        $this->assertSame(RecordStatus::Inactive, $company->refresh()->status);
        $this->assertDatabaseHas('company_administration_audits', [
            'actor_user_id' => $administrator->getKey(),
            'company_id' => $company->getKey(),
            'action' => CompanyAdministrationAuditAction::CompanyStatusChanged->value,
            'reason' => 'Cierre de cuenta',
        ]);
    }

    public function test_commercial_user_sees_only_the_assigned_portfolio_not_group_members(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['name' => 'Assigned Portfolio']);
        $unassignedCompany = Company::factory()->create(['name' => 'Unassigned Company']);
        $group = CompanyGroup::factory()->create();
        $group->companies()->attach([$assignedCompany->getKey(), $unassignedCompany->getKey()]);
        $this->grant($commercial, $assignedCompany, CompanyAccessScope::Commercial, $root);

        $this->actingAs($commercial)
            ->get(route('admin.companies.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Companies/Index')
                ->where('companies.total', 1)
                ->where('companies.data.0.name', 'Assigned Portfolio'));

        $this->actingAs($commercial)
            ->getJson(route('admin.companies.show', $unassignedCompany->getKey()))
            ->assertNotFound();

        $this->actingAs($commercial)
            ->getJson(route('admin.companies.show', $assignedCompany->getKey()))
            ->assertOk();
    }

    public function test_administrator_sees_only_companies_with_client_administration_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $assignedCompany = Company::factory()->create(['name' => 'Admin Scope']);
        $unassignedCompany = Company::factory()->create(['name' => 'Outside Admin Scope']);
        $this->grant(
            $administrator,
            $assignedCompany,
            CompanyAccessScope::ClientAdministration,
            $root,
        );

        $this->actingAs($administrator)
            ->get(route('admin.companies.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('companies.total', 1)
                ->where('companies.data.0.name', 'Admin Scope'));

        $this->actingAs($administrator)
            ->getJson(route('admin.companies.show', $unassignedCompany->getKey()))
            ->assertNotFound();
    }

    public function test_client_administration_scope_does_not_grant_commercial_portfolio_access(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create();
        $this->grant($commercial, $company, CompanyAccessScope::ClientAdministration, $root);

        $this->actingAs($commercial)
            ->get(route('admin.companies.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('companies.total', 0));

        $this->actingAs($commercial)
            ->getJson(route('admin.companies.show', $company->getKey()))
            ->assertNotFound();
    }

    public function test_commercial_scope_does_not_authorize_company_administration(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create(['name' => 'Commercial Only']);
        $this->grant($commercial, $company, CompanyAccessScope::Commercial, $root);

        $this->actingAs($commercial)
            ->get(route('admin.companies.show', $company->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('canManageCompany', false)
                ->where('grants', []));

        $this->actingAs($commercial)
            ->putJson(route('admin.companies.update', $company->getKey()), ['name' => 'Tampered'])
            ->assertForbidden();

        $this->assertSame('Commercial Only', $company->refresh()->name);
    }

    public function test_root_cannot_assign_an_access_scope_to_themselves(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();

        $this->actingAs($root)
            ->postJson(route('admin.companies.access-grants.store', $company->getKey()), [
                'user_id' => $root->getKey(),
                'scope_type' => CompanyAccessScope::ClientAdministration->value,
                'starts_at' => now()->subMinute()->toIso8601String(),
                'reason' => 'No permitido',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('dataella_company_access_grants', 0);
        $this->assertDatabaseCount('company_administration_audits', 0);
    }

    public function test_commercial_user_cannot_assign_themselves_to_their_own_portfolio(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create();
        $this->grant($commercial, $company, CompanyAccessScope::Commercial, $root);

        $this->actingAs($commercial)
            ->postJson(route('admin.companies.access-grants.store', $company->getKey()), [
                'user_id' => $commercial->getKey(),
                'scope_type' => CompanyAccessScope::Commercial->value,
                'starts_at' => now()->subMinute()->toIso8601String(),
                'reason' => 'Autoconcesión',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('dataella_company_access_grants', 1);
        $this->assertDatabaseCount('company_administration_audits', 0);
    }

    public function test_inactive_employee_cannot_receive_a_company_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $target = $this->userWithRole(RoleCode::DataellaCommercial, active: false);
        $company = Company::factory()->create();

        $this->actingAs($root)
            ->postJson(route('admin.companies.access-grants.store', $company->getKey()), [
                'user_id' => $target->getKey(),
                'scope_type' => CompanyAccessScope::Commercial->value,
                'starts_at' => now()->subMinute()->toIso8601String(),
                'reason' => 'Asignación',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');

        $this->assertDatabaseCount('dataella_company_access_grants', 0);
    }

    public function test_non_dataella_identity_cannot_receive_a_company_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $target = $this->userWithRole(
            RoleCode::DataellaCommercial,
            identityType: IdentityType::CompanyEmployee,
        );
        $company = Company::factory()->create();

        $this->actingAs($root)
            ->postJson(route('admin.companies.access-grants.store', $company->getKey()), [
                'user_id' => $target->getKey(),
                'scope_type' => CompanyAccessScope::Commercial->value,
                'starts_at' => now()->subMinute()->toIso8601String(),
                'reason' => 'Asignación',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('dataella_company_access_grants', 0);
    }

    public function test_incompatible_or_inactive_target_role_cannot_receive_a_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();
        $incompatible = $this->userWithRole(RoleCode::OperationalUser);
        $inactiveRoleTarget = $this->userWithRole(RoleCode::DataellaCommercial);
        $inactiveRoleTarget->role->update(['status' => RecordStatus::Inactive]);

        foreach ([$incompatible, $inactiveRoleTarget] as $target) {
            $this->actingAs($root)
                ->postJson(route('admin.companies.access-grants.store', $company->getKey()), [
                    'user_id' => $target->getKey(),
                    'scope_type' => CompanyAccessScope::Commercial->value,
                    'starts_at' => now()->subMinute()->toIso8601String(),
                    'reason' => 'Asignación',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('user_id');
        }

        $this->assertDatabaseCount('dataella_company_access_grants', 0);
    }

    public function test_duplicate_company_names_are_rejected_without_creating_a_second_company(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        Company::factory()->create(['name' => 'Unique Company']);

        $this->actingAs($root)
            ->postJson(route('admin.companies.store'), ['name' => 'Unique Company'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('company_administration_audits', 0);
    }

    public function test_inactive_company_cannot_receive_a_new_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create(['status' => RecordStatus::Inactive]);

        $this->actingAs($root)
            ->postJson(route('admin.companies.access-grants.store', $company->getKey()), [
                'user_id' => $commercial->getKey(),
                'scope_type' => CompanyAccessScope::Commercial->value,
                'starts_at' => now()->subMinute()->toIso8601String(),
                'reason' => 'Asignación',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('company');

        $this->assertDatabaseCount('dataella_company_access_grants', 0);
    }

    public function test_revocation_keeps_the_grant_and_records_actor_target_scope_and_reason(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create();
        $grant = $this->grant($commercial, $company, CompanyAccessScope::Commercial, $root);

        $this->actingAs($root)
            ->patch(route('admin.companies.access-grants.revoke', [
                'companyId' => $company->getKey(),
                'grantId' => $grant->getKey(),
            ]), ['reason' => 'Fin de asignación'])
            ->assertRedirect();

        $grant->refresh();
        $audit = CompanyAdministrationAudit::query()
            ->where('action', CompanyAdministrationAuditAction::AccessRevoked->value)
            ->sole();

        $this->assertNotNull($grant->revoked_at);
        $this->assertSame($root->getKey(), $grant->revoked_by_user_id);
        $this->assertSame(1, DataellaCompanyAccessGrant::query()->count());
        $this->assertSame($root->getKey(), $audit->actor_user_id);
        $this->assertSame($commercial->getKey(), $audit->target_user_id);
        $this->assertSame(CompanyAccessScope::Commercial, $audit->scope_type);
        $this->assertSame('Fin de asignación', $audit->reason);
    }

    public function test_administrator_cannot_revoke_a_grant_from_an_unassigned_company(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create();
        $otherCompany = Company::factory()->create();
        $this->grant($administrator, $assignedCompany, CompanyAccessScope::ClientAdministration, $root);
        $foreignGrant = $this->grant($commercial, $otherCompany, CompanyAccessScope::Commercial, $root);

        $this->actingAs($administrator)
            ->patchJson(route('admin.companies.access-grants.revoke', [
                'companyId' => $otherCompany->getKey(),
                'grantId' => $foreignGrant->getKey(),
            ]), ['reason' => 'No autorizado'])
            ->assertNotFound();

        $this->assertNull($foreignGrant->refresh()->revoked_at);
        $this->assertDatabaseCount('company_administration_audits', 0);
    }

    public function test_scope_assignment_rolls_back_when_audit_persistence_fails(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create();

        CompanyAdministrationAudit::creating(static function (CompanyAdministrationAudit $audit): never {
            throw new RuntimeException('Simulated audit persistence failure.');
        });

        try {
            app(CompanyAdministrationService::class)->assignScope(
                $root,
                (int) $company->getKey(),
                (int) $commercial->getKey(),
                CompanyAccessScope::Commercial,
                now()->subMinute()->toIso8601String(),
                null,
                'Transactional assignment',
            );
            $this->fail('The simulated audit failure should escape the transaction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated audit persistence failure.', $exception->getMessage());
        } finally {
            CompanyAdministrationAudit::flushEventListeners();
        }

        $this->assertDatabaseCount('dataella_company_access_grants', 0);
        $this->assertDatabaseCount('company_administration_audits', 0);
    }

    public function test_scope_revocation_rolls_back_when_audit_persistence_fails(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create();
        $grant = $this->grant($commercial, $company, CompanyAccessScope::Commercial, $root);

        CompanyAdministrationAudit::creating(static function (CompanyAdministrationAudit $audit): never {
            throw new RuntimeException('Simulated audit persistence failure.');
        });

        try {
            app(CompanyAdministrationService::class)->revokeScope(
                $root,
                (int) $company->getKey(),
                (int) $grant->getKey(),
                'Transactional revocation',
            );
            $this->fail('The simulated audit failure should escape the transaction.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated audit persistence failure.', $exception->getMessage());
        } finally {
            CompanyAdministrationAudit::flushEventListeners();
        }

        $this->assertNull($grant->refresh()->revoked_at);
        $this->assertDatabaseCount('company_administration_audits', 0);
    }

    public function test_users_without_company_permissions_cannot_access_or_create_companies_by_http(): void
    {
        $this->seed(RbacSeeder::class);
        $operationalUser = $this->userWithRole(RoleCode::OperationalUser);
        $company = Company::factory()->create();

        $this->actingAs($operationalUser)
            ->getJson(route('admin.companies.index'))
            ->assertForbidden();

        $this->actingAs($operationalUser)
            ->getJson(route('admin.companies.show', $company->getKey()))
            ->assertForbidden();

        $this->actingAs($operationalUser)
            ->postJson(route('admin.companies.store'), ['name' => 'Unauthorized'])
            ->assertForbidden();

        $this->assertDatabaseCount('company_administration_audits', 0);
    }

    public function test_inactive_role_or_permission_denies_company_operations(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create();

        $root->role->update(['status' => RecordStatus::Inactive]);
        $this->actingAs($root)
            ->getJson(route('admin.companies.index'))
            ->assertForbidden();

        $root->role->update(['status' => RecordStatus::Active]);
        SystemPermission::query()
            ->where('code', SystemPermissionCode::ClientsManageGlobal->value)
            ->update(['status' => RecordStatus::Inactive->value]);

        $this->actingAs($root)
            ->postJson(route('admin.companies.store'), ['name' => 'No Global Permission'])
            ->assertForbidden();

        $this->assertDatabaseMissing('companies', ['name' => 'No Global Permission']);
        $this->assertDatabaseCount('company_administration_audits', 0);
    }

    public function test_internal_user_access_page_lists_only_companies_in_the_actors_scope(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $company = Company::factory()->create(['name' => 'Visible Company']);
        $this->grant($commercial, $company, CompanyAccessScope::Commercial, $root);

        $this->actingAs($root)
            ->get(route('admin.users.access', $commercial->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Users/Access')
                ->where('user.id', $commercial->getKey())
                ->where('grants.0.companyName', 'Visible Company')
                ->where('grants.0.scope', CompanyAccessScope::Commercial->value));
    }

    private function userWithRole(
        RoleCode $roleCode,
        IdentityType $identityType = IdentityType::DataellaEmployee,
        bool $active = true,
    ): User {
        $user = User::factory()->active()->create([
            'identity_type' => $identityType->value,
        ]);

        if (! $active) {
            $user->idEstado = User::INACTIVE_STATE_ID;
        }

        $user->role()->associate($this->role($roleCode));
        $user->save();

        return $user;
    }

    private function role(RoleCode $roleCode): Role
    {
        return Role::query()->where('code', $roleCode->value)->firstOrFail();
    }

    private function grant(
        User $target,
        Company $company,
        CompanyAccessScope $scope,
        User $assigner,
    ): DataellaCompanyAccessGrant {
        return DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $target->getKey(),
            'target_company_id' => $company->getKey(),
            'scope_type' => $scope->value,
            'starts_at' => now()->subMinute(),
            'assigned_by_user_id' => $assigner->getKey(),
            'revoked_at' => null,
        ]);
    }
}
