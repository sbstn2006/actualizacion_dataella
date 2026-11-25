<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserCompanyAccessController extends Controller
{
    public function show(
        Request $request,
        int $userId,
        CompanyAdministrationService $service,
    ): Response {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $access = $service->employeeAccess($actor, $userId);

        return Inertia::render('Admin/Users/Access', [
            'user' => [
                'id' => (int) $access['user']->getKey(),
                'name' => $access['user']->name,
                'email' => $access['user']->email,
                'isActive' => $access['user']->isActive(),
                'roleName' => $access['user']->role?->name,
            ],
            'grants' => $this->formatGrants($access['grants'], $service),
        ]);
    }

    /**
     * @param  Collection<int, DataellaCompanyAccessGrant>  $grants
     * @return list<array{
     *     id: int,
     *     companyId: int,
     *     companyName: string,
     *     companyStatus: string,
     *     scope: string,
     *     startsAt: ?string,
     *     expiresAt: ?string,
     *     revokedAt: ?string,
     *     state: string
     * }>
     */
    private function formatGrants(Collection $grants, CompanyAdministrationService $service): array
    {
        return $grants
            ->map(fn (DataellaCompanyAccessGrant $grant): array => [
                'id' => (int) $grant->getKey(),
                'companyId' => (int) $grant->target_company_id,
                'companyName' => $grant->company->name,
                'companyStatus' => $grant->company->status->value,
                'scope' => $grant->scope_type->value,
                'startsAt' => $grant->starts_at?->toIso8601String(),
                'expiresAt' => $grant->expires_at?->toIso8601String(),
                'revokedAt' => $grant->revoked_at?->toIso8601String(),
                'state' => $service->accessGrantState($grant),
            ])
            ->all();
    }
}
