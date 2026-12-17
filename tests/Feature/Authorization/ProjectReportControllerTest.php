<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\ProjectStatus;
use App\Enums\RoleCode;
use App\Models\Company;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Project;
use App\Models\ProjectConfiguration;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectReportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_commercial_report_contains_only_projects_for_assigned_companies(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $outsideCompany = Company::factory()->create(['commercial_status' => 'client']);
        DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $commercial->getKey(),
            'target_company_id' => $assignedCompany->getKey(),
            'scope_type' => CompanyAccessScope::Commercial->value,
            'starts_at' => now()->subMinute(),
            'assigned_by_user_id' => $root->getKey(),
            'revoked_at' => null,
        ]);
        $assignedConfiguration = ProjectConfiguration::factory()->create([
            'company_id' => $assignedCompany->getKey(),
            'created_by_user_id' => $root->getKey(),
        ]);
        $outsideConfiguration = ProjectConfiguration::factory()->create([
            'company_id' => $outsideCompany->getKey(),
            'created_by_user_id' => $root->getKey(),
        ]);
        Project::factory()->create([
            'company_id' => $assignedCompany->getKey(),
            'project_configuration_id' => $assignedConfiguration->getKey(),
            'status' => ProjectStatus::InProgress->value,
        ]);
        Project::factory()->create([
            'company_id' => $outsideCompany->getKey(),
            'project_configuration_id' => $outsideConfiguration->getKey(),
            'status' => ProjectStatus::Completed->value,
        ]);

        $this->actingAs($commercial)->get(route('project-reports.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('companies', 1)
                ->where('companies.0.id', (int) $assignedCompany->getKey())
                ->has('projectsByStatus', 1)
                ->where('projectsByStatus.0.status', ProjectStatus::InProgress->value)
                ->where('projectsByStatus.0.total', 1)
                ->where('legacyBudgets.available', false)
                ->has('projects.data', 1));
    }

    public function test_commercial_report_rejects_filter_for_unassigned_company(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $commercial = $this->userWithRole(RoleCode::DataellaCommercial);
        $assignedCompany = Company::factory()->create(['commercial_status' => 'client']);
        $outsideCompany = Company::factory()->create(['commercial_status' => 'client']);
        DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $commercial->getKey(),
            'target_company_id' => $assignedCompany->getKey(),
            'scope_type' => CompanyAccessScope::Commercial->value,
            'starts_at' => now()->subMinute(),
            'assigned_by_user_id' => $root->getKey(),
            'revoked_at' => null,
        ]);

        $this->actingAs($commercial)->getJson(route('project-reports.index', [
            'company_id' => $outsideCompany->getKey(),
        ]))->assertForbidden();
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
}
