<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateInternalUserRoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\RoleAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserAdministrationController extends Controller
{
    private const int PAGE_SIZE = 15;

    public function index(Request $request): Response
    {
        $actor = $this->authenticatedUser($request);
        $canClassifyUsers = $actor->can(SystemPermissionCode::PlatformConfigure->value);
        $unclassifiedSearch = '';

        if ($canClassifyUsers) {
            $validated = $request->validate([
                'unclassified_search' => ['nullable', 'string', 'max:100'],
            ]);
            $unclassifiedSearch = trim($validated['unclassified_search'] ?? '');
        }

        return Inertia::render('Admin/Users/Index', [
            'users' => User::query()
                ->where('identity_type', IdentityType::DataellaEmployee->value)
                ->with('role:id,name,code')
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(self::PAGE_SIZE, ['id', 'name', 'email', 'idEstado', 'role_id'])
                ->withQueryString(),
            'unclassifiedUsers' => $canClassifyUsers
                ? User::query()
                    ->whereNull('identity_type')
                    ->when($unclassifiedSearch !== '', static function (Builder $query) use ($unclassifiedSearch): void {
                        $search = "%{$unclassifiedSearch}%";

                        $query->where(static function (Builder $query) use ($search): void {
                            $query->where('name', 'like', $search)
                                ->orWhere('email', 'like', $search);
                        });
                    })
                    ->orderBy('name')
                    ->orderBy('id')
                    ->paginate(self::PAGE_SIZE, ['id', 'name', 'email', 'idEstado'], 'unclassified_page')
                    ->withQueryString()
                : null,
            'unclassifiedSearch' => $unclassifiedSearch,
            'canClassifyUsers' => $canClassifyUsers,
            'canManageCentralUsers' => $actor->can(SystemPermissionCode::DataellaUsersRolesAssign->value),
        ]);
    }

    public function show(Request $request, int $userId): Response
    {
        $actor = $this->authenticatedUser($request);
        $target = User::query()
            ->where('identity_type', IdentityType::DataellaEmployee->value)
            ->with('role:id,name,code')
            ->findOrFail($userId);
        $actorRoleCode = $actor->role()->value('code');
        $targetHasPrivilegedRole = in_array($target->role?->code, [
            RoleCode::Root->value,
            RoleCode::DataellaAdministrator->value,
        ], true);
        $canAssignRoles = $actor->can(SystemPermissionCode::DataellaUsersRolesAssign->value)
            && $target->isActive()
            && ! $actor->is($target)
            && ($actorRoleCode === RoleCode::Root->value || ! $targetHasPrivilegedRole);

        return Inertia::render('Admin/Users/Show', [
            'user' => [
                'id' => $target->getKey(),
                'name' => $target->name,
                'email' => $target->email,
                'isActive' => $target->isActive(),
                'role' => $target->role ? [
                    'id' => $target->role->getKey(),
                    'name' => $target->role->name,
                    'code' => $target->role->code,
                ] : null,
            ],
            'roles' => $canAssignRoles
                ? $this->assignableRoles($actor, $actorRoleCode)
                : [],
            'canAssignRoles' => $canAssignRoles,
            'canViewCompanyAccess' => $actor->can(SystemPermissionCode::ClientsManage->value),
        ]);
    }

    public function updateRole(
        UpdateInternalUserRoleRequest $request,
        int $userId,
        RoleAssignmentService $service,
    ): RedirectResponse {
        $audit = $service->assignRole(
            $this->authenticatedUser($request),
            $userId,
            $request->roleId(),
        );

        return redirect()->route('admin.users.show', $userId)
            ->with('success', $audit->result->value === 'unchanged'
                ? 'El usuario ya tenía ese rol; no hubo cambios.'
                : 'El rol del usuario fue actualizado.');
    }

    public function classifyAsDataellaEmployee(
        Request $request,
        int $userId,
        RoleAssignmentService $service,
    ): RedirectResponse {
        $service->classifyAsDataellaEmployee($this->authenticatedUser($request), $userId);

        return redirect()->route('admin.users.index')
            ->with('success', 'La identidad fue clasificada como empleado de DATAella.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array<int, array{id: int, name: string, code: string}>
     */
    private function assignableRoles(User $actor, ?string $actorRoleCode): array
    {
        return Role::query()
            ->where('status', RecordStatus::Active->value)
            ->when(
                $actorRoleCode !== RoleCode::Root->value,
                fn ($query) => $query->whereNotIn('code', [
                    RoleCode::Root->value,
                    RoleCode::DataellaAdministrator->value,
                ]),
            )
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(fn (Role $role): array => [
                'id' => (int) $role->getKey(),
                'name' => $role->name,
                'code' => $role->code,
            ])
            ->all();
    }
}
