<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RoleCode;
use App\Models\Company;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Models\ProjectConfiguration;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectAttachmentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_file_is_saved_on_private_storage_and_recorded(): void
    {
        Storage::fake('local');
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

        $this->actingAs($root)->post(route('projects.attachments.store', $project->getKey()), [
            'file' => UploadedFile::fake()->createWithContent('process.txt', 'Pasos del proceso'),
            'file_kind' => 'process_diagram',
        ])->assertRedirect();
        $attachment = ProjectAttachment::query()->sole();

        $this->assertDatabaseHas('project_attachments', [
            'project_id' => $project->getKey(),
            'uploaded_by_user_id' => $root->getKey(),
            'file_kind' => 'process_diagram',
            'original_name' => 'process.txt',
            'size_bytes' => strlen('Pasos del proceso'),
        ]);
        Storage::disk('local')->assertExists($attachment->stored_path);
    }

    public function test_unsupported_file_type_is_rejected_without_persisting_attachment(): void
    {
        Storage::fake('local');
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

        $this->actingAs($root)->postJson(route('projects.attachments.store', $project->getKey()), [
            'file' => UploadedFile::fake()->createWithContent('script.svg', '<svg><script>alert(1)</script></svg>'),
            'file_kind' => 'process_diagram',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('project_attachments', 0);
        $this->assertSame(
            [],
            Storage::disk('local')->allFiles("projects/{$company->getKey()}/{$project->getKey()}"),
        );
    }

    public function test_commercial_user_cannot_download_attachment_from_unassigned_company(): void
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
        $configuration = ProjectConfiguration::factory()->create([
            'company_id' => $outsideCompany->getKey(),
            'created_by_user_id' => $root->getKey(),
        ]);
        $project = Project::factory()->create([
            'company_id' => $outsideCompany->getKey(),
            'project_configuration_id' => $configuration->getKey(),
        ]);
        $attachment = ProjectAttachment::factory()->create([
            'project_id' => $project->getKey(),
        ]);

        $this->actingAs($commercial)->get(route('projects.attachments.download', [
            'projectId' => $project->getKey(),
            'attachmentId' => $attachment->getKey(),
        ]))->assertNotFound();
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
