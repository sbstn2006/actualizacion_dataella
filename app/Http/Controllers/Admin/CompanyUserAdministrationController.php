<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyUserRequest;
use App\Http\Requests\UpdateCompanyUserRequest;
use App\Models\Company;
use App\Models\CompanyRole;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use App\Services\Rbac\CompanyUserAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyUserAdministrationController extends Controller
{
    public function directory(
        Request $request,
        CompanyAdministrationService $companyAdministrationService,
    ): Response {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $companies = $companyAdministrationService->companies(
            $this->authenticatedUser($request),
            $filters['search'] ?? null,
        );

        return Inertia::render('Admin/Companies/UserDirectory', [
            'companies' => $companies->through(fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
                'status' => $company->status->value,
            ]),
            'search' => $filters['search'] ?? '',
        ]);
    }

    public function index(
        Request $request,
        int $companyId,
        CompanyUserAdministrationService $service,
    ): Response {
        $actor = $this->authenticatedUser($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $data = $service->index($actor, $companyId, $filters['search'] ?? null);

        return Inertia::render('Admin/Companies/Users', [
            'company' => [
                'id' => (int) $data['company']->getKey(),
                'name' => $data['company']->name,
            ],
            'actorUserId' => (int) $actor->getKey(),
            'users' => $data['users']->map(fn (User $user): array => [
                'id' => (int) $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'idEstado' => (int) $user->idEstado,
                'globalRole' => $user->role?->name,
                'companyRoleId' => $user->company_role_id === null ? null : (int) $user->company_role_id,
                'companyRoleName' => $user->companyRole?->name,
                'products' => $user->companyRole?->products->pluck('name')->all() ?? [],
            ])->all(),
            'pagination' => $data['users']->toArray(),
            'search' => $filters['search'] ?? '',
            'roles' => $data['roles']->map(fn (CompanyRole $role): array => [
                'id' => (int) $role->getKey(),
                'name' => $role->name,
                'description' => $role->description,
                'status' => $role->status->value,
                'usersCount' => (int) $role->users_count,
                'productIds' => $role->products->modelKeys(),
                'moduleActionIds' => $role->moduleActions->modelKeys(),
            ])->all(),
            'availableProducts' => $data['availableProducts'],
        ]);
    }

    public function store(
        StoreCompanyUserRequest $request,
        int $companyId,
        CompanyUserAdministrationService $service,
    ): RedirectResponse {
        $service->create(
            $this->authenticatedUser($request),
            $companyId,
            $request->validated(),
        );

        return back()->with('success', 'El usuario fue creado y recibió los accesos del rol seleccionado.');
    }

    public function update(
        UpdateCompanyUserRequest $request,
        int $companyId,
        int $userId,
        CompanyUserAdministrationService $service,
    ): RedirectResponse {
        $service->update(
            $this->authenticatedUser($request),
            $companyId,
            $userId,
            $request->validated(),
        );

        return back()->with('success', 'La información del usuario fue actualizada.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
