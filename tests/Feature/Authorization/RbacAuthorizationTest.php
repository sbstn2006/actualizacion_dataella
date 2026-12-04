<?php

namespace Tests\Feature\Authorization;

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Models\Role;
use App\Models\SystemPermission;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_has_one_role_and_a_role_can_belong_to_multiple_users(): void
    {
        $role = Role::factory()->create();
        $replacementRole = Role::factory()->create();
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $firstUser->role()->associate($role);
        $firstUser->save();
        $secondUser->role()->associate($role);
        $secondUser->save();

        $firstUser->refresh();
        $secondUser->refresh();

        $this->assertSame($role->id, $firstUser->role->id);
        $this->assertSame($role->id, $secondUser->role->id);
        $this->assertSame(2, $role->users()->count());

        $firstUser->role()->associate($replacementRole);
        $firstUser->save();
        $firstUser->refresh();

        $this->assertSame($replacementRole->id, $firstUser->role->id);
        $this->assertSame(1, $role->users()->count());
        $this->assertSame(1, $replacementRole->users()->count());
    }

    public function test_rbac_seeder_is_idempotent_and_assigns_only_explicit_capabilities(): void
    {
        $this->seed(RbacSeeder::class);
        $this->seed(RbacSeeder::class);

        $this->assertDatabaseCount('roles', 6);
        $this->assertDatabaseCount('system_permissions', 14);
        $this->assertDatabaseCount('role_system_permissions', 27);

        $root = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $administrator = Role::query()
            ->where('code', RoleCode::DataellaAdministrator->value)
            ->firstOrFail();
        $commercial = Role::query()->where('code', RoleCode::DataellaCommercial->value)->firstOrFail();

        $this->assertTrue($root->systemPermissions()->where('code', SystemPermissionCode::ClientsManageGlobal->value)->exists());
        $this->assertFalse($administrator->systemPermissions()->where('code', SystemPermissionCode::ClientsManageGlobal->value)->exists());
        $this->assertFalse($commercial->systemPermissions()->where('code', SystemPermissionCode::CommercialPortfolioAssign->value)->exists());
    }

    public function test_rbac_seeder_does_not_assign_a_role_to_existing_users(): void
    {
        $user = User::factory()->active()->create();

        $this->seed(RbacSeeder::class);

        $this->assertNull($user->refresh()->role_id);
    }

    public function test_rerunning_seeder_does_not_reactivate_an_inactive_permission(): void
    {
        $this->seed(RbacSeeder::class);

        $permission = SystemPermission::query()
            ->where('code', SystemPermissionCode::PlatformConfigure->value)
            ->firstOrFail();
        $permission->update(['status' => RecordStatus::Inactive->value]);

        $this->seed(RbacSeeder::class);

        $this->assertSame(RecordStatus::Inactive, $permission->refresh()->status);
    }

    public function test_user_with_active_permission_can_read_rbac_catalog_by_direct_http_request(): void
    {
        $this->seed(RbacSeeder::class);

        $root = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $user = User::factory()->active()->create();
        $user->role()->associate($root);
        $user->save();

        $response = $this->actingAs($user)->getJson(route('admin.rbac.catalog'));

        $response->assertOk()
            ->assertJsonFragment(['code' => RoleCode::Root->value])
            ->assertJsonFragment(['code' => SystemPermissionCode::ClientsManageGlobal->value]);
    }

    public function test_user_with_active_permission_receives_an_inertia_rbac_catalog_page(): void
    {
        $this->seed(RbacSeeder::class);

        $root = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $user = User::factory()->active()->create();
        $user->role()->associate($root);
        $user->save();

        $this->actingAs($user)
            ->get(route('admin.rbac.catalog'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Rbac/Catalog')
                ->has('roles')
                ->has('permissions')
                ->where('roles.0.code', RoleCode::CompanyAdministrator->value)
                ->where('permissions.0.code', SystemPermissionCode::CatalogManage->value));
    }

    public function test_user_without_permission_receives_forbidden_response(): void
    {
        $this->seed(RbacSeeder::class);

        $operationalRole = Role::query()
            ->where('code', RoleCode::OperationalUser->value)
            ->firstOrFail();
        $user = User::factory()->active()->create();
        $user->role()->associate($operationalRole);
        $user->save();

        $this->actingAs($user)
            ->getJson(route('admin.rbac.catalog'))
            ->assertForbidden();
    }

    public function test_root_role_without_platform_permission_has_no_implicit_bypass(): void
    {
        $root = Role::factory()->create(['code' => RoleCode::Root->value]);
        $user = User::factory()->active()->create();
        $user->role()->associate($root);
        $user->save();

        $this->actingAs($user)
            ->getJson(route('admin.rbac.catalog'))
            ->assertForbidden();
    }

    public function test_non_root_cannot_receive_global_client_access_from_a_misconfigured_pivot(): void
    {
        $administrator = Role::factory()->create([
            'code' => RoleCode::DataellaAdministrator->value,
        ]);
        $globalClientPermission = SystemPermission::factory()->create([
            'code' => SystemPermissionCode::ClientsManageGlobal->value,
        ]);
        $administrator->systemPermissions()->attach($globalClientPermission);
        $user = User::factory()->active()->create();
        $user->role()->associate($administrator);
        $user->save();

        $this->assertFalse($user->can(SystemPermissionCode::ClientsManageGlobal->value));
    }

    public function test_inactive_role_denies_access_to_rbac_catalog(): void
    {
        $this->seed(RbacSeeder::class);

        $root = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $root->update(['status' => RecordStatus::Inactive->value]);
        $user = User::factory()->active()->create();
        $user->role()->associate($root);
        $user->save();

        $this->actingAs($user)
            ->getJson(route('admin.rbac.catalog'))
            ->assertForbidden();
    }

    public function test_inactive_permission_denies_access_to_rbac_catalog(): void
    {
        $this->seed(RbacSeeder::class);

        $root = Role::query()->where('code', RoleCode::Root->value)->firstOrFail();
        $permission = SystemPermission::query()
            ->where('code', SystemPermissionCode::PlatformConfigure->value)
            ->firstOrFail();
        $permission->update(['status' => RecordStatus::Inactive->value]);
        $user = User::factory()->active()->create();
        $user->role()->associate($root);
        $user->save();

        $this->actingAs($user)
            ->getJson(route('admin.rbac.catalog'))
            ->assertForbidden();
    }

    public function test_role_id_is_nullable_for_existing_users_during_rollout(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role_id' => null,
        ]);
    }

    public function test_role_id_is_not_mass_assignable_from_ordinary_attributes(): void
    {
        $role = Role::factory()->create();
        $user = User::factory()->create();

        $user->fill(['role_id' => $role->id]);

        $this->assertNull($user->role_id);
    }
}
