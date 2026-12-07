<?php

namespace App\Services\Rbac;

use App\Enums\ContractEventAction;
use App\Enums\ContractPeriodStatus;
use App\Enums\RecordStatus;
use App\Models\Company;
use App\Models\CompanyRole;
use App\Models\ContractProductItem;
use App\Models\Module;
use App\Models\ModuleAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompanyRoleAdministrationService
{
    public function __construct(
        private readonly UserAccessAssignmentService $userAccessAssignmentService,
    ) {}

    /**
     * @return array{
     *     company: Company,
     *     roles: Collection<int, CompanyRole>,
     *     availableProducts: list<array{id: int, name: string, code: string, modules: list<array{id: int, name: string, actions: list<array{id: int, name: string}>}>}>
     * }
     */
    public function index(User $actor, int $companyId): array
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, false);

        return [
            'company' => $company,
            'roles' => CompanyRole::query()
                ->where('company_id', $company->getKey())
                ->withCount('users')
                ->with(['products:id,name,code', 'moduleActions:id,module_id,name'])
                ->orderBy('name')
                ->orderBy('id')
                ->get(),
            'availableProducts' => $this->availableProducts($company),
        ];
    }

    /**
     * @param  array{name: string, description?: ?string, product_ids: list<int>, module_action_ids: list<int>}  $data
     */
    public function create(User $actor, int $companyId, array $data): CompanyRole
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, true);
        $role = DB::transaction(function () use ($actor, $company, $data): CompanyRole {
            $role = $company->customRoles()->create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'status' => RecordStatus::Active,
                'created_by_user_id' => $actor->getKey(),
            ]);

            $this->syncEntitlements($role, $company, $data['product_ids'], $data['module_action_ids']);

            return $role;
        });

        return $role->load(['products:id,name,code', 'moduleActions:id,module_id,name']);
    }

    /**
     * @param  array{name: string, description?: ?string, product_ids: list<int>, module_action_ids: list<int>}  $data
     */
    public function update(User $actor, int $companyId, int $roleId, array $data): CompanyRole
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, true);

        DB::transaction(function () use ($roleId, $company, $data): void {
            $role = $company->customRoles()->lockForUpdate()->findOrFail($roleId);
            $role->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
            ]);

            $this->syncEntitlements($role, $company, $data['product_ids'], $data['module_action_ids']);
        });

        return $company->customRoles()
            ->with(['products:id,name,code', 'moduleActions:id,module_id,name'])
            ->findOrFail($roleId);
    }

    public function setActive(User $actor, int $companyId, int $roleId, bool $isActive): void
    {
        $company = $this->userAccessAssignmentService
            ->companyForUserAdministration($actor, $companyId, true);
        DB::transaction(function () use ($company, $roleId, $isActive): void {
            $role = $company->customRoles()->lockForUpdate()->findOrFail($roleId);
            $role->update(['status' => $isActive ? RecordStatus::Active : RecordStatus::Inactive]);
        });
    }

    /**
     * @return list<array{id: int, name: string, code: string, modules: list<array{id: int, name: string, actions: list<array{id: int, name: string}>}>}>
     */
    public function availableProductsForCompany(Company $company): array
    {
        return $this->availableProducts($company);
    }

    /**
     * @param  list<int>  $productIds
     * @param  list<int>  $moduleActionIds
     */
    private function syncEntitlements(
        CompanyRole $role,
        Company $company,
        array $productIds,
        array $moduleActionIds,
    ): void {
        $availableProducts = collect($this->availableProducts($company))->keyBy('id');
        $selectedProducts = collect($productIds)->map(static fn (int $id): int => (int) $id)->unique()->values();

        if ($selectedProducts->diff($availableProducts->keys())->isNotEmpty()) {
            throw ValidationException::withMessages([
                'product_ids' => 'Solo puedes asignar productos con cobertura contractual vigente para esta empresa.',
            ]);
        }

        $selectedProductData = $selectedProducts->map(fn (int $productId): array => $availableProducts->get($productId));
        $availableActions = $selectedProductData
            ->flatMap(fn (array $product): Collection => collect($product['modules'])
                ->flatMap(fn (array $module): Collection => collect($module['actions'])
                    ->map(fn (array $action): array => [
                        ...$action,
                        'module_id' => $module['id'],
                    ])))
            ->keyBy('id');
        $selectedActions = collect($moduleActionIds)
            ->map(static fn (int $id): int => (int) $id)
            ->unique()
            ->values();

        if ($selectedActions->diff($availableActions->keys())->isNotEmpty()) {
            throw ValidationException::withMessages([
                'module_action_ids' => 'Las acciones seleccionadas no pertenecen a los productos contratados de esta empresa.',
            ]);
        }

        $role->products()->sync(
            $selectedProducts->mapWithKeys(fn (int $productId): array => [
                $productId => ['company_id' => $company->getKey()],
            ])->all(),
        );
        $role->moduleActions()->sync(
            $selectedActions->mapWithKeys(fn (int $actionId): array => [
                $actionId => [
                    'company_id' => $company->getKey(),
                    'module_id' => $availableActions->get($actionId)['module_id'],
                ],
            ])->all(),
        );
    }

    /**
     * @return list<array{id: int, name: string, code: string, modules: list<array{id: int, name: string, actions: list<array{id: int, name: string}>}>}>
     */
    private function availableProducts(Company $company): array
    {
        $now = now();
        $items = ContractProductItem::query()
            ->where('company_id', $company->getKey())
            ->whereDoesntHave('events', function (Builder $query) use ($now): void {
                $query->where('action', ContractEventAction::Cancelled->value)
                    ->where('effective_at', '<=', $now);
            })
            ->whereHas('period', function (Builder $query) use ($now): void {
                $query->where('status', ContractPeriodStatus::Active->value)
                    ->where('starts_at', '<=', $now)
                    ->where('ends_at', '>', $now)
                    ->whereDoesntHave('suspensions', function (Builder $query) use ($now): void {
                        $query->where('suspended_at', '<=', $now)
                            ->where(function (Builder $query) use ($now): void {
                                $query->whereNull('resumed_at')
                                    ->orWhere('resumed_at', '>', $now);
                            });
                    });
            })
            ->with([
                'product:id,name,code',
                'moduleSnapshots.module:id,name,status',
                'moduleSnapshots.module.actions' => function (Builder $query): void {
                    $query->where('status', RecordStatus::Active->value)
                        ->orderBy('name')
                        ->orderBy('id');
                },
            ])
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        return $items
            ->groupBy('product_id')
            ->map(function (Collection $productItems): array {
                /** @var ContractProductItem $firstItem */
                $firstItem = $productItems->first();
                $modules = $productItems
                    ->flatMap(fn (ContractProductItem $item) => $item->moduleSnapshots->pluck('module'))
                    ->filter(fn (?Module $module): bool => $module !== null && $module->status === RecordStatus::Active)
                    ->unique('id')
                    ->sortBy('name')
                    ->map(fn (Module $module): array => [
                        'id' => (int) $module->getKey(),
                        'name' => $module->name,
                        'actions' => $module->actions
                            ->map(fn (ModuleAction $action): array => [
                                'id' => (int) $action->getKey(),
                                'name' => $action->name,
                            ])
                            ->all(),
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => (int) $firstItem->product->getKey(),
                    'name' => trim((string) $firstItem->product->name) !== ''
                        ? $firstItem->product->name
                        : str_replace('_', ' ', ucfirst($firstItem->product->code)),
                    'code' => $firstItem->product->code,
                    'modules' => $modules,
                ];
            })
            ->values()
            ->all();
    }
}
