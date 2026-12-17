<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\ProjectActionCode;
use App\Enums\ProjectPriority;
use App\Enums\ProjectStatus;
use App\Enums\RoleCode;
use App\Models\Company;
use App\Models\CompanyProduct;
use App\Models\Contract;
use App\Models\ContractPeriod;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Module;
use App\Models\ModuleAction;
use App\Models\Project;
use App\Models\ProjectComment;
use App\Models\ProjectConfiguration;
use App\Models\ProjectRequirement;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\UserAccessAssignmentService;
use Database\Seeders\ProjectModuleSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_creates_project_with_company_products_and_active_configuration(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);
        $configuration = ProjectConfiguration::factory()->create([
            'company_id' => $company->getKey(),
            'created_by_user_id' => $root->getKey(),
        ]);
        $companyProduct = CompanyProduct::factory()->create(['company_id' => $company->getKey()]);

        $response = $this->actingAs($root)->post(route('projects.store'), [
            'company_id' => $company->getKey(),
            'name' => 'Implementación de portal',
            'description' => 'Seguimiento del despliegue.',
            'status' => ProjectStatus::Planning->value,
            'priority' => ProjectPriority::High->value,
            'company_product_ids' => [$companyProduct->getKey()],
        ]);
        $project = Project::query()->sole();

        $response->assertRedirect(route('projects.show', $project->getKey()));
        $this->assertDatabaseHas('projects', [
            'id' => $project->getKey(),
            'company_id' => $company->getKey(),
            'project_configuration_id' => $configuration->getKey(),
            'name' => 'Implementación de portal',
            'created_by_user_id' => $root->getKey(),
            'status' => ProjectStatus::Planning->value,
            'priority' => ProjectPriority::High->value,
        ]);
        $this->assertDatabaseHas('project_company_products', [
            'project_id' => $project->getKey(),
            'company_product_id' => $companyProduct->getKey(),
        ]);
    }

    public function test_project_creation_is_rejected_when_company_configuration_is_disabled(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);

        $this->actingAs($root)->postJson(route('projects.store'), [
            'company_id' => $company->getKey(),
            'name' => 'Proyecto sin configuración',
            'status' => ProjectStatus::Planning->value,
            'priority' => ProjectPriority::Normal->value,
        ])->assertUnprocessable()
            ->assertJsonPath(
                'errors.company_id.0',
                'Activa la configuración de proyectos para esta empresa antes de crear proyectos.',
            );

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_project_requirements_and_comments_are_persisted(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);
        $configuration = ProjectConfiguration::factory()->create([
            'company_id' => $company->getKey(),
            'created_by_user_id' => $root->getKey(),
        ]);
        $project = Project::factory()->create([
            'company_id' => $company->getKey(),
            'project_configuration_id' => $configuration->getKey(),
        ]);

        $this->actingAs($root)->post(route('projects.requirements.store', $project->getKey()), [
            'title' => 'Revisar el flujo de aprobación',
            'description' => 'Documentar el flujo de revisión.',
            'priority' => ProjectPriority::High->value,
        ])->assertRedirect();
        $this->actingAs($root)->post(route('projects.comments.store', $project->getKey()), [
            'body' => 'La revisión inicial está lista.',
        ])->assertRedirect();

        $this->assertSame(1, ProjectRequirement::query()->where('project_id', $project->getKey())->count());
        $this->assertDatabaseHas('project_requirements', [
            'project_id' => $project->getKey(),
            'requested_by_user_id' => $root->getKey(),
            'title' => 'Revisar el flujo de aprobación',
        ]);
        $this->assertDatabaseHas('project_comments', [
            'project_id' => $project->getKey(),
            'user_id' => $root->getKey(),
            'body' => 'La revisión inicial está lista.',
        ]);
        $this->assertSame(1, ProjectComment::query()->where('project_id', $project->getKey())->count());
    }

    public function test_commercial_user_cannot_view_project_outside_assigned_company(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $outsideCompany = Company::factory()->create(['commercial_status' => 'client']);
        $this->grantCommercialScope($commercial, $assignedCompany, $root);
        $configuration = ProjectConfiguration::factory()->create([
            'company_id' => $outsideCompany->getKey(),
            'created_by_user_id' => $root->getKey(),
        ]);
        $project = Project::factory()->create([
            'company_id' => $outsideCompany->getKey(),
            'project_configuration_id' => $configuration->getKey(),
        ]);

        $this->actingAs($commercial)->get(route('projects.show', $project->getKey()))
            ->assertNotFound();
    }

    public function test_operational_user_cannot_access_projects_without_project_permission(): void
    {
        $this->seed(RbacSeeder::class);
        $operationalUser = $this->userWithRole(RoleCode::OperationalUser);

        $this->actingAs($operationalUser)->get(route('projects.index'))
            ->assertForbidden();
    }

    public function test_company_user_with_active_project_assignment_can_view_and_submit_requirement(): void
    {
        $this->travelTo('2026-01-15 12:00:00');
        $this->seed(RbacSeeder::class);
        $this->seed(ProjectModuleSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);
        $companyUser = $this->userWithRole(RoleCode::OperationalUser, IdentityType::CompanyEmployee);
        $companyUser->company_id = $company->getKey();
        $companyUser->save();
        $module = Module::query()->where('code', Module::PROJECTS_CODE)->firstOrFail();

        $this->actingAs($root)->post(route('admin.companies.contracts.store', $company->getKey()), [
            'name' => 'Contrato de proyectos',
            'starts_at' => now()->toIso8601String(),
            'ends_at' => now()->addYear()->toIso8601String(),
            'status' => 'active',
        ])->assertRedirect();
        $contract = Contract::query()->sole();
        $period = ContractPeriod::query()->sole();
        $this->actingAs($root)->post(route('admin.contracts.modules.store', [
            'contractId' => $contract->getKey(),
            'periodId' => $period->getKey(),
        ]), [
            'module_id' => $module->getKey(),
        ])->assertRedirect();
        app(UserAccessAssignmentService::class)->assignModule(
            $root,
            (int) $company->getKey(),
            (int) $companyUser->getKey(),
            (int) $module->getKey(),
            'Acceso de proyectos para prueba',
        );
        $configuration = ProjectConfiguration::factory()->create([
            'company_id' => $company->getKey(),
            'created_by_user_id' => $root->getKey(),
        ]);
        $project = Project::factory()->create([
            'company_id' => $company->getKey(),
            'project_configuration_id' => $configuration->getKey(),
        ]);

        $this->flushSession();
        $this->withSession(['auth.company_id' => (int) $company->getKey()]);
        $this->actingAs($companyUser)->get(route('projects.show', $project->getKey()))
            ->assertOk();
        $this->actingAs($companyUser)->post(route('projects.requirements.store', $project->getKey()), [
            'title' => 'Solicitud sin permiso',
            'priority' => ProjectPriority::Normal->value,
        ])->assertForbidden();
        $this->actingAs($companyUser)->post(route('projects.comments.store', $project->getKey()), [
            'body' => 'Comentario sin permiso.',
        ])->assertForbidden();
        Storage::fake('local');
        $this->actingAs($companyUser)->post(route('projects.attachments.store', $project->getKey()), [
            'file' => UploadedFile::fake()->createWithContent('evidencia.txt', 'Sin permiso de carga'),
            'file_kind' => 'project',
        ])->assertForbidden();

        foreach ([ProjectActionCode::RequirementsCreate, ProjectActionCode::CommentsCreate] as $actionCode) {
            $action = ModuleAction::query()->where('code', $actionCode->value)->firstOrFail();
            app(UserAccessAssignmentService::class)->assignAction(
                $root,
                (int) $company->getKey(),
                (int) $companyUser->getKey(),
                (int) $module->getKey(),
                (int) $action->getKey(),
                'Acción de proyecto para prueba',
            );
        }

        $this->actingAs($companyUser)->post(route('projects.requirements.store', $project->getKey()), [
            'title' => 'Solicitar acceso al tablero',
            'priority' => ProjectPriority::Normal->value,
        ])->assertRedirect();

        $this->assertDatabaseHas('project_requirements', [
            'project_id' => $project->getKey(),
            'requested_by_user_id' => $companyUser->getKey(),
            'title' => 'Solicitar acceso al tablero',
        ]);
    }

    public function test_guest_is_redirected_to_login_from_project_listing(): void
    {
        $this->get(route('projects.index'))->assertRedirectToRoute('login');
    }

    private function userWithRole(
        RoleCode $roleCode,
        IdentityType $identityType = IdentityType::DataellaEmployee,
    ): User {
        $user = User::factory()->active()->create([
            'identity_type' => $identityType->value,
        ]);
        $user->role()->associate(Role::query()->where('code', $roleCode->value)->firstOrFail());
        $user->save();

        return $user;
    }

    private function grantCommercialScope(User $commercial, Company $company, User $assigner): void
    {
        DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $commercial->getKey(),
            'target_company_id' => $company->getKey(),
            'scope_type' => CompanyAccessScope::Commercial->value,
            'starts_at' => now()->subMinute(),
            'assigned_by_user_id' => $assigner->getKey(),
            'revoked_at' => null,
        ]);
    }
}
