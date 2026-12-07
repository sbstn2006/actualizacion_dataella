<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCentralUserRequest;
use App\Http\Requests\UpdateCentralUserRequest;
use App\Http\Requests\UpdateCompanyEmployeeGlobalRoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\CentralUserAdministrationService;
use App\Services\Rbac\RoleAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CentralUserController extends Controller
{
    public function index(Request $request, CentralUserAdministrationService $service): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $data = $service->index($this->authenticatedUser($request), $filters['search'] ?? null);

        return Inertia::render('Admin/CentralUsers/Index', [
            'users' => $data['users']->through(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'idEstado' => (int) $user->idEstado,
                'identityType' => $user->identity_type?->value,
                'companyId' => $user->company_id === null ? null : (int) $user->company_id,
                'companyName' => $user->company?->name,
                'roleName' => $user->role?->name,
                'globalRoleCode' => $user->role?->code,
                'globalRoleId' => (int) $user->role_id,
                'companyRoleName' => $user->companyRole?->name,
                'companyRoleProducts' => $user->companyRole?->products->pluck('name')->all() ?? [],
            ]),
            'companies' => $data['companies']->map(fn ($company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
            ])->all(),
            'roles' => $data['roles']->map(fn (Role $role): array => [
                'id' => (int) $role->getKey(),
                'name' => $role->name,
                'code' => $role->code,
            ])->all(),
            'companyGlobalRoles' => $data['companyGlobalRoles']->map(fn (Role $role): array => [
                'id' => (int) $role->getKey(),
                'name' => $role->name,
                'code' => $role->code,
            ])->all(),
            'search' => $filters['search'] ?? '',
            'actorUserId' => (int) $this->authenticatedUser($request)->getKey(),
            'canManageUsers' => $data['canManageUsers'],
        ]);
    }

    public function store(
        StoreCentralUserRequest $request,
        CentralUserAdministrationService $service,
    ): RedirectResponse {
        $service->create($this->authenticatedUser($request), $request->validated());

        return back()->with('success', 'El usuario fue creado.');
    }

    public function update(
        UpdateCentralUserRequest $request,
        int $userId,
        CentralUserAdministrationService $service,
    ): RedirectResponse {
        $service->update($this->authenticatedUser($request), $userId, $request->validated());

        return back()->with('success', 'La información y el estado del usuario fueron actualizados.');
    }

    public function updateCompanyGlobalRole(
        UpdateCompanyEmployeeGlobalRoleRequest $request,
        int $userId,
        RoleAssignmentService $service,
    ): RedirectResponse {
        $service->assignCompanyEmployeeRole(
            $this->authenticatedUser($request),
            $userId,
            (int) $request->validated('role_id'),
        );

        return back()->with('success', 'El rol global del usuario de empresa fue actualizado y auditado.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
