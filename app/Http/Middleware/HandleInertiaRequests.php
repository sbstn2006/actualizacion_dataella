<?php

namespace App\Http\Middleware;

use App\Enums\IdentityType;
use App\Enums\SystemPermissionCode;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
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

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'companyId' => $user->company_id,
                    'canManageUserAssignments' => $user->identity_type === IdentityType::CompanyEmployee
                        && $user->can(SystemPermissionCode::UserModuleAssignmentsManage->value),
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
}
