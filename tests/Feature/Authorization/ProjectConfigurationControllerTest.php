<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Company;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\ProjectConfiguration;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectConfigurationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_enables_project_configuration_for_visible_company(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $company = Company::factory()->create(['commercial_status' => 'client']);

        $this->actingAs($root)->put(route('project-configurations.update', $company), [
            'status' => RecordStatus::Active->value,
        ])->assertRedirect();

        $this->assertDatabaseHas('project_configurations', [
            'company_id' => $company->getKey(),
            'status' => RecordStatus::Active->value,
            'created_by_user_id' => $root->getKey(),
        ]);
        $this->actingAs($root)->put(route('project-configurations.update', $company), [
            'status' => RecordStatus::Inactive->value,
        ])->assertRedirect();
        $this->assertDatabaseHas('project_configurations', [
            'company_id' => $company->getKey(),
            'status' => RecordStatus::Inactive->value,
            'created_by_user_id' => $root->getKey(),
        ]);
        $this->assertSame(1, ProjectConfiguration::query()->where('company_id', $company->getKey())->count());
    }

    public function test_commercial_user_cannot_configure_unassigned_company(): void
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

        $this->actingAs($commercial)->putJson(route('project-configurations.update', $outsideCompany), [
            'status' => RecordStatus::Active->value,
        ])->assertForbidden();

        $this->assertDatabaseCount('project_configurations', 0);
    }

    public function test_company_administrator_cannot_manage_project_configuration(): void
    {
        $this->seed(RbacSeeder::class);
        $companyAdministrator = $this->userWithRole(
            RoleCode::CompanyAdministrator,
            IdentityType::CompanyEmployee,
        );
        $company = Company::factory()->create(['commercial_status' => 'client']);

        $this->actingAs($companyAdministrator)->get(route('project-configurations.index'))
            ->assertForbidden();
        $this->actingAs($companyAdministrator)->put(route('project-configurations.update', $company), [
            'status' => RecordStatus::Active->value,
        ])->assertForbidden();

        $this->assertDatabaseCount('project_configurations', 0);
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
