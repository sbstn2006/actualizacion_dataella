<?php

namespace App\Services\Rbac;

use App\Enums\CompanyAccessScope;
use App\Enums\CompanyAdministrationAuditAction;
use App\Enums\CompanyAdministrationAuditResult;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\CompanyAdministrationAudit;
use App\Models\CompanyEmail;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CompanyAdministrationService
{
    private const int PAGE_SIZE = 15;

    public function companies(User $actor, ?string $search): LengthAwarePaginator
    {
        $query = $this->visibleCompaniesQuery($actor)
            ->with('companyGroups:id,name')
            ->orderBy('name')
            ->orderBy('id');

        if ($search !== null && trim($search) !== '') {
            $query->where(function (Builder $query) use ($search): void {
                $searchTerm = '%'.trim($search).'%';
                $query->where('name', 'like', $searchTerm)
                    ->orWhere('nit', 'like', $searchTerm);
            });
        }

        $companies = $query->paginate(self::PAGE_SIZE)->withQueryString();

        if ($this->hasGlobalClientScope($actor)) {
            $this->recordAudit(
                $actor,
                null,
                null,
                null,
                CompanyAdministrationAuditAction::CompanyDirectoryViewed,
                CompanyAdministrationAuditResult::Succeeded,
                null,
                null,
                ['result_count' => $companies->count()],
            );
        }

        return $companies;
    }

    public function companiesForBudgetManagement(User $actor): Collection
    {
        return $this->visibleCompaniesQuery($actor)
            ->whereIn('commercial_status', ['client', 'lead'])
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'nit', 'commercial_status', 'status']);
    }

    public function company(User $actor, int $companyId): Company
    {
        $company = $this->visibleCompaniesQuery($actor)
            ->with('companyGroups:id,name')
            ->findOrFail($companyId);

        if ($this->canManageCompany($actor, $company)) {
            $company->load(['accessGrants.actor.role']);
        }

        if ($this->hasGlobalClientScope($actor)) {
            $this->recordAudit(
                $actor,
                $company,
                null,
                null,
                CompanyAdministrationAuditAction::CompanyViewed,
                CompanyAdministrationAuditResult::Succeeded,
                null,
                null,
            );
        }

        return $company;
    }

    public function canCreateCompany(User $actor): bool
    {
        return $actor->identity_type === IdentityType::DataellaEmployee
            && $actor->isActive()
            && $actor->can(SystemPermissionCode::ClientsManage->value)
            && $this->hasGlobalClientScope($actor);
    }

    public function canManageCompany(User $actor, Company $company): bool
    {
        if (! $this->isActiveDataellaEmployee($actor)
            || ! $actor->can(SystemPermissionCode::ClientsManage->value)) {
            return false;
        }

        return $this->hasGlobalClientScope($actor)
            || $this->hasActiveCompanyScope($actor, $company->getKey(), CompanyAccessScope::ClientAdministration);
    }

    public function canAssignScope(
        User $actor,
        Company $company,
        CompanyAccessScope $scope,
    ): bool {
        if (! $this->isActiveDataellaEmployee($actor)
            || $company->status !== RecordStatus::Active) {
            return false;
        }

        return $this->canManageScopeGrant($actor, $company, $scope);
    }

    public function canManageScopeGrant(
        User $actor,
        Company $company,
        CompanyAccessScope $scope,
    ): bool {
        if (! $this->isActiveDataellaEmployee($actor)
            || ! $actor->can($this->permissionForScope($scope)->value)) {
            return false;
        }

        return $this->hasGlobalClientScope($actor)
            || $this->hasActiveCompanyScope($actor, $company->getKey(), CompanyAccessScope::ClientAdministration);
    }

    /**
     * @return Collection<int, User>
     */
    public function eligibleEmployees(
        User $actor,
        int $companyId,
        CompanyAccessScope $scope,
    ): Collection {
        $company = $this->companyForScopeManagement($actor, $companyId, $scope, false);

        if ($company->status !== RecordStatus::Active) {
            return new Collection;
        }

        $roleCodes = $this->eligibleRoleCodes($scope);

        return User::query()
            ->where('identity_type', IdentityType::DataellaEmployee->value)
            ->where('idEstado', User::ACTIVE_STATE_ID)
            ->where('id', '<>', $actor->getKey())
            ->whereHas('role', function (Builder $query) use ($roleCodes): void {
                $query->where('status', RecordStatus::Active->value)
                    ->whereIn('code', $roleCodes);
            })
            ->with('role:id,name,code')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'role_id']);
    }

    /**
     * @param  array<string, mixed>  $nameOrData
     */
    public function createCompany(User $actor, string|array $nameOrData, ?string $reason = null): Company
    {
        $data = is_array($nameOrData) ? $nameOrData : ['name' => $nameOrData];

        return DB::transaction(function () use ($actor, $data, $reason): Company {
            $lockedActor = $this->lockActor($actor);
            $this->authorizePermission($lockedActor, SystemPermissionCode::ClientsManage);
            $this->authorizePermission($lockedActor, SystemPermissionCode::ClientsManageGlobal);

            $company = Company::query()->create([
                'name' => trim((string) $data['name']),
                'nit' => $this->nullableTrim($data['nit'] ?? null),
                'dv' => $this->nullableTrim($data['dv'] ?? null),
                'country' => $this->nullableTrim($data['country'] ?? null),
                'city' => $this->nullableTrim($data['city'] ?? null),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'website' => $this->nullableTrim($data['website'] ?? null),
                'prefix' => $this->nullableTrim($data['prefix'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'commercial_status' => ($data['commercial_status'] ?? 'client') === 'lead' ? 'lead' : 'client',
                'status' => RecordStatus::Active,
            ]);

            if (isset($data['emails']) && is_array($data['emails'])) {
                $this->syncCompanyEmails($company, $data['emails']);
            }

            $emails = $company->emails()->get();
            $company->setRelation('emails', $emails);

            $this->recordAudit(
                $lockedActor,
                $company,
                null,
                null,
                CompanyAdministrationAuditAction::CompanyCreated,
                CompanyAdministrationAuditResult::Succeeded,
                null,
                $reason,
                [
                    'name' => $company->name,
                    'nit' => $company->nit,
                    'dv' => $company->dv,
                    'country' => $company->country,
                    'city' => $company->city,
                    'address' => $company->address,
                    'phone' => $company->phone,
                    'website' => $company->website,
                    'prefix' => $company->prefix,
                    'notes' => $company->notes,
                    'commercial_status' => $company->commercial_status,
                    'status' => $company->status->value,
                    'emails' => $emails->map(fn (CompanyEmail $email): array => [
                        'email' => $email->email,
                        'is_primary' => (bool) $email->is_primary,
                    ])->all(),
                ],
            );

            return $company;
        });
    }

    /**
     * @param  array<string, mixed>  $nameOrData
     */
    public function updateCompany(
        User $actor,
        int $companyId,
        string|array $nameOrData,
        ?string $reason = null,
    ): Company {
        $data = is_array($nameOrData) ? $nameOrData : ['name' => $nameOrData];

        return DB::transaction(function () use ($actor, $companyId, $data, $reason): Company {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForClientManagement($lockedActor, $companyId, true);

            $previous = [
                'name' => $company->name,
                'nit' => $company->nit,
                'dv' => $company->dv,
                'country' => $company->country,
                'city' => $company->city,
                'address' => $company->address,
                'phone' => $company->phone,
                'website' => $company->website,
                'prefix' => $company->prefix,
                'notes' => $company->notes,
                'commercial_status' => $company->commercial_status,
            ];
            $previousEmails = $company->emails()->get()
                ->map(fn (CompanyEmail $email): array => [
                    'email' => $email->email,
                    'is_primary' => (bool) $email->is_primary,
                ])
                ->all();

            $newData = [
                'name' => trim((string) ($data['name'] ?? $company->name)),
                'nit' => array_key_exists('nit', $data) ? $this->nullableTrim($data['nit']) : $company->nit,
                'dv' => array_key_exists('dv', $data)
                    ? $this->nullableTrim($data['dv'])
                    : (array_key_exists('nit', $data) && $this->nullableTrim($data['nit']) === null
                        ? null
                        : $company->dv),
                'country' => array_key_exists('country', $data) ? $this->nullableTrim($data['country']) : $company->country,
                'city' => array_key_exists('city', $data) ? $this->nullableTrim($data['city']) : $company->city,
                'address' => array_key_exists('address', $data) ? $this->nullableTrim($data['address']) : $company->address,
                'phone' => array_key_exists('phone', $data) ? $this->nullableTrim($data['phone']) : $company->phone,
                'website' => array_key_exists('website', $data) ? $this->nullableTrim($data['website']) : $company->website,
                'prefix' => array_key_exists('prefix', $data) ? $this->nullableTrim($data['prefix']) : $company->prefix,
                'notes' => array_key_exists('notes', $data) ? $this->nullableTrim($data['notes']) : $company->notes,
                'commercial_status' => array_key_exists('commercial_status', $data)
                    ? (($data['commercial_status'] === 'lead') ? 'lead' : 'client')
                    : $company->commercial_status,
            ];

            $emailsChanged = false;
            if (array_key_exists('emails', $data) && is_array($data['emails'])) {
                $emailsChanged = $this->syncCompanyEmails($company, $data['emails']);
            }

            $emails = $company->emails()->get();
            $newEmails = $emails->map(fn (CompanyEmail $email): array => [
                'email' => $email->email,
                'is_primary' => (bool) $email->is_primary,
            ])->all();

            $fieldsChanged = $previous !== $newData;
            $result = ($fieldsChanged || $emailsChanged)
                ? CompanyAdministrationAuditResult::Succeeded
                : CompanyAdministrationAuditResult::Unchanged;

            if ($fieldsChanged) {
                $company->fill($newData);
                $company->save();
            }

            $this->recordAudit(
                $lockedActor,
                $company,
                null,
                null,
                CompanyAdministrationAuditAction::CompanyUpdated,
                $result,
                null,
                $reason,
                [
                    'previous' => $previous,
                    'new' => $newData,
                    'previous_emails' => $previousEmails,
                    'new_emails' => $newEmails,
                    'emails_updated' => $emailsChanged,
                ],
            );

            return $company->setRelation('emails', $emails);
        });
    }

    public function changeCompanyStatus(
        User $actor,
        int $companyId,
        RecordStatus $status,
        string $reason,
    ): Company {
        return DB::transaction(function () use ($actor, $companyId, $status, $reason): Company {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForClientManagement($lockedActor, $companyId, true);
            $previousStatus = $company->status;
            $result = $previousStatus === $status
                ? CompanyAdministrationAuditResult::Unchanged
                : CompanyAdministrationAuditResult::Succeeded;

            if ($result === CompanyAdministrationAuditResult::Succeeded) {
                $company->status = $status;
                $company->save();
            }

            $this->recordAudit(
                $lockedActor,
                $company,
                null,
                null,
                CompanyAdministrationAuditAction::CompanyStatusChanged,
                $result,
                null,
                $reason,
                ['previous' => $previousStatus->value, 'new' => $status->value],
            );

            return $company;
        });
    }

    public function assignScope(
        User $actor,
        int $companyId,
        int $targetUserId,
        CompanyAccessScope $scope,
        string $startsAt,
        ?string $expiresAt,
        string $reason,
    ): CompanyAdministrationAudit {
        return DB::transaction(function () use (
            $actor,
            $companyId,
            $targetUserId,
            $scope,
            $startsAt,
            $expiresAt,
            $reason,
        ): CompanyAdministrationAudit {
            $lockedActor = $this->lockActor($actor);
            $this->authorizePermission($lockedActor, $this->permissionForScope($scope));
            $company = $this->companyForScopeManagement($lockedActor, $companyId, $scope, true);

            if ($company->status !== RecordStatus::Active) {
                throw ValidationException::withMessages([
                    'company' => 'No se pueden asignar alcances a una empresa inactiva.',
                ]);
            }

            $target = User::query()
                ->where('identity_type', IdentityType::DataellaEmployee->value)
                ->lockForUpdate()
                ->findOrFail($targetUserId);

            if (! $target->isActive()) {
                throw ValidationException::withMessages([
                    'user_id' => 'El empleado debe tener una cuenta activa.',
                ]);
            }

            if ($lockedActor->is($target)) {
                throw new AuthorizationException('No puedes asignarte alcances a ti mismo.');
            }

            $targetRole = Role::query()->lockForUpdate()->find($target->role_id);

            if ($targetRole === null
                || $targetRole->status !== RecordStatus::Active
                || ! in_array($targetRole->code, $this->eligibleRoleCodes($scope), true)) {
                throw ValidationException::withMessages([
                    'user_id' => 'El rol activo del empleado no es compatible con el alcance seleccionado.',
                ]);
            }

            $start = Carbon::parse($startsAt);
            $expires = $expiresAt === null || trim($expiresAt) === ''
                ? null
                : Carbon::parse($expiresAt);

            if ($expires !== null && $expires->lessThanOrEqualTo($start)) {
                throw ValidationException::withMessages([
                    'expires_at' => 'La fecha de expiración debe ser posterior al inicio.',
                ]);
            }

            $grant = DataellaCompanyAccessGrant::query()
                ->where('actor_user_id', $target->getKey())
                ->where('target_company_id', $company->getKey())
                ->where('scope_type', $scope->value)
                ->lockForUpdate()
                ->first();

            if ($grant !== null && $this->grantIsEffectiveAt($grant, now())) {
                return $this->recordAudit(
                    $lockedActor,
                    $company,
                    $target,
                    $grant,
                    CompanyAdministrationAuditAction::AccessAssigned,
                    CompanyAdministrationAuditResult::Unchanged,
                    $scope,
                    $reason,
                    ['current' => $this->grantSnapshot($grant)],
                );
            }

            $previous = $grant === null ? null : $this->grantSnapshot($grant);
            $attributes = [
                'actor_user_id' => $target->getKey(),
                'target_company_id' => $company->getKey(),
                'scope_type' => $scope,
                'starts_at' => $start,
                'expires_at' => $expires,
                'revoked_at' => null,
                'assigned_by_user_id' => $lockedActor->getKey(),
                'revoked_by_user_id' => null,
                'assignment_reason' => $reason,
                'revocation_reason' => null,
            ];

            if ($grant === null) {
                $grant = DataellaCompanyAccessGrant::query()->create($attributes);
            } else {
                foreach ($attributes as $attribute => $value) {
                    $grant->{$attribute} = $value;
                }

                $grant->save();
            }

            return $this->recordAudit(
                $lockedActor,
                $company,
                $target,
                $grant,
                CompanyAdministrationAuditAction::AccessAssigned,
                CompanyAdministrationAuditResult::Succeeded,
                $scope,
                $reason,
                ['previous' => $previous, 'current' => $this->grantSnapshot($grant)],
            );
        });
    }

    public function revokeScope(
        User $actor,
        int $companyId,
        int $grantId,
        string $reason,
    ): CompanyAdministrationAudit {
        return DB::transaction(function () use ($actor, $companyId, $grantId, $reason): CompanyAdministrationAudit {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForAccessManagement($lockedActor, $companyId, true);
            $grant = DataellaCompanyAccessGrant::query()
                ->where('target_company_id', $company->getKey())
                ->whereKey($grantId)
                ->lockForUpdate()
                ->firstOrFail();
            $scope = $grant->scope_type;

            $this->authorizePermission($lockedActor, $this->permissionForScope($scope));

            if (! $this->hasGlobalClientScope($lockedActor)
                && ! $this->hasActiveCompanyScope(
                    $lockedActor,
                    $company->getKey(),
                    CompanyAccessScope::ClientAdministration,
                    true,
                )) {
                abort(404);
            }

            if ($grant->revoked_at !== null) {
                return $this->recordAudit(
                    $lockedActor,
                    $company,
                    $grant->actor,
                    $grant,
                    CompanyAdministrationAuditAction::AccessRevoked,
                    CompanyAdministrationAuditResult::Unchanged,
                    $scope,
                    $reason,
                    ['current' => $this->grantSnapshot($grant)],
                );
            }

            $previous = $this->grantSnapshot($grant);
            $grant->revoked_at = now();
            $grant->revoked_by_user_id = $lockedActor->getKey();
            $grant->revocation_reason = $reason;
            $grant->save();

            return $this->recordAudit(
                $lockedActor,
                $company,
                $grant->actor,
                $grant,
                CompanyAdministrationAuditAction::AccessRevoked,
                CompanyAdministrationAuditResult::Succeeded,
                $scope,
                $reason,
                ['previous' => $previous, 'current' => $this->grantSnapshot($grant)],
            );
        });
    }

    /**
     * @return array{user: User, grants: Collection<int, DataellaCompanyAccessGrant>}
     */
    public function employeeAccess(User $actor, int $targetUserId): array
    {
        $this->authorizePermission($actor, SystemPermissionCode::DataellaUsersView);
        $this->authorizePermission($actor, SystemPermissionCode::ClientsManage);

        $employee = User::query()
            ->where('identity_type', IdentityType::DataellaEmployee->value)
            ->with('role:id,name,code,status')
            ->findOrFail($targetUserId);

        $companyIds = $this->companiesWithinClientAdministrationScope($actor)
            ->select('companies.id');

        $grants = DataellaCompanyAccessGrant::query()
            ->where('actor_user_id', $employee->getKey())
            ->whereIn('target_company_id', $companyIds)
            ->with(['company:id,name,status', 'actor.role:id,name,code,status'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($this->hasGlobalClientScope($actor)) {
            $this->recordAudit(
                $actor,
                null,
                $employee,
                null,
                CompanyAdministrationAuditAction::CompanyDirectoryViewed,
                CompanyAdministrationAuditResult::Succeeded,
                null,
                null,
                ['context' => 'employee_access'],
            );
        }

        return ['user' => $employee, 'grants' => $grants];
    }

    public function isAccessGrantEffective(DataellaCompanyAccessGrant $grant): bool
    {
        $grant->loadMissing(['company', 'actor.role']);

        if (! $this->grantIsEffectiveAt($grant, now())
            || $grant->company?->status !== RecordStatus::Active
            || ! $grant->actor?->isActive()
            || $grant->actor?->identity_type !== IdentityType::DataellaEmployee) {
            return false;
        }

        $role = $grant->actor?->role;

        return $role !== null
            && $role->status === RecordStatus::Active
            && in_array($role->code, $this->eligibleRoleCodes($grant->scope_type), true);
    }

    public function accessGrantState(DataellaCompanyAccessGrant $grant): string
    {
        if ($grant->revoked_at !== null) {
            return 'revoked';
        }

        if ($grant->starts_at !== null && $grant->starts_at->isFuture()) {
            return 'scheduled';
        }

        if ($grant->expires_at !== null && $grant->expires_at->isPast()) {
            return 'expired';
        }

        return $this->isAccessGrantEffective($grant) ? 'active' : 'inactive';
    }

    private function visibleCompaniesQuery(User $actor): Builder
    {
        $this->assertDataellaEmployee($actor);

        if ($actor->can(SystemPermissionCode::ClientsManage->value)) {
            return $this->companiesWithinClientAdministrationScope($actor);
        }

        if ($actor->can(SystemPermissionCode::CommercialPortfolioManage->value)) {
            return Company::query()
                ->where('status', RecordStatus::Active->value)
                ->whereHas('accessGrants', function (Builder $query) use ($actor): void {
                    $this->constrainToCurrentGrant($query, $actor, CompanyAccessScope::Commercial);
                });
        }

        throw new AuthorizationException;
    }

    private function companiesWithinClientAdministrationScope(User $actor): Builder
    {
        $this->assertDataellaEmployee($actor);
        $this->authorizePermission($actor, SystemPermissionCode::ClientsManage);

        $query = Company::query();

        if (! $this->hasGlobalClientScope($actor)) {
            $query->whereHas('accessGrants', function (Builder $grantQuery) use ($actor): void {
                $this->constrainToCurrentGrant(
                    $grantQuery,
                    $actor,
                    CompanyAccessScope::ClientAdministration,
                );
            });
        }

        return $query;
    }

    private function companyForClientManagement(User $actor, int $companyId, bool $lock): Company
    {
        $this->authorizePermission($actor, SystemPermissionCode::ClientsManage);
        $companyQuery = Company::query();

        if (! $this->hasGlobalClientScope($actor)) {
            $companyQuery->whereHas('accessGrants', function (Builder $query) use ($actor): void {
                $this->constrainToCurrentGrant(
                    $query,
                    $actor,
                    CompanyAccessScope::ClientAdministration,
                );
            });
        }

        if ($lock) {
            $companyQuery->lockForUpdate();
        }

        $company = $companyQuery->findOrFail($companyId);

        if (! $this->hasGlobalClientScope($actor)
            && ! $this->hasActiveCompanyScope(
                $actor,
                $company->getKey(),
                CompanyAccessScope::ClientAdministration,
                $lock,
            )) {
            abort(404);
        }

        return $company;
    }

    private function companyForScopeManagement(
        User $actor,
        int $companyId,
        CompanyAccessScope $scope,
        bool $lock,
    ): Company {
        $this->authorizePermission($actor, $this->permissionForScope($scope));

        return $this->companyForAccessManagement($actor, $companyId, $lock);
    }

    private function companyForAccessManagement(User $actor, int $companyId, bool $lock): Company
    {
        $this->assertDataellaEmployee($actor);

        if (! $actor->can(SystemPermissionCode::ClientsManage->value)
            && ! $actor->can(SystemPermissionCode::CommercialPortfolioAssign->value)) {
            throw new AuthorizationException;
        }

        $companyQuery = Company::query();

        if (! $this->hasGlobalClientScope($actor)) {
            $companyQuery->whereHas('accessGrants', function (Builder $query) use ($actor): void {
                $this->constrainToCurrentGrant(
                    $query,
                    $actor,
                    CompanyAccessScope::ClientAdministration,
                );
            });
        }

        if ($lock) {
            $companyQuery->lockForUpdate();
        }

        $company = $companyQuery->findOrFail($companyId);

        if (! $this->hasGlobalClientScope($actor)
            && ! $this->hasActiveCompanyScope(
                $actor,
                $company->getKey(),
                CompanyAccessScope::ClientAdministration,
                $lock,
            )) {
            abort(404);
        }

        return $company;
    }

    private function hasActiveCompanyScope(
        User $actor,
        int|string $companyId,
        CompanyAccessScope $scope,
        bool $lock = false,
    ): bool {
        $query = DataellaCompanyAccessGrant::query()
            ->where('actor_user_id', $actor->getKey())
            ->where('target_company_id', $companyId)
            ->where('scope_type', $scope->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });

        return $lock
            ? $query->lockForUpdate()->first() !== null
            : $query->exists();
    }

    private function constrainToCurrentGrant(
        Builder $query,
        User $actor,
        CompanyAccessScope $scope,
    ): void {
        $query->where('actor_user_id', $actor->getKey())
            ->where('scope_type', $scope->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    private function authorizePermission(User $actor, SystemPermissionCode $permission): void
    {
        $this->assertDataellaEmployee($actor);
        Gate::forUser($actor)->authorize($permission->value);
    }

    private function assertDataellaEmployee(User $actor): void
    {
        if (! $this->isActiveDataellaEmployee($actor)) {
            throw new AuthorizationException;
        }
    }

    private function isActiveDataellaEmployee(User $actor): bool
    {
        return $actor->isActive()
            && $actor->identity_type === IdentityType::DataellaEmployee;
    }

    private function hasGlobalClientScope(User $actor): bool
    {
        return $actor->can(SystemPermissionCode::ClientsManageGlobal->value);
    }

    private function lockActor(User $actor): User
    {
        $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());
        $this->assertDataellaEmployee($lockedActor);

        return $lockedActor;
    }

    private function permissionForScope(CompanyAccessScope $scope): SystemPermissionCode
    {
        return match ($scope) {
            CompanyAccessScope::ClientAdministration => SystemPermissionCode::ClientsManage,
            CompanyAccessScope::Commercial => SystemPermissionCode::CommercialPortfolioAssign,
        };
    }

    /**
     * @return list<string>
     */
    private function eligibleRoleCodes(CompanyAccessScope $scope): array
    {
        return match ($scope) {
            CompanyAccessScope::Commercial => [RoleCode::DataellaCommercial->value],
            CompanyAccessScope::ClientAdministration => [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
            ],
        };
    }

    private function grantIsEffectiveAt(DataellaCompanyAccessGrant $grant, Carbon $at): bool
    {
        return $grant->revoked_at === null
            && $grant->starts_at !== null
            && $grant->starts_at->lessThanOrEqualTo($at)
            && ($grant->expires_at === null || $grant->expires_at->greaterThan($at));
    }

    /**
     * @return array<string, mixed>
     */
    private function grantSnapshot(DataellaCompanyAccessGrant $grant): array
    {
        return [
            'actor_user_id' => $grant->actor_user_id,
            'target_company_id' => $grant->target_company_id,
            'scope_type' => $grant->scope_type->value,
            'starts_at' => $grant->starts_at?->toIso8601String(),
            'expires_at' => $grant->expires_at?->toIso8601String(),
            'revoked_at' => $grant->revoked_at?->toIso8601String(),
            'assigned_by_user_id' => $grant->assigned_by_user_id,
            'revoked_by_user_id' => $grant->revoked_by_user_id,
            'assignment_reason' => $grant->assignment_reason,
            'revocation_reason' => $grant->revocation_reason,
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function recordAudit(
        User $actor,
        ?Company $company,
        ?User $target,
        ?DataellaCompanyAccessGrant $grant,
        CompanyAdministrationAuditAction $action,
        CompanyAdministrationAuditResult $result,
        ?CompanyAccessScope $scope,
        ?string $reason,
        array $metadata = [],
    ): CompanyAdministrationAudit {
        return CompanyAdministrationAudit::query()->create([
            'actor_user_id' => $actor->getKey(),
            'company_id' => $company?->getKey(),
            'target_user_id' => $target?->getKey(),
            'grant_id' => $grant?->getKey(),
            'action' => $action,
            'scope_type' => $scope,
            'result' => $result,
            'reason' => $reason,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  list<array{email: string, is_primary?: bool}>  $emails
     */
    private function syncCompanyEmails(Company $company, array $emails): bool
    {
        $normalized = [];
        $hasPrimary = false;

        foreach ($emails as $item) {
            $addr = mb_strtolower(trim((string) ($item['email'] ?? '')));
            if ($addr === '') {
                continue;
            }

            $isPrimary = (bool) ($item['is_primary'] ?? false);
            if ($isPrimary) {
                $hasPrimary = true;
            }

            $normalized[$addr] = $isPrimary;
        }

        if ($normalized !== [] && ! $hasPrimary) {
            $firstKey = array_key_first($normalized);
            $normalized[$firstKey] = true;
        }

        $current = $company->emails()->get()->mapWithKeys(
            fn (CompanyEmail $row): array => [mb_strtolower($row->email) => (bool) $row->is_primary],
        )->all();

        if ($current === $normalized) {
            return false;
        }

        $company->emails()->delete();

        foreach ($normalized as $addr => $isPrimary) {
            $company->emails()->create([
                'email' => $addr,
                'is_primary' => $isPrimary,
            ]);
        }

        return true;
    }
}
