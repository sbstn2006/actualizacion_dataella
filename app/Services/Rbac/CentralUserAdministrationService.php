<?php

namespace App\Services\Rbac;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CentralUserAdministrationService
{
    public function __construct(
        private readonly RoleAssignmentService $roleAssignmentService,
        private readonly CompanyUserAdministrationService $companyUserAdministrationService,
    ) {}

    /**
     * @return array{users: LengthAwarePaginator, companies: Collection<int, Company>, roles: Collection<int, Role>, companyGlobalRoles: Collection<int, Role>, canManageUsers: bool}
     */
    public function index(User $actor, ?string $search = null): array
    {
        $this->authorize($actor);
        $search = trim((string) $search);

        return [
            'users' => User::query()
                ->with(['company:id,name', 'role:id,name,code', 'companyRole:id,name', 'companyRole.products:id,name'])
                ->when($search !== '', static function ($query) use ($search): void {
                    $term = '%'.$search.'%';
                    $query->where(static function ($query) use ($term): void {
                        $query->where('name', 'like', $term)
                            ->orWhere('email', 'like', $term)
                            ->orWhereHas('company', static fn ($query) => $query->where('name', 'like', $term));
                    });
                })
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(25, ['id', 'name', 'email', 'idEstado', 'identity_type', 'company_id', 'role_id', 'company_role_id'])
                ->withQueryString(),
            'companies' => Company::query()
                ->where('status', RecordStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'name']),
            'roles' => $this->assignableRoles($actor),
            'companyGlobalRoles' => Role::query()
                ->where('status', RecordStatus::Active->value)
                ->whereIn('code', [
                    RoleCode::CompanyAdministrator->value,
                    RoleCode::OperationalUser->value,
                ])
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'canManageUsers' => $actor->can(SystemPermissionCode::DataellaUsersRolesAssign->value),
        ];
    }

    /**
     * @param  array{name: string, email: string, password: string, identity_type: string, company_id?: ?int, role_id?: ?int}  $data
     */
    public function create(User $actor, array $data): User
    {
        $this->authorize($actor, true);

        return DB::transaction(function () use ($actor, $data): User {
            $identityType = IdentityType::from($data['identity_type']);
            $companyId = $data['company_id'] ?? null;

            if ($identityType !== IdentityType::DataellaEmployee) {
                $company = Company::query()
                    ->where('status', RecordStatus::Active->value)
                    ->findOrFail($companyId);

                if ($identityType === IdentityType::CompanyEmployee
                    && (blank($company->nit) || blank($company->dv))) {
                    throw ValidationException::withMessages([
                        'company_id' => 'Completa el NIT y el dígito de verificación de la empresa antes de crear su administrador; son necesarios para iniciar sesión.',
                    ]);
                }
            } else {
                $company = null;
                $companyId = null;
            }

            $baseRole = $identityType === IdentityType::DataellaEmployee
                ? Role::query()->whereKey($data['role_id'])->where('status', RecordStatus::Active->value)->firstOrFail()
                : ($identityType === IdentityType::CompanyEmployee
                    ? Role::query()
                        ->where('code', RoleCode::CompanyAdministrator->value)
                        ->where('status', RecordStatus::Active->value)
                        ->firstOrFail()
                    : null);
            $user = new User;
            $attributes = [
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'],
                'identity_type' => $identityType,
                'company_id' => $company?->getKey(),
                'role_id' => $baseRole?->getKey(),
                'company_role_id' => null,
                'idEstado' => User::ACTIVE_STATE_ID,
            ];

            if ($company !== null && Schema::hasColumn('users', 'idEmpresa')) {
                $attributes['idEmpresa'] = $company->getKey();
            }

            $user->forceFill($attributes)->save();

            if ($identityType === IdentityType::DataellaEmployee) {
                $this->roleAssignmentService->assignRole($actor, (int) $user->getKey(), (int) $data['role_id']);
            } elseif ($identityType === IdentityType::CompanyEmployee) {
                $this->roleAssignmentService->assignCompanyEmployeeRole(
                    $actor,
                    (int) $user->getKey(),
                    (int) $baseRole->getKey(),
                );
                $this->companyUserAdministrationService->assignUrlShortenerDemo(
                    $actor,
                    (int) $companyId,
                    (int) $user->getKey(),
                );
            }

            return $user->load(['company:id,name', 'role:id,name,code']);
        });
    }

    /**
     * @param  array{name: string, email: string, password?: ?string, idEstado: int}  $data
     */
    public function update(User $actor, int $userId, array $data): User
    {
        $this->authorize($actor, true);

        return DB::transaction(function () use ($actor, $userId, $data): User {
            $target = User::query()->lockForUpdate()->findOrFail($userId);

            if ($target->is($actor) && (int) $data['idEstado'] !== User::ACTIVE_STATE_ID) {
                throw ValidationException::withMessages([
                    'idEstado' => 'No puedes desactivar tu propia cuenta.',
                ]);
            }

            $target->forceFill([
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'idEstado' => (int) $data['idEstado'],
            ]);

            if (isset($data['password']) && $data['password'] !== '') {
                $target->password = $data['password'];
            }

            $target->save();

            return $target->load(['company:id,name', 'role:id,name,code', 'companyRole:id,name']);
        });
    }

    private function authorize(User $actor, bool $write = false): void
    {
        abort_unless(
            $actor->can(SystemPermissionCode::DataellaUsersView->value)
                && (! $write || $actor->can(SystemPermissionCode::DataellaUsersRolesAssign->value)),
            403,
        );
    }

    /**
     * @return Collection<int, Role>
     */
    private function assignableRoles(User $actor): Collection
    {
        $actorRoleCode = $actor->role()->value('code');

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
            ->get(['id', 'name', 'code']);
    }
}
