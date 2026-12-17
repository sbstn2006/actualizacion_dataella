<?php

namespace App\Http\Middleware;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\Module;
use App\Models\User;
use App\Services\Rbac\UserAccessAssignmentService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function __construct(private UserAccessAssignmentService $assignmentService) {}

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * Comparte datos mínimos del usuario autenticado con todos los componentes
     * Vue a través de Inertia. Solo se exponen campos no sensibles.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $moduleCatalog = $request->routeIs(
            'modulo',
            'admin.*',
            'presupuestos.*',
            'projects.*',
            'project-configurations.*',
            'project-reports.*',
        )
            ? $this->moduleCatalogFor($user)
            : [];

        return [
            ...parent::share($request),
            'moduleCatalog' => $moduleCatalog,
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'companyId' => $user->company_id,
                    'globalRoleCode' => $user->role?->code,
                    'canManageUserAssignments' => $user->identity_type === IdentityType::CompanyEmployee
                        && $user->can(SystemPermissionCode::UserModuleAssignmentsManage->value),
                    'canManageFunctionalUsers' => $user->can(SystemPermissionCode::CompanyUsersManage->value)
                        && $user->can(SystemPermissionCode::UserModuleAssignmentsManage->value),
                    'canManageCompanyDirectory' => $user->identity_type === IdentityType::DataellaEmployee
                        && $user->can(SystemPermissionCode::ClientsManage->value)
                        && $user->can(SystemPermissionCode::CompanyUsersManage->value)
                        && $user->can(SystemPermissionCode::UserModuleAssignmentsManage->value),
                    'canManageCatalog' => $user->can(SystemPermissionCode::CatalogManage->value),
                    'canManageClientProducts' => $user->identity_type === IdentityType::DataellaEmployee
                        && $user->can(SystemPermissionCode::ClientsManage->value),
                    'canManageBudgets' => $user->identity_type === IdentityType::DataellaEmployee
                        && ($user->can(SystemPermissionCode::CommercialPortfolioManage->value)
                            || $user->can(SystemPermissionCode::ClientsManage->value)),
                    'canManageProjects' => $user->identity_type === IdentityType::DataellaEmployee
                        && $user->can(SystemPermissionCode::ProjectsManage->value),
                    'canViewProjectReports' => $user->identity_type === IdentityType::DataellaEmployee
                        && $user->can(SystemPermissionCode::ProjectReportsView->value),
                    'canConfigurePlatform' => $user->can(SystemPermissionCode::PlatformConfigure->value),
                    'canManageDataellaUsers' => $user->can(SystemPermissionCode::DataellaUsersView->value),
                    'canViewCompanies' => $user->identity_type === IdentityType::DataellaEmployee
                        && ($user->can(SystemPermissionCode::ClientsManage->value)
                            || $user->can(SystemPermissionCode::CommercialPortfolioManage->value)),
                    'canOpenSupportSessions' => $user->identity_type === IdentityType::DataellaEmployee
                        && $user->can(SystemPermissionCode::SupportSessionsOpen->value),
                ] : null,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }

    /**
     * @return list<array{id: int, name: string, code: string, isActive: bool, isAvailable: bool}>
     */
    private function moduleCatalogFor(mixed $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $hasGlobalModuleAccess = $user->can(SystemPermissionCode::PlatformConfigure->value);
        $availableModules = [];

        if ($user->identity_type === IdentityType::CompanyEmployee) {
            $company = $user->company;

            if ($company instanceof Company) {
                $availableModules = $this->assignmentService->effectiveAssignmentsFor($user, $company);
            }
        }

        $availableModuleIds = array_map(
            static fn (array $module): int => (int) $module['id'],
            $availableModules,
        );

        return Module::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'status'])
            ->map(static fn (Module $module): array => [
                'id' => (int) $module->getKey(),
                'name' => $module->name,
                'code' => $module->code,
                'isActive' => $module->status === RecordStatus::Active,
                'isAvailable' => $hasGlobalModuleAccess
                    ? $module->status === RecordStatus::Active
                    : in_array((int) $module->getKey(), $availableModuleIds, true),
            ])
            ->all();
    }
}
