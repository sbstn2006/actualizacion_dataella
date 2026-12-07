<?php

namespace App\Services\Rbac;

use App\Enums\ContractEventAction;
use App\Enums\ContractPeriodStatus;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Enums\UserAccessAssignmentEventAction;
use App\Enums\UserAccessAssignmentStatus;
use App\Models\Company;
use App\Models\ContractModuleItemEvent;
use App\Models\ContractPeriod;
use App\Models\ContractPeriodEvent;
use App\Models\ContractPeriodSuspension;
use App\Models\ContractProductItemEvent;
use App\Models\Module;
use App\Models\ModuleAction;
use App\Models\User;
use App\Models\UserAccessAssignmentEvent;
use App\Models\UserActionAssignment;
use App\Models\UserModuleAssignment;
use App\Services\Contracts\ContractManagementService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserAccessAssignmentService
{
    private const int PAGE_SIZE = 25;

    public function __construct(
        private readonly CompanyAdministrationService $companyAdministration,
        private readonly ContractManagementService $contractManagement,
    ) {}

    /**
     * @return array{
     *     company: Company,
     *     users: LengthAwarePaginator,
     *     eligible_users: Collection<int, User>,
     *     modules: Collection<int, Module>,
     *     coverage: list<array{id: int, name: string, code: string, sources: list<array<string, int|string|null>>}>,
     *     history: Collection<int, UserAccessAssignmentEvent>
     * }
     */
    public function companyAccess(User $actor, int $companyId): array
    {
        $company = $this->companyForActor($actor, $companyId, false, false);
        $now = now();
        $canManage = $actor->can(SystemPermissionCode::CompanyUsersManage->value)
            && $actor->can(SystemPermissionCode::UserModuleAssignmentsManage->value);
        $coverage = $this->contractManagement->coverageForAuthorizedCompany($company, $now);
        $coverageByModule = collect($coverage)->keyBy('id');
        $windowStarts = $this->coverageWindowStarts($company, $now);
        $users = User::query()
            ->where('company_id', $company->getKey())
            ->where('identity_type', IdentityType::CompanyEmployee->value)
            ->with('role:id,name,code,status')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PAGE_SIZE)
            ->withQueryString();

        $assignments = UserModuleAssignment::query()
            ->where('company_id', $company->getKey())
            ->whereIn('user_id', $users->getCollection()->modelKeys())
            ->with('actionAssignments.moduleAction')
            ->get()
            ->groupBy('user_id');
        $moduleIds = collect($coverage)
            ->pluck('id')
            ->merge($assignments->flatten()->pluck('module_id'))
            ->unique()
            ->values()
            ->all();
        $modules = Module::query()
            ->whereKey($moduleIds)
            ->with(['actions' => function (Relation $query): void {
                $query->orderBy('name')->orderBy('id');
            }])
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $users->through(function (User $user) use ($assignments, $coverageByModule, $modules, $windowStarts): array {
            $userAssignments = $assignments->get($user->getKey(), collect())->keyBy('module_id');

            return [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'isActive' => $user->isActive(),
                'role' => $user->role ? [
                    'name' => $user->role->name,
                    'code' => $user->role->code,
                    'isActive' => $user->role->status === RecordStatus::Active,
                ] : null,
                'modules' => $modules->map(function (Module $module) use (
                    $user,
                    $userAssignments,
                    $coverageByModule,
                    $windowStarts,
                ): array {
                    $assignment = $userAssignments->get($module->getKey());
                    $covered = $coverageByModule->has($module->getKey());
                    $windowStart = $windowStarts[$module->getKey()] ?? null;
                    $state = $this->moduleState($assignment, $covered, $windowStart);

                    return [
                        'id' => (int) $module->getKey(),
                        'name' => $module->name,
                        'code' => $module->code,
                        'isActive' => $module->status === RecordStatus::Active,
                        'covered' => $covered,
                        'sources' => $coverageByModule->get($module->getKey())['sources'] ?? [],
                        'state' => $state,
                        'canAssign' => $user->isActive()
                            && $user->role?->status === RecordStatus::Active
                            && $module->status === RecordStatus::Active
                            && $covered
                            && $state !== 'active',
                        'canRevoke' => $assignment?->status === UserAccessAssignmentStatus::Active,
                        'actions' => $module->actions->map(function (ModuleAction $action) use (
                            $assignment,
                            $state,
                            $windowStart,
                        ): array {
                            $actionAssignment = $assignment?->actionAssignments
                                ->firstWhere('module_action_id', $action->getKey());

                            return [
                                'id' => (int) $action->getKey(),
                                'name' => $action->name,
                                'code' => $action->code,
                                'isActive' => $action->status === RecordStatus::Active,
                                'state' => $this->actionState(
                                    $actionAssignment,
                                    $assignment,
                                    $state,
                                    $windowStart,
                                ),
                                'canAssign' => $action->status === RecordStatus::Active
                                    && $state === 'active'
                                    && $actionAssignment?->status !== UserAccessAssignmentStatus::Active,
                                'canRevoke' => $actionAssignment?->status === UserAccessAssignmentStatus::Active,
                            ];
                        })->values()->all(),
                    ];
                })->values()->all(),
            ];
        });
        $eligibleUsers = $canManage
            ? User::query()
                ->whereNull('company_id')
                ->where('identity_type', IdentityType::CompanyEmployee->value)
                ->where('idEstado', User::ACTIVE_STATE_ID)
                ->whereHas('role', function (Builder $query): void {
                    $query->where('status', RecordStatus::Active->value)
                        ->whereIn('code', [
                            RoleCode::CompanyAdministrator->value,
                            RoleCode::OperationalUser->value,
                        ]);
                })
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name', 'email'])
            : collect();

        return [
            'company' => $company,
            'users' => $users,
            'eligible_users' => $eligibleUsers,
            'modules' => $modules,
            'coverage' => $coverage,
            'canManage' => $canManage,
            'history' => UserAccessAssignmentEvent::query()
                ->where('company_id', $company->getKey())
                ->with([
                    'actor:id,name',
                    'targetUser:id,name,email',
                    'module:id,name',
                    'moduleAction:id,name',
                ])
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
        ];
    }

    public function companyForUserAdministration(User $actor, int $companyId, bool $write): Company
    {
        $company = $this->companyForActor($actor, $companyId, $write, $write);
        $this->authorizePermission($actor, SystemPermissionCode::CompanyUsersManage);
        $this->authorizePermission($actor, SystemPermissionCode::UserModuleAssignmentsManage);

        return $company;
    }

    public function associateCompanyUser(User $actor, int $companyId, int $userId, string $reason): User
    {
        return DB::transaction(function () use ($actor, $companyId, $userId, $reason): User {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForActor($lockedActor, $companyId, true, true);
            $this->authorizePermission($lockedActor, SystemPermissionCode::CompanyUsersManage);
            $target = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->first();

            if ($target === null || $target->is($lockedActor)) {
                throw ValidationException::withMessages([
                    'user_id' => 'No se encontró una identidad elegible para asociar.',
                ]);
            }

            if (! $this->isEligibleCompanyUser($target)
                || $target->identity_type !== IdentityType::CompanyEmployee) {
                throw ValidationException::withMessages([
                    'user_id' => 'La identidad debe estar activa, ser empleado de empresa y no pertenecer ya a otra empresa.',
                ]);
            }

            if ((int) $target->company_id === (int) $company->getKey()) {
                $this->recordEvent(
                    $lockedActor,
                    $company,
                    $target,
                    UserAccessAssignmentEventAction::CompanyUserAssociated,
                    'unchanged',
                    $reason,
                );

                return $target;
            }

            if ($target->company_id !== null) {
                throw ValidationException::withMessages([
                    'user_id' => 'La identidad ya pertenece a otra empresa y no puede trasladarse.',
                ]);
            }

            $target->forceFill(['company_id' => $company->getKey()])->save();
            $this->recordEvent(
                $lockedActor,
                $company,
                $target,
                UserAccessAssignmentEventAction::CompanyUserAssociated,
                'succeeded',
                $reason,
            );

            return $target;
        });
    }

    public function assignModule(
        User $actor,
        int $companyId,
        int $userId,
        int $moduleId,
        string $reason,
        ?int $companyRoleId = null,
    ): UserModuleAssignment {
        return DB::transaction(function () use (
            $actor,
            $companyId,
            $userId,
            $moduleId,
            $reason,
            $companyRoleId,
        ): UserModuleAssignment {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForActor($lockedActor, $companyId, true, true);
            $this->authorizePermission($lockedActor, SystemPermissionCode::UserModuleAssignmentsManage);
            $target = $this->eligibleTarget($lockedActor, $company, $userId);
            $module = Module::query()->lockForUpdate()->findOrFail($moduleId);

            if ($module->status !== RecordStatus::Active) {
                throw ValidationException::withMessages([
                    'module' => 'No se pueden asignar módulos inactivos.',
                ]);
            }

            $now = now();
            $coverage = $this->contractManagement->coverageForAuthorizedCompany($company, $now);
            $isCovered = collect($coverage)->contains(
                fn (array $coveredModule): bool => (int) $coveredModule['id'] === (int) $module->getKey(),
            );
            $windowStart = $this->coverageWindowStarts($company, $now)[$module->getKey()] ?? null;

            if (! $isCovered || $windowStart === null) {
                throw ValidationException::withMessages([
                    'module' => 'El módulo no tiene cobertura contractual vigente para esta empresa.',
                ]);
            }

            $assignment = UserModuleAssignment::query()
                ->where('company_id', $company->getKey())
                ->where('user_id', $target->getKey())
                ->where('module_id', $module->getKey())
                ->lockForUpdate()
                ->first();

            if ($assignment === null) {
                $assignment = UserModuleAssignment::query()->create([
                    'user_id' => $target->getKey(),
                    'company_id' => $company->getKey(),
                    'company_role_id' => $companyRoleId,
                    'module_id' => $module->getKey(),
                    'status' => UserAccessAssignmentStatus::Active,
                    'confirmed_at' => $now,
                    'granted_by_user_id' => $lockedActor->getKey(),
                ]);
                $action = UserAccessAssignmentEventAction::ModuleAssigned;
                $result = 'succeeded';
            } elseif ($assignment->status === UserAccessAssignmentStatus::Active
                && $assignment->confirmed_at->greaterThanOrEqualTo($windowStart)) {
                if ($assignment->company_role_id !== $companyRoleId) {
                    $assignment->company_role_id = $companyRoleId;
                    $assignment->save();
                }

                $action = UserAccessAssignmentEventAction::ModuleAssigned;
                $result = 'unchanged';
            } else {
                $wasRevoked = $assignment->status === UserAccessAssignmentStatus::Revoked;
                $assignment->status = UserAccessAssignmentStatus::Active;
                $assignment->confirmed_at = $now;
                $assignment->granted_by_user_id = $lockedActor->getKey();
                $assignment->company_role_id = $companyRoleId;
                $assignment->revoked_at = null;
                $assignment->revoked_by_user_id = null;
                $assignment->revocation_reason = null;
                $assignment->save();
                $action = $wasRevoked
                    ? UserAccessAssignmentEventAction::ModuleAssigned
                    : UserAccessAssignmentEventAction::ModuleConfirmed;
                $result = 'succeeded';
            }

            $this->recordEvent(
                $lockedActor,
                $company,
                $target,
                $action,
                $result,
                $reason,
                $assignment,
                null,
                $module,
            );

            return $assignment;
        });
    }

    public function revokeModule(
        User $actor,
        int $companyId,
        int $userId,
        int $moduleId,
        string $reason,
    ): void {
        DB::transaction(function () use ($actor, $companyId, $userId, $moduleId, $reason): void {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForActor($lockedActor, $companyId, true, true);
            $this->authorizePermission($lockedActor, SystemPermissionCode::UserModuleAssignmentsManage);
            $target = $this->eligibleTarget($lockedActor, $company, $userId);
            $module = Module::query()->findOrFail($moduleId);
            $assignment = UserModuleAssignment::query()
                ->where('company_id', $company->getKey())
                ->where('user_id', $target->getKey())
                ->where('module_id', $module->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $result = $assignment->status === UserAccessAssignmentStatus::Revoked
                ? 'unchanged'
                : 'succeeded';

            if ($result === 'succeeded') {
                $assignment->status = UserAccessAssignmentStatus::Revoked;
                $assignment->revoked_at = now();
                $assignment->revoked_by_user_id = $lockedActor->getKey();
                $assignment->revocation_reason = $reason;
                $assignment->save();
            }

            $this->recordEvent(
                $lockedActor,
                $company,
                $target,
                UserAccessAssignmentEventAction::ModuleRevoked,
                $result,
                $reason,
                $assignment,
                null,
                $module,
            );
        });
    }

    public function assignAction(
        User $actor,
        int $companyId,
        int $userId,
        int $moduleId,
        int $actionId,
        string $reason,
        ?int $companyRoleId = null,
    ): UserActionAssignment {
        return DB::transaction(function () use (
            $actor,
            $companyId,
            $userId,
            $moduleId,
            $actionId,
            $reason,
            $companyRoleId,
        ): UserActionAssignment {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForActor($lockedActor, $companyId, true, true);
            $this->authorizePermission($lockedActor, SystemPermissionCode::UserModuleAssignmentsManage);
            $target = $this->eligibleTarget($lockedActor, $company, $userId);
            $module = Module::query()->lockForUpdate()->findOrFail($moduleId);
            $now = now();
            $coverage = $this->contractManagement->coverageForAuthorizedCompany($company, $now);
            $isCovered = collect($coverage)->contains(
                fn (array $coveredModule): bool => (int) $coveredModule['id'] === (int) $module->getKey(),
            );
            $windowStart = $this->coverageWindowStarts($company, $now)[$module->getKey()] ?? null;

            if ($module->status !== RecordStatus::Active || ! $isCovered || $windowStart === null) {
                throw ValidationException::withMessages([
                    'module' => 'El módulo no está activo y cubierto para esta empresa.',
                ]);
            }

            $moduleAssignment = UserModuleAssignment::query()
                ->where('company_id', $company->getKey())
                ->where('user_id', $target->getKey())
                ->where('module_id', $module->getKey())
                ->lockForUpdate()
                ->first();

            if ($moduleAssignment === null
                || $moduleAssignment->status !== UserAccessAssignmentStatus::Active
                || $moduleAssignment->confirmed_at->lessThan($windowStart)) {
                throw ValidationException::withMessages([
                    'module' => 'Debe existir una asignación de módulo vigente y confirmada antes de asignar acciones.',
                ]);
            }

            $moduleAction = ModuleAction::query()
                ->where('module_id', $module->getKey())
                ->whereKey($actionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($moduleAction->status !== RecordStatus::Active) {
                throw ValidationException::withMessages([
                    'action' => 'No se pueden asignar acciones inactivas.',
                ]);
            }

            $assignment = UserActionAssignment::query()
                ->where('user_module_assignment_id', $moduleAssignment->getKey())
                ->where('module_action_id', $moduleAction->getKey())
                ->lockForUpdate()
                ->first();

            if ($assignment === null) {
                $assignment = UserActionAssignment::query()->create([
                    'user_module_assignment_id' => $moduleAssignment->getKey(),
                    'module_action_id' => $moduleAction->getKey(),
                    'module_id' => $module->getKey(),
                    'company_role_id' => $companyRoleId,
                    'status' => UserAccessAssignmentStatus::Active,
                    'confirmed_at' => $now,
                    'granted_by_user_id' => $lockedActor->getKey(),
                ]);
                $action = UserAccessAssignmentEventAction::ActionAssigned;
                $result = 'succeeded';
            } elseif ($assignment->status === UserAccessAssignmentStatus::Active
                && $assignment->confirmed_at->greaterThanOrEqualTo($moduleAssignment->confirmed_at)) {
                if ($assignment->company_role_id !== $companyRoleId) {
                    $assignment->company_role_id = $companyRoleId;
                    $assignment->save();
                }

                $action = UserAccessAssignmentEventAction::ActionAssigned;
                $result = 'unchanged';
            } else {
                $wasRevoked = $assignment->status === UserAccessAssignmentStatus::Revoked;
                $assignment->status = UserAccessAssignmentStatus::Active;
                $assignment->confirmed_at = $now;
                $assignment->granted_by_user_id = $lockedActor->getKey();
                $assignment->company_role_id = $companyRoleId;
                $assignment->revoked_at = null;
                $assignment->revoked_by_user_id = null;
                $assignment->revocation_reason = null;
                $assignment->save();
                $action = $wasRevoked
                    ? UserAccessAssignmentEventAction::ActionAssigned
                    : UserAccessAssignmentEventAction::ActionConfirmed;
                $result = 'succeeded';
            }

            $this->recordEvent(
                $lockedActor,
                $company,
                $target,
                $action,
                $result,
                $reason,
                $moduleAssignment,
                $assignment,
                $module,
                $moduleAction,
            );

            return $assignment;
        });
    }

    public function revokeAction(
        User $actor,
        int $companyId,
        int $userId,
        int $moduleId,
        int $actionId,
        string $reason,
    ): void {
        DB::transaction(function () use ($actor, $companyId, $userId, $moduleId, $actionId, $reason): void {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForActor($lockedActor, $companyId, true, true);
            $this->authorizePermission($lockedActor, SystemPermissionCode::UserModuleAssignmentsManage);
            $target = $this->eligibleTarget($lockedActor, $company, $userId);
            $moduleAssignment = UserModuleAssignment::query()
                ->where('company_id', $company->getKey())
                ->where('user_id', $target->getKey())
                ->where('module_id', $moduleId)
                ->lockForUpdate()
                ->firstOrFail();
            $moduleAction = ModuleAction::query()
                ->where('module_id', $moduleId)
                ->whereKey($actionId)
                ->firstOrFail();
            $assignment = UserActionAssignment::query()
                ->where('user_module_assignment_id', $moduleAssignment->getKey())
                ->where('module_action_id', $moduleAction->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $result = $assignment->status === UserAccessAssignmentStatus::Revoked
                ? 'unchanged'
                : 'succeeded';

            if ($result === 'succeeded') {
                $assignment->status = UserAccessAssignmentStatus::Revoked;
                $assignment->revoked_at = now();
                $assignment->revoked_by_user_id = $lockedActor->getKey();
                $assignment->revocation_reason = $reason;
                $assignment->save();
            }

            $this->recordEvent(
                $lockedActor,
                $company,
                $target,
                UserAccessAssignmentEventAction::ActionRevoked,
                $result,
                $reason,
                $moduleAssignment,
                $assignment,
                $moduleAction->module,
                $moduleAction,
            );
        });
    }

    public function canUseModule(User $user, int $moduleId): bool
    {
        if (! $this->isEligibleCompanyUser($user) || $user->company_id === null) {
            return false;
        }

        $module = Module::query()
            ->whereKey($moduleId)
            ->where('status', RecordStatus::Active->value)
            ->first();
        $company = Company::query()->find($user->company_id);

        if ($module === null || $company === null) {
            return false;
        }

        $now = now();
        $isCovered = collect($this->contractManagement->coverageForAuthorizedCompany($company, $now))
            ->contains(fn (array $coveredModule): bool => (int) $coveredModule['id'] === $moduleId);

        if (! $isCovered) {
            return false;
        }

        $windowStart = $this->coverageWindowStarts($company, $now)[$moduleId] ?? null;
        $assignment = UserModuleAssignment::query()
            ->where('company_id', $company->getKey())
            ->where('user_id', $user->getKey())
            ->where('module_id', $moduleId)
            ->where('status', UserAccessAssignmentStatus::Active->value)
            ->first();

        return $this->moduleAssignmentIsEffective($user, $company, $module, $assignment, $windowStart);
    }

    /**
     * @return list<array{id: int, name: string, code: string, actions: list<array{id: int, name: string, code: string}>}>
     */
    public function effectiveAssignmentsFor(User $user, Company $company): array
    {
        if ((int) $user->company_id !== (int) $company->getKey()
            || ! $this->isEligibleCompanyUser($user)) {
            return [];
        }

        $now = now();
        $coverage = collect($this->contractManagement->coverageForAuthorizedCompany($company, $now))
            ->keyBy('id');
        $windowStarts = $this->coverageWindowStarts($company, $now);
        $assignments = UserModuleAssignment::query()
            ->where('company_id', $company->getKey())
            ->where('user_id', $user->getKey())
            ->where('status', UserAccessAssignmentStatus::Active->value)
            ->with(['module', 'actionAssignments.moduleAction'])
            ->get();
        $effectiveModules = [];

        foreach ($assignments as $assignment) {
            $module = $assignment->module;
            $moduleId = (int) $assignment->module_id;
            $windowStart = $windowStarts[$moduleId] ?? null;

            if ($module === null
                || ! $coverage->has($moduleId)
                || ! $this->moduleAssignmentIsEffective($user, $company, $module, $assignment, $windowStart)) {
                continue;
            }

            $actions = $assignment->actionAssignments
                ->filter(function (UserActionAssignment $actionAssignment) use ($assignment, $windowStart): bool {
                    $action = $actionAssignment->moduleAction;

                    return $action !== null
                        && $action->status === RecordStatus::Active
                        && $actionAssignment->status === UserAccessAssignmentStatus::Active
                        && $windowStart !== null
                        && $actionAssignment->confirmed_at->greaterThanOrEqualTo($windowStart)
                        && $actionAssignment->confirmed_at->greaterThanOrEqualTo($assignment->confirmed_at);
                })
                ->map(fn (UserActionAssignment $actionAssignment): array => [
                    'id' => (int) $actionAssignment->module_action_id,
                    'name' => $actionAssignment->moduleAction->name,
                    'code' => $actionAssignment->moduleAction->code,
                ])
                ->values()
                ->all();

            $effectiveModules[] = [
                'id' => $moduleId,
                'name' => $module->name,
                'code' => $module->code,
                'actions' => $actions,
            ];
        }

        return $effectiveModules;
    }

    public function canUseAction(User $user, int $actionId): bool
    {
        if (! $this->isEligibleCompanyUser($user) || $user->company_id === null) {
            return false;
        }

        $action = ModuleAction::query()
            ->whereKey($actionId)
            ->where('status', RecordStatus::Active->value)
            ->first();

        if ($action === null || ! $this->canUseModule($user, (int) $action->module_id)) {
            return false;
        }

        $assignment = UserActionAssignment::query()
            ->where('module_action_id', $action->getKey())
            ->where('module_id', $action->module_id)
            ->where('status', UserAccessAssignmentStatus::Active->value)
            ->whereHas('moduleAssignment', function (Builder $query) use ($user, $action): void {
                $query->where('user_id', $user->getKey())
                    ->where('company_id', $user->company_id)
                    ->where('module_id', $action->module_id)
                    ->where('status', UserAccessAssignmentStatus::Active->value);
            })
            ->with('moduleAssignment')
            ->first();

        if ($assignment === null) {
            return false;
        }

        $company = Company::query()->find($user->company_id);
        $windowStart = $company === null ? null : ($this->coverageWindowStarts($company, now())[$action->module_id] ?? null);

        return $windowStart !== null
            && $assignment->confirmed_at->greaterThanOrEqualTo($windowStart)
            && $assignment->confirmed_at->greaterThanOrEqualTo($assignment->moduleAssignment->confirmed_at);
    }

    private function companyForActor(User $actor, int $companyId, bool $write, bool $lock): Company
    {
        $roleCode = $this->activeRoleCode($actor);

        if (! $actor->isActive() || $roleCode === null) {
            throw new AuthorizationException;
        }

        $isDataellaManager = $actor->identity_type === IdentityType::DataellaEmployee
            && in_array($roleCode, [
                RoleCode::Root->value,
                RoleCode::DataellaAdministrator->value,
            ], true);
        $isCommercial = $actor->identity_type === IdentityType::DataellaEmployee
            && $roleCode === RoleCode::DataellaCommercial->value;
        $isCompanyAdministrator = $actor->identity_type === IdentityType::CompanyEmployee
            && $roleCode === RoleCode::CompanyAdministrator->value;

        if ($isCommercial) {
            if ($write || ! $actor->can(SystemPermissionCode::PurchaseOrdersManage->value)) {
                throw new AuthorizationException;
            }
        } elseif ($isCompanyAdministrator) {
            if (! $actor->can(SystemPermissionCode::CompanyUsersManage->value)
                || ! $actor->can(SystemPermissionCode::UserModuleAssignmentsManage->value)) {
                throw new AuthorizationException;
            }
        } elseif ($isDataellaManager) {
            if (! $actor->can(SystemPermissionCode::CompanyUsersManage->value)
                || ! $actor->can(SystemPermissionCode::UserModuleAssignmentsManage->value)
                || ! $actor->can(SystemPermissionCode::ClientsManage->value)) {
                throw new AuthorizationException;
            }
        } else {
            throw new AuthorizationException;
        }

        $query = Company::query();

        if ($lock) {
            $query->lockForUpdate();
        }

        $company = $query->findOrFail($companyId);

        if ($isCompanyAdministrator) {
            abort_unless((int) $actor->company_id === (int) $company->getKey(), 404);
        } elseif ($isCommercial) {
            if (! $this->contractManagement->canViewContracts($actor, $company)) {
                abort(404);
            }
        } elseif (! $this->companyAdministration->canManageCompany($actor, $company)) {
            abort(404);
        }

        if ($write && $company->status !== RecordStatus::Active) {
            throw ValidationException::withMessages([
                'company' => 'No se pueden modificar asignaciones de una empresa inactiva.',
            ]);
        }

        return $company;
    }

    private function lockActor(User $actor): User
    {
        $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());

        if (! $lockedActor->isActive() || $this->activeRoleCode($lockedActor) === null) {
            throw new AuthorizationException;
        }

        return $lockedActor;
    }

    private function authorizePermission(User $actor, SystemPermissionCode $permission): void
    {
        if (! $actor->can($permission->value)) {
            throw new AuthorizationException;
        }
    }

    private function eligibleTarget(User $actor, Company $company, int $userId): User
    {
        $target = User::query()->lockForUpdate()->findOrFail($userId);
        abort_unless((int) $target->company_id === (int) $company->getKey(), 404);

        if (! $this->isEligibleCompanyUser($target)) {
            throw ValidationException::withMessages([
                'user' => 'El usuario debe ser un empleado de empresa activo con un rol vigente compatible.',
            ]);
        }

        return $target;
    }

    private function isEligibleCompanyUser(User $user): bool
    {
        return $user->isActive()
            && $user->identity_type === IdentityType::CompanyEmployee
            && in_array($this->activeRoleCode($user), [
                RoleCode::CompanyAdministrator->value,
                RoleCode::OperationalUser->value,
            ], true);
    }

    private function moduleAssignmentIsEffective(
        User $user,
        Company $company,
        Module $module,
        ?UserModuleAssignment $assignment,
        ?Carbon $windowStart,
    ): bool {
        return (int) $user->company_id === (int) $company->getKey()
            && $this->isEligibleCompanyUser($user)
            && $module->status === RecordStatus::Active
            && $assignment !== null
            && $assignment->status === UserAccessAssignmentStatus::Active
            && $windowStart !== null
            && $assignment->confirmed_at->greaterThanOrEqualTo($windowStart);
    }

    private function activeRoleCode(User $user): ?string
    {
        return $user->role()
            ->where('status', RecordStatus::Active->value)
            ->value('code');
    }

    private function moduleState(
        ?UserModuleAssignment $assignment,
        bool $covered,
        ?Carbon $windowStart,
    ): string {
        if ($assignment === null) {
            return 'unassigned';
        }

        if ($assignment->status === UserAccessAssignmentStatus::Revoked) {
            return 'revoked';
        }

        if (! $covered || $windowStart === null) {
            return 'without_coverage';
        }

        return $assignment->confirmed_at->lessThan($windowStart)
            ? 'requires_confirmation'
            : 'active';
    }

    private function actionState(
        ?UserActionAssignment $assignment,
        ?UserModuleAssignment $moduleAssignment,
        string $moduleState,
        ?Carbon $windowStart,
    ): string {
        if ($assignment === null) {
            return $moduleState === 'active' ? 'unassigned' : 'module_not_active';
        }

        if ($assignment->status === UserAccessAssignmentStatus::Revoked) {
            return 'revoked';
        }

        if ($moduleState !== 'active' || $moduleAssignment === null || $windowStart === null) {
            return 'module_not_active';
        }

        return $assignment->confirmed_at->greaterThanOrEqualTo($moduleAssignment->confirmed_at)
            && $assignment->confirmed_at->greaterThanOrEqualTo($windowStart)
            ? 'active'
            : 'requires_confirmation';
    }

    /**
     * @return array<int, Carbon>
     */
    private function coverageWindowStarts(Company $company, Carbon $at): array
    {
        $periods = ContractPeriod::query()
            ->where('company_id', $company->getKey())
            ->with([
                'events' => function (Relation $query): void {
                    $query->where('action', ContractEventAction::Cancelled->value);
                },
                'suspensions',
                'productItems.moduleSnapshots',
                'productItems.events' => function (Relation $query): void {
                    $query->where('action', ContractEventAction::Cancelled->value);
                },
                'moduleItems.events' => function (Relation $query): void {
                    $query->where('action', ContractEventAction::Cancelled->value);
                },
            ])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
        $intervalsByModule = [];

        foreach ($periods as $period) {
            if (! in_array($period->status, [
                ContractPeriodStatus::Active,
                ContractPeriodStatus::Suspended,
                ContractPeriodStatus::Expired,
                ContractPeriodStatus::Cancelled,
            ], true)) {
                continue;
            }

            $periodCancellation = $this->cancellationTime($period->events, $at);

            if ($period->status === ContractPeriodStatus::Cancelled && $periodCancellation === null) {
                continue;
            }

            $periodStart = $period->starts_at->copy();
            $periodEnd = $periodCancellation === null
                ? $period->ends_at->copy()
                : $this->earlierDate($period->ends_at, $periodCancellation);

            if ($periodStart->greaterThanOrEqualTo($periodEnd)) {
                continue;
            }

            foreach ($period->productItems as $item) {
                $itemCancellation = $this->cancellationTime($item->events, $at);
                $sourceEnd = $itemCancellation === null
                    ? $periodEnd
                    : $this->earlierDate($periodEnd, $itemCancellation);
                $sourceStart = $this->laterDate($periodStart, $item->created_at);

                foreach ($item->moduleSnapshots as $snapshot) {
                    $this->appendUnSuspendedIntervals(
                        $intervalsByModule,
                        (int) $snapshot->module_id,
                        $sourceStart,
                        $sourceEnd,
                        $period->suspensions,
                        $at,
                    );
                }
            }

            foreach ($period->moduleItems as $item) {
                $itemCancellation = $this->cancellationTime($item->events, $at);
                $sourceEnd = $itemCancellation === null
                    ? $periodEnd
                    : $this->earlierDate($periodEnd, $itemCancellation);
                $sourceStart = $this->laterDate($periodStart, $item->created_at);

                $this->appendUnSuspendedIntervals(
                    $intervalsByModule,
                    (int) $item->module_id,
                    $sourceStart,
                    $sourceEnd,
                    $period->suspensions,
                    $at,
                );
            }
        }

        $starts = [];

        foreach ($intervalsByModule as $moduleId => $intervals) {
            usort($intervals, fn (array $left, array $right): int => $left['start'] <=> $right['start']);
            $windowStart = null;
            $windowEnd = null;

            foreach ($intervals as $interval) {
                if ($windowStart === null) {
                    $windowStart = $interval['start'];
                    $windowEnd = $interval['end'];

                    continue;
                }

                if ($interval['start']->lessThanOrEqualTo($windowEnd)) {
                    $windowEnd = $this->laterDate($windowEnd, $interval['end']);

                    continue;
                }

                if ($windowStart->lessThanOrEqualTo($at) && $windowEnd->greaterThan($at)) {
                    $starts[(int) $moduleId] = $windowStart;
                    break;
                }

                $windowStart = $interval['start'];
                $windowEnd = $interval['end'];
            }

            if (! isset($starts[(int) $moduleId])
                && $windowStart !== null
                && $windowStart->lessThanOrEqualTo($at)
                && $windowEnd->greaterThan($at)) {
                $starts[(int) $moduleId] = $windowStart;
            }
        }

        return $starts;
    }

    /**
     * @param  array<int, list<array{start: Carbon, end: Carbon}>>  $intervalsByModule
     * @param  Collection<int, ContractPeriodSuspension>  $suspensions
     */
    private function appendUnSuspendedIntervals(
        array &$intervalsByModule,
        int $moduleId,
        Carbon $start,
        Carbon $end,
        Collection $suspensions,
        Carbon $at,
    ): void {
        if ($start->greaterThanOrEqualTo($end)) {
            return;
        }

        $cursor = $start->copy();

        foreach ($suspensions->sortBy('suspended_at') as $suspension) {
            $suspendedAt = $suspension->suspended_at;
            $resumedAt = $suspension->resumed_at;

            if ($suspendedAt->greaterThanOrEqualTo($end) || $suspendedAt->greaterThan($at)) {
                continue;
            }

            if ($resumedAt === null || $resumedAt->greaterThan($at)) {
                $segmentEnd = $this->earlierDate($end, $suspendedAt);

                if ($cursor->lessThan($segmentEnd)) {
                    $intervalsByModule[$moduleId][] = [
                        'start' => $cursor->copy(),
                        'end' => $segmentEnd,
                    ];
                }

                return;
            }

            if ($resumedAt->lessThanOrEqualTo($cursor)) {
                continue;
            }

            $segmentEnd = $this->earlierDate($end, $suspendedAt);

            if ($cursor->lessThan($segmentEnd)) {
                $intervalsByModule[$moduleId][] = [
                    'start' => $cursor->copy(),
                    'end' => $segmentEnd,
                ];
            }

            $cursor = $this->laterDate($cursor, $resumedAt);

            if ($cursor->greaterThanOrEqualTo($end)) {
                return;
            }
        }

        if ($cursor->lessThan($end)) {
            $intervalsByModule[$moduleId][] = [
                'start' => $cursor,
                'end' => $end->copy(),
            ];
        }
    }

    /**
     * @param  Collection<int, ContractPeriodEvent|ContractProductItemEvent|ContractModuleItemEvent>  $events
     */
    private function cancellationTime(Collection $events, Carbon $at): ?Carbon
    {
        $event = $events
            ->filter(fn (ContractPeriodEvent|ContractProductItemEvent|ContractModuleItemEvent $event): bool => $event->effective_at->lessThanOrEqualTo($at))
            ->sortBy('effective_at')
            ->first();

        return $event?->effective_at;
    }

    private function earlierDate(Carbon $left, Carbon $right): Carbon
    {
        return $left->lessThanOrEqualTo($right) ? $left->copy() : $right->copy();
    }

    private function laterDate(Carbon $left, Carbon $right): Carbon
    {
        return $left->greaterThanOrEqualTo($right) ? $left->copy() : $right->copy();
    }

    private function recordEvent(
        User $actor,
        Company $company,
        User $target,
        UserAccessAssignmentEventAction $action,
        string $result,
        string $reason,
        ?UserModuleAssignment $moduleAssignment = null,
        ?UserActionAssignment $actionAssignment = null,
        ?Module $module = null,
        ?ModuleAction $moduleAction = null,
    ): UserAccessAssignmentEvent {
        return UserAccessAssignmentEvent::query()->create([
            'company_id' => $company->getKey(),
            'actor_user_id' => $actor->getKey(),
            'target_user_id' => $target->getKey(),
            'user_module_assignment_id' => $moduleAssignment?->getKey(),
            'user_action_assignment_id' => $actionAssignment?->getKey(),
            'module_id' => $module?->getKey(),
            'module_action_id' => $moduleAction?->getKey(),
            'action' => $action,
            'result' => $result,
            'occurred_at' => now(),
            'reason' => $reason,
        ]);
    }
}
