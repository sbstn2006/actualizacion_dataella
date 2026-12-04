<?php

namespace Tests\Feature\Authorization;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Enums\UserAdministrationAuditAction;
use App\Enums\UserAdministrationAuditResult;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Role;
use App\Models\SystemPermission;
use App\Models\User;
use App\Models\UserAdministrationAudit;
use App\Services\Rbac\RoleAssignmentService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class UserAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_list_users_and_assign_a_role_with_auditing(): void
    {
        $this->seed(RbacSeeder::class);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $target = $this->userWithRole(RoleCode::DataellaSupport);
        $newRole = $this->role(RoleCode::OperationalUser);
        $previousRoleId = $target->role_id;

        $this->actingAs($administrator)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Users/Index')
                ->where('users.total', 2)
                ->where('unclassifiedUsers', null));

        $this->actingAs($administrator)
            ->get(route('admin.users.show', $target->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Users/Show')
                ->where('user.id', $target->getKey())
                ->where('canAssignRoles', true));

        $this->actingAs($administrator)
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.canManageDataellaUsers', true));

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $newRole->getKey(),
                'identity_type' => IdentityType::WhiteLabelEndUser->value,
                'idEstado' => User::INACTIVE_STATE_ID,
            ])
            ->assertRedirect(route('admin.users.show', $target->getKey()))
            ->assertSessionHas('success', 'El rol del usuario fue actualizado.');

        $target->refresh();
        $audit = UserAdministrationAudit::query()->sole();

        $this->assertSame($newRole->getKey(), $target->role_id);
        $this->assertSame(IdentityType::DataellaEmployee, $target->identity_type);
        $this->assertTrue($target->isActive());
        $this->assertSame($administrator->getKey(), $audit->actor_user_id);
        $this->assertSame($target->getKey(), $audit->target_user_id);
        $this->assertSame(UserAdministrationAuditAction::RoleAssigned, $audit->action);
        $this->assertSame($previousRoleId, $audit->previous_role_id);
        $this->assertSame($newRole->getKey(), $audit->new_role_id);
        $this->assertSame(UserAdministrationAuditResult::Succeeded, $audit->result);
        $this->assertSame('role_changed', $audit->reason);
        $this->assertNotNull($audit->created_at);
    }

    public static function rolesThatCannotManageGlobalRoles(): array
    {
        return [
            'commercial' => [RoleCode::DataellaCommercial],
            'support' => [RoleCode::DataellaSupport],
            'company administrator' => [RoleCode::CompanyAdministrator],
            'operational user' => [RoleCode::OperationalUser],
        ];
    }

    #[DataProvider('rolesThatCannotManageGlobalRoles')]
    public function test_non_administrative_roles_cannot_assign_global_roles(RoleCode $roleCode): void
    {
        $this->seed(RbacSeeder::class);
        $actor = $this->userWithRole($roleCode);
        $target = $this->userWithRole(RoleCode::OperationalUser);
        $newRole = $this->role(RoleCode::DataellaSupport);

        $this->actingAs($actor)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $newRole->getKey(),
            ])
            ->assertForbidden();

        $this->assertSame(RoleCode::OperationalUser->value, $target->refresh()->role->code);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_user_cannot_change_their_own_role(): void
    {
        $this->seed(RbacSeeder::class);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $newRole = $this->role(RoleCode::DataellaSupport);

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $administrator->getKey()), [
                'role_id' => $newRole->getKey(),
            ])
            ->assertForbidden();

        $this->assertSame(RoleCode::DataellaAdministrator->value, $administrator->refresh()->role->code);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_administrator_cannot_assign_or_modify_privileged_roles(): void
    {
        $this->seed(RbacSeeder::class);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $target = $this->userWithRole(RoleCode::OperationalUser);
        $rootRole = $this->role(RoleCode::Root);
        $administratorRole = $this->role(RoleCode::DataellaAdministrator);

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $rootRole->getKey(),
            ])
            ->assertForbidden();

        $this->assertSame(RoleCode::OperationalUser->value, $target->refresh()->role->code);
        $this->assertDatabaseCount('user_administration_audits', 0);

        $privilegedTarget = $this->userWithRole(RoleCode::DataellaAdministrator);

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $privilegedTarget->getKey()), [
                'role_id' => $this->role(RoleCode::DataellaSupport)->getKey(),
            ])
            ->assertForbidden();

        $this->assertSame(RoleCode::DataellaAdministrator->value, $privilegedTarget->refresh()->role->code);
    }

    public function test_root_can_assign_a_privileged_role_to_another_internal_user(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $target = $this->userWithRole(RoleCode::DataellaSupport);
        $administratorRole = $this->role(RoleCode::DataellaAdministrator);

        $this->actingAs($root)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $administratorRole->getKey(),
            ])
            ->assertRedirect(route('admin.users.show', $target->getKey()));

        $this->assertSame(RoleCode::DataellaAdministrator->value, $target->refresh()->role->code);
        $this->assertDatabaseHas('user_administration_audits', [
            'actor_user_id' => $root->getKey(),
            'target_user_id' => $target->getKey(),
            'previous_role_id' => $this->role(RoleCode::DataellaSupport)->getKey(),
            'new_role_id' => $administratorRole->getKey(),
            'result' => UserAdministrationAuditResult::Succeeded->value,
        ]);
    }

    public function test_root_can_assign_the_root_role_to_another_internal_user(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $target = $this->userWithRole(RoleCode::DataellaSupport);
        $rootRole = $this->role(RoleCode::Root);

        $this->actingAs($root)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $rootRole->getKey(),
            ])
            ->assertRedirect(route('admin.users.show', $target->getKey()));

        $this->assertSame(RoleCode::Root->value, $target->refresh()->role->code);
        $this->assertDatabaseHas('user_administration_audits', [
            'actor_user_id' => $root->getKey(),
            'target_user_id' => $target->getKey(),
            'previous_role_id' => $this->role(RoleCode::DataellaSupport)->getKey(),
            'new_role_id' => $rootRole->getKey(),
            'result' => UserAdministrationAuditResult::Succeeded->value,
        ]);
    }

    public function test_unknown_or_inactive_destination_roles_are_rejected_without_changes(): void
    {
        $this->seed(RbacSeeder::class);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $target = $this->userWithRole(RoleCode::OperationalUser);
        $inactiveRole = $this->role(RoleCode::DataellaSupport);
        $inactiveRole->update(['status' => RecordStatus::Inactive]);

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $target->getKey()), ['role_id' => 999999])
            ->assertSessionHasErrors([
                'role_id' => 'El rol seleccionado no existe o está inactivo.',
            ]);

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $inactiveRole->getKey(),
            ])
            ->assertSessionHasErrors([
                'role_id' => 'El rol seleccionado no existe o está inactivo.',
            ]);

        $this->assertSame(RoleCode::OperationalUser->value, $target->refresh()->role->code);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_inactive_target_account_cannot_be_assigned_a_role(): void
    {
        $this->seed(RbacSeeder::class);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $target = $this->userWithRole(RoleCode::OperationalUser);
        $target->idEstado = User::INACTIVE_STATE_ID;
        $target->save();
        $newRole = $this->role(RoleCode::DataellaSupport);

        $this->actingAs($administrator)
            ->get(route('admin.users.show', $target->getKey()))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('user.isActive', false)
                ->where('canAssignRoles', false)
                ->where('roles', []));

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $newRole->getKey(),
            ])
            ->assertSessionHasErrors([
                'user_id' => 'No se pueden asignar roles a cuentas inactivas.',
            ]);

        $this->assertSame(RoleCode::OperationalUser->value, $target->refresh()->role->code);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_role_change_revokes_incompatible_company_scopes_and_audits_the_revocations(): void
    {
        $this->travelTo('2026-01-10 12:00:00');
        $this->seed(RbacSeeder::class);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $target = $this->userWithRole(RoleCode::DataellaCommercial);
        $commercialGrant = DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $target->getKey(),
            'assigned_by_user_id' => $administrator->getKey(),
            'scope_type' => CompanyAccessScope::Commercial,
        ]);
        $administrativeGrant = DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $target->getKey(),
            'assigned_by_user_id' => $administrator->getKey(),
            'scope_type' => CompanyAccessScope::ClientAdministration,
        ]);
        $expiredGrant = DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $target->getKey(),
            'assigned_by_user_id' => $administrator->getKey(),
            'scope_type' => CompanyAccessScope::Commercial,
            'expires_at' => now()->subDay(),
        ]);
        $newRole = $this->role(RoleCode::OperationalUser);

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $newRole->getKey(),
            ])
            ->assertRedirect(route('admin.users.show', $target->getKey()));

        $commercialGrant->refresh();
        $administrativeGrant->refresh();
        $audit = UserAdministrationAudit::query()->sole();
        $revokedIds = $audit->metadata['revoked_company_access_grant_ids'];
        sort($revokedIds);
        $expectedIds = [$commercialGrant->getKey(), $administrativeGrant->getKey()];
        sort($expectedIds);

        $this->assertNotNull($commercialGrant->revoked_at);
        $this->assertNotNull($administrativeGrant->revoked_at);
        $this->assertNull($expiredGrant->refresh()->revoked_at);
        $this->assertSame($administrator->getKey(), $commercialGrant->revoked_by_user_id);
        $this->assertSame($administrator->getKey(), $administrativeGrant->revoked_by_user_id);
        $this->assertSame(
            'Revoked automatically because the user role changed.',
            $commercialGrant->revocation_reason,
        );
        $this->assertSame(
            'Revoked automatically because the user role changed.',
            $administrativeGrant->revocation_reason,
        );
        $this->assertSame($expectedIds, $revokedIds);
        $this->assertSame(RoleCode::DataellaCommercial->value, $this->roleById($audit->previous_role_id)->code);
        $this->assertSame(RoleCode::OperationalUser->value, $this->roleById($audit->new_role_id)->code);
        $this->assertSame($administrator->getKey(), $audit->actor_user_id);
        $this->assertSame($target->getKey(), $audit->target_user_id);
        $this->assertSame(UserAdministrationAuditAction::RoleAssigned, $audit->action);
        $this->assertSame(UserAdministrationAuditResult::Succeeded, $audit->result);
        $this->assertSame('role_changed', $audit->reason);
        $this->assertNotNull($audit->created_at);
    }

    public function test_role_change_preserves_company_scope_still_compatible_with_the_new_role(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $target = $this->userWithRole(RoleCode::CompanyAdministrator);
        $administrativeGrant = DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $target->getKey(),
            'assigned_by_user_id' => $root->getKey(),
            'scope_type' => CompanyAccessScope::ClientAdministration,
        ]);
        $commercialGrant = DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $target->getKey(),
            'assigned_by_user_id' => $root->getKey(),
            'scope_type' => CompanyAccessScope::Commercial,
        ]);
        $newRole = $this->role(RoleCode::DataellaAdministrator);

        $this->actingAs($root)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $newRole->getKey(),
            ])
            ->assertRedirect(route('admin.users.show', $target->getKey()));

        $this->assertNull($administrativeGrant->refresh()->revoked_at);
        $this->assertNotNull($commercialGrant->refresh()->revoked_at);
    }

    public function test_inactive_role_or_permission_denies_user_administration(): void
    {
        $this->seed(RbacSeeder::class);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $target = $this->userWithRole(RoleCode::OperationalUser);
        $role = $this->role(RoleCode::DataellaSupport);
        $permission = SystemPermission::query()
            ->where('code', SystemPermissionCode::DataellaUsersView->value)
            ->firstOrFail();

        $permission->update(['status' => RecordStatus::Inactive]);

        $this->actingAs($administrator)
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $permission->update(['status' => RecordStatus::Active]);
        $administrator->role()->firstOrFail()->update(['status' => RecordStatus::Inactive]);

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $target->getKey()), [
                'role_id' => $role->getKey(),
            ])
            ->assertForbidden();

        $this->assertSame(RoleCode::OperationalUser->value, $target->refresh()->role->code);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_only_root_can_classify_an_unclassified_identity_and_classification_does_not_assign_a_role(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $target = User::factory()->active()->create();

        $this->actingAs($root)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Users/Index')
                ->where('unclassifiedUsers.data.0.id', $target->getKey()));

        $this->actingAs($root)
            ->patch(route('admin.users.classify-internal', $target->getKey()))
            ->assertRedirect(route('admin.users.index'));

        $target->refresh();
        $audit = UserAdministrationAudit::query()->sole();

        $this->assertSame(IdentityType::DataellaEmployee, $target->identity_type);
        $this->assertNull($target->role_id);
        $this->assertSame(UserAdministrationAuditAction::IdentityClassified, $audit->action);
        $this->assertSame($root->getKey(), $audit->actor_user_id);
        $this->assertSame($target->getKey(), $audit->target_user_id);
        $this->assertSame(UserAdministrationAuditResult::Succeeded, $audit->result);
        $this->assertSame('identity_classified_as_dataella_employee', $audit->reason);
        $this->assertNotNull($audit->created_at);
    }

    public function test_root_can_search_unclassified_identities_by_name_and_email(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $matchingUser = User::factory()->active()->create([
            'name' => 'Maria Gomez',
            'email' => 'maria.gomez@example.com',
        ]);
        User::factory()->active()->create([
            'name' => 'Other User',
            'email' => 'other@example.com',
        ]);

        $this->actingAs($root)
            ->get(route('admin.users.index', ['unclassified_search' => 'Gomez']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Users/Index')
                ->where('unclassifiedSearch', 'Gomez')
                ->where('unclassifiedUsers.total', 1)
                ->where('unclassifiedUsers.data.0.id', $matchingUser->getKey()));

        $this->actingAs($root)
            ->get(route('admin.users.index', ['unclassified_search' => 'maria.gomez@example.com']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Users/Index')
                ->where('unclassifiedUsers.total', 1)
                ->where('unclassifiedUsers.data.0.id', $matchingUser->getKey()));
    }

    public function test_root_search_rejects_unclassified_search_longer_than_100_characters(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);

        $this->actingAs($root)
            ->get(route('admin.users.index', ['unclassified_search' => str_repeat('a', 101)]))
            ->assertSessionHasErrors('unclassified_search');
    }

    public function test_role_assignment_and_scope_revocation_roll_back_if_audit_recording_fails(): void
    {
        $this->seed(RbacSeeder::class);
        $root = $this->userWithRole(RoleCode::Root);
        $target = $this->userWithRole(RoleCode::DataellaCommercial);
        $grant = DataellaCompanyAccessGrant::factory()->create([
            'actor_user_id' => $target->getKey(),
            'assigned_by_user_id' => $root->getKey(),
            'scope_type' => CompanyAccessScope::Commercial,
        ]);
        $newRole = $this->role(RoleCode::OperationalUser);

        UserAdministrationAudit::creating(static function (UserAdministrationAudit $audit): void {
            throw new RuntimeException('Simulated audit persistence failure.');
        });

        try {
            app(RoleAssignmentService::class)->assignRole(
                $root,
                (int) $target->getKey(),
                (int) $newRole->getKey(),
            );
            $this->fail('The audit failure should abort the role assignment.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated audit persistence failure.', $exception->getMessage());
        } finally {
            UserAdministrationAudit::flushEventListeners();
        }

        $this->assertSame(RoleCode::DataellaCommercial->value, $target->refresh()->role->code);
        $this->assertNull($grant->refresh()->revoked_at);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    public function test_unclassified_and_non_internal_users_are_not_available_for_role_assignment(): void
    {
        $this->seed(RbacSeeder::class);
        $administrator = $this->userWithRole(RoleCode::DataellaAdministrator);
        $unclassified = User::factory()->active()->create();
        $companyUser = User::factory()->active()->create();
        $companyUser->identity_type = IdentityType::CompanyEmployee;
        $companyUser->save();
        $role = $this->role(RoleCode::OperationalUser);

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $unclassified->getKey()), ['role_id' => $role->getKey()])
            ->assertNotFound();

        $this->actingAs($administrator)
            ->patch(route('admin.users.role.update', $companyUser->getKey()), ['role_id' => $role->getKey()])
            ->assertNotFound();

        $this->assertNull($unclassified->refresh()->role_id);
        $this->assertNull($companyUser->refresh()->role_id);
        $this->assertDatabaseCount('user_administration_audits', 0);
    }

    private function userWithRole(RoleCode $roleCode): User
    {
        $user = User::factory()->active()->create();
        $user->identity_type = IdentityType::DataellaEmployee;
        $user->role()->associate($this->role($roleCode));
        $user->save();

        return $user;
    }

    private function role(RoleCode $roleCode): Role
    {
        return Role::query()->where('code', $roleCode->value)->firstOrFail();
    }

    private function roleById(int|string|null $roleId): Role
    {
        return Role::query()->findOrFail($roleId);
    }
}
