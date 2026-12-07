<?php

namespace App\Services\Rbac;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\UserAccessAssignmentStatus;
use App\Models\Company;
use App\Models\CompanyRole;
use App\Models\Module;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\UserActionAssignment;
use App\Models\UserModuleAssignment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CompanyUserAdministrationService
{
    public function __construct(
        private readonly UserAccessAssignmentService $userAccessAssignmentService,
        private readonly CompanyRoleAdministrationService $companyRoleAdministrationService,
    ) {}

    /**
     * @return array{company: Company, users: LengthAwarePaginator, roles: Collection<int, CompanyRole>, availableProducts: array}
     */
    public function index(User $actor, int $companyId, ?string $search = null): array
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, false);
        $roleData = $this->companyRoleAdministrationService->index($actor, $companyId);
        $search = trim((string) $search);

        return [
            'company' => $company,
            'users' => User::query()
                ->where('company_id', $company->getKey())
                ->where('identity_type', IdentityType::CompanyEmployee->value)
                ->whereHas('role', fn ($query) => $query->where('code', RoleCode::OperationalUser->value))
                ->when($search !== '', static function ($query) use ($search): void {
                    $term = '%'.$search.'%';
                    $query->where(static function ($query) use ($term): void {
                        $query->where('name', 'like', $term)
                            ->orWhere('email', 'like', $term)
                            ->orWhereHas('companyRole', static function ($query) use ($term): void {
                                $query->where('name', 'like', $term)
                                    ->orWhereHas('products', static fn ($query) => $query->where('name', 'like', $term));
                            });
                    });
                })
                ->with(['role:id,name,code', 'companyRole:id,company_id,name,status', 'companyRole.products:id,name'])
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(25, ['id', 'name', 'email', 'idEstado', 'role_id', 'company_role_id'])
                ->withQueryString(),
            'roles' => $roleData['roles'],
            'availableProducts' => $roleData['availableProducts'],
        ];
    }

    /**
     * @param  array{name: string, email: string, password: string, company_role_id: int}  $data
     */
    public function create(User $actor, int $companyId, array $data): User
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, true);

        return DB::transaction(function () use ($actor, $company, $data): User {
            $role = $this->activeRoleForCompany($company, (int) $data['company_role_id']);
            $baseRole = Role::query()
                ->where('code', RoleCode::OperationalUser->value)
                ->where('status', RecordStatus::Active->value)
                ->firstOrFail();
            $user = new User;
            $attributes = [
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'password' => $data['password'],
                'role_id' => $baseRole->getKey(),
                'identity_type' => IdentityType::CompanyEmployee,
                'company_id' => $company->getKey(),
                'company_role_id' => $role->getKey(),
                'idEstado' => User::ACTIVE_STATE_ID,
            ];

            if (Schema::hasColumn('users', 'idEmpresa')) {
                $attributes['idEmpresa'] = $company->getKey();
            }

            $user->forceFill($attributes)->save();

            $this->applyRoleSnapshot($actor, $company, $user, $role);

            return $user->load(['role:id,name,code', 'companyRole:id,company_id,name,status']);
        });
    }

    /**
     * @param  array{name: string, email: string, password?: ?string, company_role_id: int, idEstado: int}  $data
     */
    public function update(User $actor, int $companyId, int $userId, array $data): User
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, true);

        return DB::transaction(function () use ($actor, $company, $userId, $data): User {
            $target = User::query()
                ->where('company_id', $company->getKey())
                ->where('identity_type', IdentityType::CompanyEmployee->value)
                ->whereHas('role', fn ($query) => $query->where('code', RoleCode::OperationalUser->value))
                ->lockForUpdate()
                ->findOrFail($userId);

            if ($target->is($actor)) {
                throw ValidationException::withMessages([
                    'user' => 'No puedes modificar tu propia cuenta desde la administración de usuarios.',
                ]);
            }

            $role = $this->activeRoleForCompany($company, (int) $data['company_role_id']);
            $previousRoleId = $target->company_role_id === null ? null : (int) $target->company_role_id;
            $wasActive = $target->isActive();

            $target->forceFill([
                'name' => $data['name'],
                'email' => mb_strtolower(trim($data['email'])),
                'company_role_id' => $role->getKey(),
                'idEstado' => (int) $data['idEstado'],
            ]);

            if (isset($data['password']) && $data['password'] !== '') {
                $target->password = $data['password'];
            }

            $target->save();

            $roleChanged = $previousRoleId !== (int) $role->getKey();
            $reactivated = ! $wasActive && (int) $data['idEstado'] === User::ACTIVE_STATE_ID;

            if ($target->isActive() && ($roleChanged || $reactivated)) {
                $this->applyRoleSnapshot($actor, $company, $target, $role);
            }

            return $target->load(['role:id,name,code', 'companyRole:id,company_id,name,status']);
        });
    }

    public function assignFunctionalRole(User $actor, int $companyId, int $userId, int $roleId): User
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, true);

        return DB::transaction(function () use ($actor, $company, $userId, $roleId): User {
            $target = User::query()
                ->where('company_id', $company->getKey())
                ->where('identity_type', IdentityType::CompanyEmployee->value)
                ->whereHas('role', fn ($query) => $query->where('code', RoleCode::OperationalUser->value))
                ->lockForUpdate()
                ->findOrFail($userId);

            if ($target->is($actor)) {
                throw ValidationException::withMessages([
                    'user' => 'No puedes modificar tu propio rol.',
                ]);
            }

            $role = $this->activeRoleForCompany($company, $roleId);
            $previousRoleId = $target->company_role_id === null ? null : (int) $target->company_role_id;

            $target->company_role_id = $role->getKey();
            $target->save();

            if ($previousRoleId !== (int) $role->getKey()) {
                $this->applyRoleSnapshot($actor, $company, $target, $role);
            }

            return $target->load('companyRole:id,company_id,name,status');
        });
    }

    public function assignUrlShortenerDemo(User $actor, int $companyId, int $userId): void
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, true);

        $target = User::query()
            ->where('company_id', $company->getKey())
            ->where('identity_type', IdentityType::CompanyEmployee->value)
            ->whereHas('role', fn ($query) => $query
                ->where('code', RoleCode::CompanyAdministrator->value)
                ->where('status', RecordStatus::Active->value))
            ->where('idEstado', User::ACTIVE_STATE_ID)
            ->findOrFail($userId);

        $product = Product::query()
            ->where('code', Module::URL_SHORTENER_DEMO_CODE)
            ->where('status', RecordStatus::Active->value)
            ->first();
        $coveredProduct = collect($this->companyRoleAdministrationService->availableProductsForCompany($company))
            ->firstWhere('code', Module::URL_SHORTENER_DEMO_CODE);
        $module = Module::query()
            ->where('code', Module::URL_SHORTENER_DEMO_CODE)
            ->where('status', RecordStatus::Active->value)
            ->first();

        if ($product === null || $module === null) {
            throw ValidationException::withMessages([
                'company_id' => 'El Acortador de URL (Demo) no está configurado o activo en el catálogo.',
            ]);
        }

        if ($coveredProduct === null
            || ! collect($coveredProduct['modules'])->contains(
                fn (array $coveredModule): bool => (int) $coveredModule['id'] === (int) $module->getKey(),
            )) {
            throw ValidationException::withMessages([
                'company_id' => 'Para crear al administrador, agrega primero el producto Acortador de URL (Demo) a un contrato con cobertura vigente.',
            ]);
        }

        $reason = 'Acceso de demostración del Acortador de URL asignado al administrador de empresa.';
        $this->userAccessAssignmentService->assignModule(
            $actor,
            $companyId,
            $userId,
            (int) $module->getKey(),
            $reason,
        );

        foreach ($module->actions()->where('status', RecordStatus::Active->value)->get() as $action) {
            $this->userAccessAssignmentService->assignAction(
                $actor,
                $companyId,
                $userId,
                (int) $module->getKey(),
                (int) $action->getKey(),
                $reason,
            );
        }
    }

    private function activeRoleForCompany(Company $company, int $roleId): CompanyRole
    {
        return CompanyRole::query()
            ->where('company_id', $company->getKey())
            ->where('status', RecordStatus::Active->value)
            ->lockForUpdate()
            ->findOrFail($roleId);
    }

    private function applyRoleSnapshot(User $actor, Company $company, User $target, CompanyRole $role): void
    {
        $availableProducts = collect(
            $this->companyRoleAdministrationService->availableProductsForCompany($company),
        )->keyBy('id');
        $role->loadMissing(['products:id,name,code', 'moduleActions:id,module_id,name']);
        $selectedProductIds = $role->products->modelKeys();
        $coveredProducts = collect($selectedProductIds)
            ->filter(fn (int $productId): bool => $availableProducts->has($productId));

        if ($coveredProducts->count() !== count($selectedProductIds)) {
            throw ValidationException::withMessages([
                'company_role_id' => 'El rol contiene productos que ya no tienen cobertura contractual vigente.',
            ]);
        }

        $productModules = $coveredProducts
            ->flatMap(fn (int $productId): Collection => collect($availableProducts->get($productId)['modules']))
            ->keyBy('id');
        $roleActions = $role->moduleActions->keyBy('id');

        if ($roleActions->contains(fn ($action): bool => ! $productModules->has((int) $action->module_id))) {
            throw ValidationException::withMessages([
                'company_role_id' => 'El rol incluye acciones que ya no están cubiertas por los productos vigentes.',
            ]);
        }

        $reason = 'Asignación automática del rol empresarial '.$role->name;
        $existingRoleAssignments = UserModuleAssignment::query()
            ->where('company_id', $company->getKey())
            ->where('user_id', $target->getKey())
            ->whereNotNull('company_role_id')
            ->with('actionAssignments')
            ->get();

        foreach ($existingRoleAssignments as $assignment) {
            foreach ($assignment->actionAssignments as $actionAssignment) {
                if ($actionAssignment->company_role_id !== null
                    && $actionAssignment->status === UserAccessAssignmentStatus::Active) {
                    $this->userAccessAssignmentService->revokeAction(
                        $actor,
                        (int) $company->getKey(),
                        (int) $target->getKey(),
                        (int) $assignment->module_id,
                        (int) $actionAssignment->module_action_id,
                        $reason,
                    );
                }
            }

            if ($assignment->status === UserAccessAssignmentStatus::Active) {
                $this->userAccessAssignmentService->revokeModule(
                    $actor,
                    (int) $company->getKey(),
                    (int) $target->getKey(),
                    (int) $assignment->module_id,
                    $reason,
                );
            }
        }

        foreach ($productModules as $moduleId => $module) {
            $existing = UserModuleAssignment::query()
                ->where('company_id', $company->getKey())
                ->where('user_id', $target->getKey())
                ->where('module_id', $moduleId)
                ->first();
            $sourceRoleId = $existing === null || $existing->company_role_id !== null
                ? (int) $role->getKey()
                : null;

            $moduleAssignment = $this->userAccessAssignmentService->assignModule(
                $actor,
                (int) $company->getKey(),
                (int) $target->getKey(),
                (int) $moduleId,
                $reason,
                $sourceRoleId,
            );

            foreach ($roleActions->where('module_id', $moduleId) as $action) {
                $existingAction = UserActionAssignment::query()
                    ->where('user_module_assignment_id', $moduleAssignment->getKey())
                    ->where('module_action_id', $action->getKey())
                    ->first();
                $actionSourceRoleId = $existingAction === null || $existingAction->company_role_id !== null
                    ? (int) $role->getKey()
                    : null;

                $this->userAccessAssignmentService->assignAction(
                    $actor,
                    (int) $company->getKey(),
                    (int) $target->getKey(),
                    (int) $moduleId,
                    (int) $action->getKey(),
                    $reason,
                    $actionSourceRoleId,
                );
            }
        }
    }
}
