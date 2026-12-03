<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CompanyAccessScope;
use App\Enums\RecordStatus;
use App\Enums\SystemPermissionCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\RevokeCompanyAccessGrantRequest;
use App\Http\Requests\StoreCompanyAccessGrantRequest;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Requests\UpdateCompanyRequest;
use App\Http\Requests\UpdateCompanyStatusRequest;
use App\Models\Company;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\User;
use App\Services\Contracts\ContractManagementService;
use App\Services\Rbac\CompanyAdministrationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyAdministrationController extends Controller
{
    public function index(Request $request, CompanyAdministrationService $service): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $actor = $this->authenticatedUser($request);
        $companies = $service->companies($actor, $filters['search'] ?? null);

        return Inertia::render('Admin/Companies/Index', [
            'companies' => $companies->through(fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
                'status' => $company->status->value,
                'groups' => $company->companyGroups
                    ->map(fn ($group): string => $group->name)
                    ->all(),
            ]),
            'search' => $filters['search'] ?? '',
            'canCreateCompany' => $service->canCreateCompany($actor),
        ]);
    }

    public function create(Request $request, CompanyAdministrationService $service): Response
    {
        abort_unless($service->canCreateCompany($this->authenticatedUser($request)), 403);

        return Inertia::render('Admin/Companies/Create');
    }

    public function store(
        StoreCompanyRequest $request,
        CompanyAdministrationService $service,
    ): RedirectResponse {
        $data = $request->validated();
        $company = $service->createCompany(
            $this->authenticatedUser($request),
            $data,
            $data['reason'] ?? null,
        );

        return redirect()->route('admin.companies.show', $company->getKey())
            ->with('success', 'La empresa fue creada.');
    }

    public function show(
        Request $request,
        int $companyId,
        CompanyAdministrationService $service,
        ContractManagementService $contractService,
    ): Response {
        $actor = $this->authenticatedUser($request);
        $company = $service->company($actor, $companyId);
        $canManageCompany = $service->canManageCompany($actor, $company);
        $canAssignCommercial = $service->canAssignScope($actor, $company, CompanyAccessScope::Commercial);
        $canAssignClientAdministration = $service->canAssignScope(
            $actor,
            $company,
            CompanyAccessScope::ClientAdministration,
        );
        $grants = $company->relationLoaded('accessGrants')
            ? $company->accessGrants->map(fn (DataellaCompanyAccessGrant $grant): array => [
                'id' => (int) $grant->getKey(),
                'userId' => (int) $grant->actor_user_id,
                'userName' => $grant->actor?->name,
                'userEmail' => $grant->actor?->email,
                'roleName' => $grant->actor?->role?->name,
                'scope' => $grant->scope_type->value,
                'startsAt' => $grant->starts_at?->toIso8601String(),
                'expiresAt' => $grant->expires_at?->toIso8601String(),
                'revokedAt' => $grant->revoked_at?->toIso8601String(),
                'state' => $service->accessGrantState($grant),
                'canRevoke' => $service->canManageScopeGrant($actor, $company, $grant->scope_type),
            ])->all()
            : [];
        $eligibleEmployees = [];

        if ($canAssignCommercial) {
            $eligibleEmployees['commercial'] = $this->formatEligibleEmployees(
                $service->eligibleEmployees($actor, $companyId, CompanyAccessScope::Commercial),
            );
        }

        if ($canAssignClientAdministration) {
            $eligibleEmployees['client_administration'] = $this->formatEligibleEmployees(
                $service->eligibleEmployees($actor, $companyId, CompanyAccessScope::ClientAdministration),
            );
        }

        return Inertia::render('Admin/Companies/Show', [
            'company' => [
                'id' => (int) $company->getKey(),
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
                'commercial_status' => $company->commercial_status ?? 'client',
                'status' => $company->status->value,
                'emails' => $company->emails->map(fn ($item): array => [
                    'id' => (int) $item->getKey(),
                    'email' => $item->email,
                    'is_primary' => (bool) $item->is_primary,
                ])->all(),
                'groups' => $company->companyGroups
                    ->map(fn ($group): string => $group->name)
                    ->all(),
            ],
            'grants' => $grants,
            'canManageCompany' => $canManageCompany,
            'canAssignCommercial' => $canAssignCommercial,
            'canAssignClientAdministration' => $canAssignClientAdministration,
            'canViewUserAccess' => $actor->can(SystemPermissionCode::DataellaUsersView->value),
            'canViewContracts' => $contractService->canViewContracts($actor, $company),
            'canViewUserAssignments' => $contractService->canViewContracts($actor, $company)
                || ($canManageCompany
                    && $actor->can(SystemPermissionCode::UserModuleAssignmentsManage->value)),
            'canManageUserAssignments' => $canManageCompany
                && $actor->can(SystemPermissionCode::CompanyUsersManage->value)
                && $actor->can(SystemPermissionCode::UserModuleAssignmentsManage->value),
            'eligibleEmployees' => $eligibleEmployees,
        ]);
    }

    public function update(
        UpdateCompanyRequest $request,
        int $companyId,
        CompanyAdministrationService $service,
    ): RedirectResponse {
        $data = $request->validated();
        $service->updateCompany(
            $this->authenticatedUser($request),
            $companyId,
            $data,
            $data['reason'] ?? null,
        );

        return back()->with('success', 'Los datos de la empresa fueron actualizados.');
    }

    public function updateStatus(
        UpdateCompanyStatusRequest $request,
        int $companyId,
        CompanyAdministrationService $service,
    ): RedirectResponse {
        $data = $request->validated();
        $service->changeCompanyStatus(
            $this->authenticatedUser($request),
            $companyId,
            RecordStatus::from($data['status']),
            $data['reason'],
        );

        return back()->with('success', 'El estado de la empresa fue actualizado.');
    }

    public function assignAccess(
        StoreCompanyAccessGrantRequest $request,
        int $companyId,
        CompanyAdministrationService $service,
    ): RedirectResponse {
        $data = $request->validated();
        $audit = $service->assignScope(
            $this->authenticatedUser($request),
            $companyId,
            (int) $data['user_id'],
            CompanyAccessScope::from($data['scope_type']),
            $data['starts_at'],
            $data['expires_at'] ?? null,
            $data['reason'],
        );

        return back()->with(
            'success',
            $audit->result->value === 'unchanged'
                ? 'El alcance ya estaba vigente; no hubo cambios.'
                : 'El alcance de empresa fue asignado.',
        );
    }

    public function revokeAccess(
        RevokeCompanyAccessGrantRequest $request,
        int $companyId,
        int $grantId,
        CompanyAdministrationService $service,
    ): RedirectResponse {
        $audit = $service->revokeScope(
            $this->authenticatedUser($request),
            $companyId,
            $grantId,
            $request->validated()['reason'],
        );

        return back()->with(
            'success',
            $audit->result->value === 'unchanged'
                ? 'El alcance ya estaba revocado; se conservó su historial.'
                : 'El alcance fue revocado; se conservó su historial.',
        );
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @param  Collection<int, User>  $employees
     * @return list<array{id: int, name: string, email: string, roleName: ?string}>
     */
    private function formatEligibleEmployees(Collection $employees): array
    {
        return $employees
            ->map(fn (User $employee): array => [
                'id' => (int) $employee->getKey(),
                'name' => $employee->name,
                'email' => $employee->email,
                'roleName' => $employee->role?->name,
            ])
            ->all();
    }
}
