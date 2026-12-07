<?php

namespace App\Services\Rbac;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Enums\UserAdministrationAuditAction;
use App\Enums\UserAdministrationAuditResult;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAdministrationAudit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RoleAssignmentService
{
    public function assignRole(User $actor, int $targetUserId, int $roleId): UserAdministrationAudit
    {
        return DB::transaction(function () use ($actor, $targetUserId, $roleId): UserAdministrationAudit {
            $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            Gate::forUser($lockedActor)->authorize(SystemPermissionCode::DataellaUsersRolesAssign->value);

            if ($lockedActor->identity_type !== IdentityType::DataellaEmployee) {
                throw new AuthorizationException;
            }

            $target = User::query()
                ->where('identity_type', IdentityType::DataellaEmployee->value)
                ->lockForUpdate()
                ->findOrFail($targetUserId);

            if (! $target->isActive()) {
                throw ValidationException::withMessages([
                    'user_id' => 'No se pueden asignar roles a cuentas inactivas.',
                ]);
            }

            if ($lockedActor->is($target)) {
                throw new AuthorizationException('No puedes cambiar tu propio rol.');
            }

            $newRole = Role::query()->lockForUpdate()->findOrFail($roleId);

            if ($newRole->status !== RecordStatus::Active) {
                throw ValidationException::withMessages([
                    'role_id' => 'El rol seleccionado no existe o está inactivo.',
                ]);
            }

            $actorRole = Role::query()->lockForUpdate()->find($lockedActor->role_id);
            $previousRole = Role::query()->lockForUpdate()->find($target->role_id);
            $privilegedRoleCodes = [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
            ];
            $actorIsRoot = $actorRole?->code === RoleCode::Root->value;

            if (! $actorIsRoot
                && (in_array($newRole->code, $privilegedRoleCodes, true)
                    || in_array($previousRole?->code, $privilegedRoleCodes, true))) {
                throw new AuthorizationException('Solo Root puede asignar o modificar roles privilegiados.');
            }

            if ((int) $target->role_id === (int) $newRole->getKey()) {
                return $this->recordRoleAssignment(
                    $lockedActor,
                    $target,
                    $previousRole,
                    $newRole,
                    UserAdministrationAuditResult::Unchanged,
                    [],
                );
            }

            $target->role()->associate($newRole);
            $target->save();

            $revokedGrantIds = $this->revokeIncompatibleCompanyScopes($target, $lockedActor, $newRole);

            return $this->recordRoleAssignment(
                $lockedActor,
                $target,
                $previousRole,
                $newRole,
                UserAdministrationAuditResult::Succeeded,
                $revokedGrantIds,
            );
        });
    }

    public function assignCompanyEmployeeRole(
        User $actor,
        int $targetUserId,
        int $roleId,
    ): UserAdministrationAudit {
        return DB::transaction(function () use ($actor, $targetUserId, $roleId): UserAdministrationAudit {
            $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            Gate::forUser($lockedActor)->authorize(SystemPermissionCode::DataellaUsersRolesAssign->value);

            if ($lockedActor->identity_type !== IdentityType::DataellaEmployee) {
                throw new AuthorizationException;
            }

            $target = User::query()
                ->where('identity_type', IdentityType::CompanyEmployee->value)
                ->lockForUpdate()
                ->findOrFail($targetUserId);

            if (! $target->isActive()) {
                throw ValidationException::withMessages([
                    'user_id' => 'No se pueden asignar roles a cuentas inactivas.',
                ]);
            }

            if ($target->company_id === null) {
                throw ValidationException::withMessages([
                    'user_id' => 'El usuario de empresa debe estar asociado a una empresa.',
                ]);
            }

            if ($lockedActor->is($target)) {
                throw new AuthorizationException('No puedes cambiar tu propio rol.');
            }

            $newRole = Role::query()->lockForUpdate()->findOrFail($roleId);

            if ($newRole->status !== RecordStatus::Active
                || ! in_array($newRole->code, [
                    RoleCode::CompanyAdministrator->value,
                    RoleCode::OperationalUser->value,
                ], true)) {
                throw ValidationException::withMessages([
                    'role_id' => 'El rol seleccionado no es válido para un usuario de empresa.',
                ]);
            }

            $previousRole = Role::query()->lockForUpdate()->find($target->role_id);

            if ((int) $target->role_id === (int) $newRole->getKey()) {
                return $this->recordRoleAssignment(
                    $lockedActor,
                    $target,
                    $previousRole,
                    $newRole,
                    UserAdministrationAuditResult::Unchanged,
                    [],
                    IdentityType::CompanyEmployee,
                );
            }

            $target->role()->associate($newRole);
            $target->save();

            return $this->recordRoleAssignment(
                $lockedActor,
                $target,
                $previousRole,
                $newRole,
                UserAdministrationAuditResult::Succeeded,
                [],
                IdentityType::CompanyEmployee,
            );
        });
    }

    public function classifyAsDataellaEmployee(User $actor, int $targetUserId): UserAdministrationAudit
    {
        return DB::transaction(function () use ($actor, $targetUserId): UserAdministrationAudit {
            $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            Gate::forUser($lockedActor)->authorize(SystemPermissionCode::PlatformConfigure->value);

            if ($lockedActor->identity_type !== IdentityType::DataellaEmployee) {
                throw new AuthorizationException;
            }

            $target = User::query()
                ->whereNull('identity_type')
                ->lockForUpdate()
                ->findOrFail($targetUserId);
            $target->identity_type = IdentityType::DataellaEmployee;
            $target->save();

            return UserAdministrationAudit::query()->create([
                'actor_user_id' => $lockedActor->getKey(),
                'target_user_id' => $target->getKey(),
                'action' => UserAdministrationAuditAction::IdentityClassified,
                'previous_identity_type' => null,
                'new_identity_type' => IdentityType::DataellaEmployee->value,
                'result' => UserAdministrationAuditResult::Succeeded,
                'reason' => 'identity_classified_as_dataella_employee',
            ]);
        });
    }

    /**
     * @return list<int>
     */
    private function revokeIncompatibleCompanyScopes(User $target, User $actor, Role $newRole): array
    {
        $allowedScopes = match ($newRole->code) {
            RoleCode::Root->value, RoleCode::DataellaAdministrator->value => [
                CompanyAccessScope::ClientAdministration->value,
            ],
            RoleCode::DataellaCommercial->value => [
                CompanyAccessScope::Commercial->value,
            ],
            default => [],
        };

        $grants = DataellaCompanyAccessGrant::query()
            ->where('actor_user_id', $target->getKey())
            ->whereNull('revoked_at')
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->when(
                $allowedScopes !== [],
                fn (Builder $query) => $query->whereNotIn('scope_type', $allowedScopes),
            )
            ->lockForUpdate()
            ->get();

        foreach ($grants as $grant) {
            $grant->revoked_at = now();
            $grant->revoked_by_user_id = $actor->getKey();
            $grant->revocation_reason = 'Revoked automatically because the user role changed.';
            $grant->save();
        }

        return array_map('intval', $grants->modelKeys());
    }

    /**
     * @param  list<int>  $revokedGrantIds
     */
    private function recordRoleAssignment(
        User $actor,
        User $target,
        ?Role $previousRole,
        Role $newRole,
        UserAdministrationAuditResult $result,
        array $revokedGrantIds,
        IdentityType $identityType = IdentityType::DataellaEmployee,
    ): UserAdministrationAudit {
        return UserAdministrationAudit::query()->create([
            'actor_user_id' => $actor->getKey(),
            'target_user_id' => $target->getKey(),
            'action' => UserAdministrationAuditAction::RoleAssigned,
            'previous_role_id' => $previousRole?->getKey(),
            'new_role_id' => $newRole->getKey(),
            'previous_identity_type' => $identityType->value,
            'new_identity_type' => $identityType->value,
            'result' => $result,
            'reason' => $result === UserAdministrationAuditResult::Succeeded
                ? 'role_changed'
                : 'role_unchanged',
            'metadata' => [
                'revoked_company_access_grant_ids' => $revokedGrantIds,
            ],
        ]);
    }
}
