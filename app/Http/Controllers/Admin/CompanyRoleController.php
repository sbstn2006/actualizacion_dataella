<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRoleRequest;
use App\Http\Requests\UpdateCompanyRoleRequest;
use App\Models\User;
use App\Services\Rbac\CompanyRoleAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanyRoleController extends Controller
{
    public function store(
        StoreCompanyRoleRequest $request,
        int $companyId,
        CompanyRoleAdministrationService $service,
    ): RedirectResponse {
        $service->create(
            $this->authenticatedUser($request),
            $companyId,
            $request->validated(),
        );

        return back()->with('success', 'El rol empresarial fue creado.');
    }

    public function update(
        UpdateCompanyRoleRequest $request,
        int $companyId,
        int $roleId,
        CompanyRoleAdministrationService $service,
    ): RedirectResponse {
        $service->update(
            $this->authenticatedUser($request),
            $companyId,
            $roleId,
            $request->validated(),
        );

        return back()->with('success', 'El rol fue actualizado. Las asignaciones ya aplicadas a usuarios no cambiaron.');
    }

    public function updateStatus(
        Request $request,
        int $companyId,
        int $roleId,
        CompanyRoleAdministrationService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', 'in:active,inactive'],
        ]);
        $service->setActive(
            $this->authenticatedUser($request),
            $companyId,
            $roleId,
            $data['status'] === 'active',
        );

        return back()->with('success', 'El estado del rol fue actualizado.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
