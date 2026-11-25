<?php

namespace App\Services\Rbac;

use App\Enums\CompanyAccessScope;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SupportAccessSessionEventAction;
use App\Enums\SupportAccessSessionStatus;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Module;
use App\Models\SupportAccessSession;
use App\Models\SupportAccessSessionAction;
use App\Models\SupportAccessSessionEvent;
use App\Models\SupportAccessSessionModule;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupportAccessSessionService
{
    private const int MAX_DURATION_MINUTES = 60;

    public function __construct(
        private readonly CompanyAdministrationService $companyAdministration,
        private readonly UserAccessAssignmentService $userAccessAssignments,
    ) {}

    /**
     * @return array{
     *     company: array{id: int, name: string, status: string},
     *     targetUsers: list<array{id: int, name: string, email: string}>,
     *     supportUsers: list<array{id: int, name: string, email: string}>,
     *     sessions: list<array<string, mixed>>,
     *     history: list<array<string, mixed>>
     * }
     */
    public function companyDashboard(User $actor, int $companyId): array
    {
        $company = $this->authorizedCompany($actor, $companyId);
        $targetUsers = User::query()
            ->where('company_id', $company->getKey())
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
            ->map(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
            ])
            ->all();

        $supportUsers = User::query()
            ->where('identity_type', IdentityType::DataellaEmployee->value)
            ->where('idEstado', User::ACTIVE_STATE_ID)
            ->whereHas('role', function (Builder $query): void {
                $query->where('code', RoleCode::DataellaSupport->value)
                    ->where('status', RecordStatus::Active->value)
                    ->whereHas('systemPermissions', function (Builder $permissions): void {
                        $permissions->where('system_permissions.code', SystemPermissionCode::SupportSessionsOpen->value)
                            ->where('system_permissions.status', RecordStatus::Active->value);
                    });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
            ])
            ->all();

        $sessions = SupportAccessSession::query()
            ->where('company_id', $company->getKey())
            ->with([
                'supportUser:id,name,email,role_id,identity_type,idEstado',
                'targetUser:id,name,email',
                'authorizedBy:id,name,role_id,identity_type,idEstado',
                'revokedBy:id,name',
                'modules.module:id,name,code',
                'modules.actions.moduleAction:id,name,code',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (SupportAccessSession $session): array => $this->sessionPayload($session))
            ->all();

        return [
            'company' => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
                'status' => $company->status->value,
            ],
            'targetUsers' => $targetUsers,
            'supportUsers' => $supportUsers,
            'sessions' => $sessions,
            'history' => $this->eventHistoryForCompany($company),
        ];
    }

    /**
     * @return list<array{id: int, name: string, code: string, actions: list<array{id: int, name: string, code: string}>}>
     */
    public function availableScopeForTarget(User $actor, int $companyId, int $targetUserId): array
    {
        $company = $this->authorizedCompany($actor, $companyId);
        $targetUser = User::query()
            ->whereKey($targetUserId)
            ->where('company_id', $company->getKey())
            ->firstOrFail();

        return $this->userAccessAssignments->effectiveAssignmentsFor($targetUser, $company);
    }

    /**
     * @param  array{
     *     support_user_id: int,
     *     target_user_id: int,
     *     module_ids: list<int>,
     *     action_ids?: list<int>,
     *     ticket_reference: string,
     *     reason: string
     * }  $data
     */
    public function createSession(User $actor, int $companyId, array $data): SupportAccessSession
    {
        return DB::transaction(function () use ($actor, $companyId, $data): SupportAccessSession {
            [$authorizedBy, $company] = $this->lockAuthorizedCompany($actor, $companyId);

            if ($company->status !== RecordStatus::Active) {
                throw ValidationException::withMessages([
                    'company' => 'No se puede autorizar soporte para una empresa inactiva.',
                ]);
            }

            $supportUser = User::query()->lockForUpdate()->findOrFail($data['support_user_id']);
            if (! $this->isSupportUser($supportUser)) {
                throw ValidationException::withMessages([
                    'support_user_id' => 'Selecciona un usuario activo con rol Soporte DATAella.',
                ]);
            }

            $targetUser = User::query()
                ->whereKey($data['target_user_id'])
                ->where('company_id', $company->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $availableModules = $this->userAccessAssignments
                ->effectiveAssignmentsFor($targetUser, $company);
            $availableByModule = collect($availableModules)->keyBy('id');
            $requestedModuleIds = array_map('intval', $data['module_ids']);

            foreach ($requestedModuleIds as $moduleId) {
                if (! $availableByModule->has($moduleId)) {
                    throw ValidationException::withMessages([
                        'module_ids' => 'Cada módulo debe estar cubierto y asignado actualmente al usuario seleccionado.',
                    ]);
                }
            }

            $actionToModule = collect();
            foreach ($availableModules as $availableModule) {
                foreach ($availableModule['actions'] as $availableAction) {
                    $actionToModule->put($availableAction['id'], $availableModule['id']);
                }
            }
            $requestedActionIds = array_map('intval', $data['action_ids'] ?? []);

            foreach ($requestedActionIds as $actionId) {
                $moduleId = $actionToModule->get($actionId);

                if ($moduleId === null || ! in_array($moduleId, $requestedModuleIds, true)) {
                    throw ValidationException::withMessages([
                        'action_ids' => 'Cada acción debe estar asignada al usuario y pertenecer a un módulo autorizado.',
                    ]);
                }
            }

            $now = now();
            $session = SupportAccessSession::query()->create([
                'support_user_id' => $supportUser->getKey(),
                'company_id' => $company->getKey(),
                'target_user_id' => $targetUser->getKey(),
                'authorized_by_user_id' => $authorizedBy->getKey(),
                'ticket_reference' => $data['ticket_reference'],
                'reason' => $data['reason'],
                'starts_at' => $now,
                'expires_at' => $now->copy()->addMinutes(self::MAX_DURATION_MINUTES),
                'status' => SupportAccessSessionStatus::Active,
            ]);

            $moduleScopes = [];
            foreach ($requestedModuleIds as $moduleId) {
                $moduleScopes[$moduleId] = SupportAccessSessionModule::query()->create([
                    'support_access_session_id' => $session->getKey(),
                    'company_id' => $company->getKey(),
                    'module_id' => $moduleId,
                ]);
            }

            foreach ($requestedActionIds as $actionId) {
                $moduleId = $actionToModule->get($actionId);
                $moduleScopes[$moduleId]->actions()->create([
                    'module_action_id' => $actionId,
                    'module_id' => $moduleId,
                ]);
            }

            $this->recordEvent(
                $session,
                $authorizedBy,
                SupportAccessSessionEventAction::Created,
                'succeeded',
                'Acceso de soporte autorizado. '.$data['reason'],
                metadata: ['ticket_reference' => $data['ticket_reference']],
            );

            return $session->load([
                'supportUser:id,name,email',
                'targetUser:id,name,email',
                'authorizedBy:id,name',
                'modules.module:id,name,code',
                'modules.actions.moduleAction:id,name,code',
            ]);
        });
    }

    public function revokeByAdministrator(
        User $actor,
        int $companyId,
        int $sessionId,
        string $reason,
    ): SupportAccessSession {
        return DB::transaction(function () use ($actor, $companyId, $sessionId, $reason): SupportAccessSession {
            [$authorizedBy, $company] = $this->lockAuthorizedCompany($actor, $companyId);
            $session = SupportAccessSession::query()
                ->where('company_id', $company->getKey())
                ->lockForUpdate()
                ->findOrFail($sessionId);

            $this->revoke($session, $authorizedBy, $reason);

            return $session->load([
                'supportUser:id,name,email',
                'targetUser:id,name,email',
                'authorizedBy:id,name',
                'revokedBy:id,name',
                'modules.module:id,name,code',
                'modules.actions.moduleAction:id,name,code',
            ]);
        });
    }

    /**
     * @return array{sessions: list<array<string, mixed>>, history: list<array<string, mixed>>}
     */
    public function supportDashboard(User $supportUser): array
    {
        $this->assertSupportUser($supportUser);
        $sessions = SupportAccessSession::query()
            ->where('support_user_id', $supportUser->getKey())
            ->with([
                'company:id,name,status',
                'targetUser:id,name,email',
                'authorizedBy:id,name,role_id,identity_type,idEstado',
                'modules.module:id,name,code',
                'modules.actions.moduleAction:id,name,code',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return [
            'sessions' => $sessions
                ->map(fn (SupportAccessSession $session): array => $this->sessionPayload($session))
                ->all(),
            'history' => SupportAccessSessionEvent::query()
                ->whereIn('support_access_session_id', $sessions->modelKeys())
                ->with(['actor:id,name', 'targetUser:id,name', 'module:id,name', 'moduleAction:id,name'])
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(fn (SupportAccessSessionEvent $event): array => $this->eventPayload($event))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function supportSession(User $supportUser, int $sessionId): array
    {
        $this->assertSupportUser($supportUser);
        $session = SupportAccessSession::query()
            ->where('support_user_id', $supportUser->getKey())
            ->with([
                'company:id,name,status',
                'targetUser:id,name,email',
                'authorizedBy:id,name,role_id,identity_type,idEstado',
                'modules.module:id,name,code',
                'modules.actions.moduleAction:id,name,code',
                'events.actor:id,name',
                'events.module:id,name',
                'events.moduleAction:id,name',
            ])
            ->findOrFail($sessionId);

        $this->recordEvent(
            $session,
            $supportUser,
            SupportAccessSessionEventAction::Viewed,
            'succeeded',
            'El usuario de soporte consultó el detalle de su autorización.',
        );

        return [
            ...$this->sessionPayload($session),
            'events' => $session->events
                ->sortByDesc('occurred_at')
                ->map(fn (SupportAccessSessionEvent $event): array => $this->eventPayload($event))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function accessModule(User $supportUser, int $sessionId, int $moduleId): array
    {
        $this->assertSupportUser($supportUser);
        $session = SupportAccessSession::query()
            ->where('support_user_id', $supportUser->getKey())
            ->with([
                'company',
                'targetUser',
                'authorizedBy',
                'modules.module',
                'modules.actions.moduleAction',
            ])
            ->findOrFail($sessionId);
        $sessionModule = $session->modules->firstWhere('module_id', $moduleId);
        $denialReason = $this->sessionDenialReason($session);

        if ($denialReason === null && $sessionModule === null) {
            $denialReason = 'El módulo no está dentro del alcance autorizado de esta sesión.';
        }

        $effectiveModules = $denialReason === null
            ? $this->userAccessAssignments->effectiveAssignmentsFor($session->targetUser, $session->company)
            : [];
        $effectiveModule = collect($effectiveModules)->firstWhere('id', $moduleId);

        if ($denialReason === null && $effectiveModule === null) {
            $denialReason = 'El usuario objetivo ya no tiene una asignación vigente para este módulo.';
        }

        if ($denialReason !== null) {
            $auditModuleId = Module::query()->whereKey($moduleId)->exists() ? $moduleId : null;
            $this->recordEvent(
                $session,
                $supportUser,
                SupportAccessSessionEventAction::AccessDenied,
                'denied',
                $denialReason,
                $auditModuleId,
            );

            throw new AuthorizationException($denialReason);
        }

        $effectiveActionIds = collect($effectiveModule['actions'])->pluck('id')->all();
        $actions = $sessionModule->actions
            ->filter(fn (SupportAccessSessionAction $scope): bool => in_array((int) $scope->module_action_id, $effectiveActionIds, true))
            ->map(fn (SupportAccessSessionAction $scope): array => [
                'id' => (int) $scope->moduleAction->getKey(),
                'name' => $scope->moduleAction->name,
                'code' => $scope->moduleAction->code,
            ])
            ->values()
            ->all();

        $this->recordEvent(
            $session,
            $supportUser,
            SupportAccessSessionEventAction::ModuleAccessed,
            'succeeded',
            'Acceso de solo lectura al alcance del módulo.',
            $moduleId,
        );

        return [
            'session' => [
                'id' => (int) $session->getKey(),
                'expiresAt' => $session->expires_at->toIso8601String(),
                'ticketReference' => $session->ticket_reference,
                'reason' => $session->reason,
            ],
            'company' => [
                'id' => (int) $session->company->getKey(),
                'name' => $session->company->name,
            ],
            'targetUser' => [
                'id' => (int) $session->targetUser->getKey(),
                'name' => $session->targetUser->name,
            ],
            'module' => [
                'id' => (int) $sessionModule->module->getKey(),
                'name' => $sessionModule->module->name,
                'code' => $sessionModule->module->code,
            ],
            'actions' => $actions,
        ];
    }

    public function closeBySupport(User $supportUser, int $sessionId, string $reason): SupportAccessSession
    {
        $this->assertSupportUser($supportUser);

        return DB::transaction(function () use ($supportUser, $sessionId, $reason): SupportAccessSession {
            $lockedSupportUser = User::query()->lockForUpdate()->findOrFail($supportUser->getKey());
            $this->assertSupportUser($lockedSupportUser);
            $session = SupportAccessSession::query()
                ->where('support_user_id', $lockedSupportUser->getKey())
                ->lockForUpdate()
                ->findOrFail($sessionId);

            $this->revoke($session, $lockedSupportUser, $reason);

            return $session->load([
                'company:id,name,status',
                'targetUser:id,name,email',
                'authorizedBy:id,name',
                'revokedBy:id,name',
                'modules.module:id,name,code',
                'modules.actions.moduleAction:id,name,code',
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionPayload(SupportAccessSession $session): array
    {
        return [
            'id' => (int) $session->getKey(),
            'status' => $this->sessionState($session),
            'ticketReference' => $session->ticket_reference,
            'reason' => $session->reason,
            'startsAt' => $session->starts_at->toIso8601String(),
            'expiresAt' => $session->expires_at->toIso8601String(),
            'revokedAt' => $session->revoked_at?->toIso8601String(),
            'revocationReason' => $session->revocation_reason,
            'supportUser' => $session->supportUser === null ? null : [
                'id' => (int) $session->supportUser->getKey(),
                'name' => $session->supportUser->name,
                'email' => $session->supportUser->email,
            ],
            'targetUser' => $session->targetUser === null ? null : [
                'id' => (int) $session->targetUser->getKey(),
                'name' => $session->targetUser->name,
                'email' => $session->targetUser->email,
            ],
            'authorizedBy' => $session->authorizedBy?->name,
            'revokedBy' => $session->revokedBy?->name,
            'company' => $session->company === null ? null : [
                'id' => (int) $session->company->getKey(),
                'name' => $session->company->name,
            ],
            'modules' => $session->modules
                ->map(fn (SupportAccessSessionModule $scope): array => [
                    'id' => (int) $scope->module_id,
                    'name' => $scope->module?->name,
                    'code' => $scope->module?->code,
                    'actions' => $scope->actions
                        ->map(fn (SupportAccessSessionAction $actionScope): array => [
                            'id' => (int) $actionScope->module_action_id,
                            'name' => $actionScope->moduleAction?->name,
                            'code' => $actionScope->moduleAction?->code,
                        ])
                        ->all(),
                ])
                ->all(),
            'canRevoke' => $session->status === SupportAccessSessionStatus::Active,
        ];
    }

    private function sessionState(SupportAccessSession $session): string
    {
        if ($session->status === SupportAccessSessionStatus::Revoked) {
            return 'revoked';
        }

        $now = now();
        if ($session->expires_at->lessThanOrEqualTo($now)) {
            return 'expired';
        }

        if ($session->starts_at->greaterThan($now)) {
            return 'scheduled';
        }

        if ($session->company === null) {
            $session->load('company');
        }
        if ($session->supportUser === null) {
            $session->load('supportUser.role');
        }
        if ($session->authorizedBy === null) {
            $session->load('authorizedBy');
        }

        if ($session->company?->status !== RecordStatus::Active
            || ! $this->isSupportUser($session->supportUser)
            || $session->authorizedBy === null
            || ! $this->companyAdministration->canManageCompany($session->authorizedBy, $session->company)) {
            return 'invalid';
        }

        return 'active';
    }

    private function sessionDenialReason(SupportAccessSession $session): ?string
    {
        $state = $this->sessionState($session);

        return $state === 'active'
            ? null
            : match ($state) {
                'expired' => 'La autorización temporal de soporte venció.',
                'revoked' => 'La autorización temporal de soporte fue revocada.',
                'scheduled' => 'La autorización temporal todavía no ha iniciado.',
                default => 'La autorización de soporte ya no es válida.',
            };
    }

    /**
     * @return array{User, Company}
     */
    private function lockAuthorizedCompany(User $actor, int $companyId): array
    {
        $authorizedBy = User::query()->lockForUpdate()->findOrFail($actor->getKey());
        $company = Company::query()->lockForUpdate()->findOrFail($companyId);

        if (! $this->companyAdministration->canManageCompany($authorizedBy, $company)) {
            abort(404);
        }

        if (! $authorizedBy->can(SystemPermissionCode::ClientsManageGlobal->value)) {
            $scopeIsActive = DataellaCompanyAccessGrant::query()
                ->where('actor_user_id', $authorizedBy->getKey())
                ->where('target_company_id', $company->getKey())
                ->where('scope_type', CompanyAccessScope::ClientAdministration->value)
                ->whereNull('revoked_at')
                ->where('starts_at', '<=', now())
                ->where(function (Builder $query): void {
                    $query->whereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->lockForUpdate()
                ->first();

            if ($scopeIsActive === null) {
                abort(404);
            }
        }

        return [$authorizedBy, $company];
    }

    private function authorizedCompany(User $actor, int $companyId): Company
    {
        $company = Company::query()->findOrFail($companyId);

        abort_unless($this->companyAdministration->canManageCompany($actor, $company), 404);

        return $company;
    }

    private function isSupportUser(?User $user): bool
    {
        return $user !== null
            && $user->identity_type === IdentityType::DataellaEmployee
            && $user->isActive()
            && $user->role()
                ->where('code', RoleCode::DataellaSupport->value)
                ->where('status', RecordStatus::Active->value)
                ->whereHas('systemPermissions', function (Builder $query): void {
                    $query->where('system_permissions.code', SystemPermissionCode::SupportSessionsOpen->value)
                        ->where('system_permissions.status', RecordStatus::Active->value);
                })
                ->exists();
    }

    private function assertSupportUser(User $user): void
    {
        abort_unless($this->isSupportUser($user), 403);
    }

    private function revoke(SupportAccessSession $session, User $actor, string $reason): void
    {
        if ($session->status === SupportAccessSessionStatus::Revoked) {
            return;
        }

        $session->forceFill([
            'status' => SupportAccessSessionStatus::Revoked,
            'revoked_at' => now(),
            'revoked_by_user_id' => $actor->getKey(),
            'revocation_reason' => $reason,
        ])->save();

        $this->recordEvent(
            $session,
            $actor,
            SupportAccessSessionEventAction::Revoked,
            'succeeded',
            $reason,
        );
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    private function recordEvent(
        SupportAccessSession $session,
        User $actor,
        SupportAccessSessionEventAction $action,
        string $result,
        string $reason,
        ?int $moduleId = null,
        ?int $moduleActionId = null,
        ?array $metadata = null,
    ): void {
        SupportAccessSessionEvent::query()->create([
            'support_access_session_id' => $session->getKey(),
            'company_id' => $session->company_id,
            'actor_user_id' => $actor->getKey(),
            'target_user_id' => $session->target_user_id,
            'module_id' => $moduleId,
            'module_action_id' => $moduleActionId,
            'action' => $action,
            'result' => $result,
            'occurred_at' => now(),
            'reason' => $reason,
            'metadata' => $metadata,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eventHistoryForCompany(Company $company): array
    {
        return SupportAccessSessionEvent::query()
            ->where('company_id', $company->getKey())
            ->with(['actor:id,name', 'targetUser:id,name', 'module:id,name', 'moduleAction:id,name'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (SupportAccessSessionEvent $event): array => $this->eventPayload($event))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function eventPayload(SupportAccessSessionEvent $event): array
    {
        return [
            'id' => (int) $event->getKey(),
            'sessionId' => (int) $event->support_access_session_id,
            'action' => $event->action->value,
            'result' => $event->result,
            'reason' => $event->reason,
            'occurredAt' => $event->occurred_at->toIso8601String(),
            'actor' => $event->actor?->name,
            'targetUser' => $event->targetUser?->name,
            'module' => $event->module?->name,
            'moduleAction' => $event->moduleAction?->name,
            'metadata' => $event->metadata,
        ];
    }
}
