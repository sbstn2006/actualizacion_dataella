<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\SystemPermission;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RbacCatalogController extends Controller
{
    /**
     * Return the read-only RBAC catalog for authorized platform administrators.
     */
    public function __invoke(Request $request): JsonResponse|Response
    {
        $roles = Role::query()
            ->with([
                'systemPermissions' => static function (BelongsToMany $query): void {
                    $query->orderBy('system_permissions.code');
                },
            ])
            ->orderBy('code')
            ->get()
            ->map(static fn (Role $role): array => [
                'code' => $role->code,
                'name' => $role->name,
                'status' => $role->status->value,
                'permissions' => $role->systemPermissions
                    ->map(static fn (SystemPermission $permission): string => $permission->code)
                    ->all(),
            ])
            ->all();

        $permissions = SystemPermission::query()
            ->orderBy('code')
            ->get(['code', 'name', 'status'])
            ->map(static fn (SystemPermission $permission): array => [
                'code' => $permission->code,
                'name' => $permission->name,
                'status' => $permission->status->value,
            ])
            ->all();

        $catalog = [
            'roles' => $roles,
            'permissions' => $permissions,
        ];

        if ($request->expectsJson()) {
            return response()->json($catalog);
        }

        return Inertia::render('Admin/Rbac/Catalog', $catalog);
    }
}
