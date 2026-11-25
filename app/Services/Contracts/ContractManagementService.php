<?php

namespace App\Services\Contracts;

use App\Enums\CompanyAccessScope;
use App\Enums\ContractEventAction;
use App\Enums\ContractPeriodStatus;
use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractModuleItem;
use App\Models\ContractModuleItemEvent;
use App\Models\ContractPeriod;
use App\Models\ContractPeriodEvent;
use App\Models\ContractPeriodSuspension;
use App\Models\ContractProductItem;
use App\Models\ContractProductItemEvent;
use App\Models\ContractProductModuleSnapshot;
use App\Models\DataellaCompanyAccessGrant;
use App\Models\Module;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContractManagementService
{
    public function canViewContracts(User $actor, Company $company): bool
    {
        if (! $this->hasReadCapability($actor)) {
            return false;
        }

        return $this->companyQueryForActor($actor, false)
            ->whereKey($company->getKey())
            ->exists();
    }

    public function canManageContracts(User $actor, Company $company): bool
    {
        if (! $this->hasWriteCapability($actor)) {
            return false;
        }

        return $this->companyQueryForActor($actor, true)
            ->whereKey($company->getKey())
            ->exists();
    }

    /**
     * @return array{company: Company, contracts: Collection<int, Contract>, canManage: bool}
     */
    public function companyContracts(User $actor, int $companyId): array
    {
        $company = $this->companyForActor($actor, $companyId, false);
        $contracts = Contract::query()
            ->where('company_id', $company->getKey())
            ->with(['periods' => function (Builder $query): void {
                $query->orderByDesc('starts_at')->orderByDesc('id');
            }])
            ->withCount('periods')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return [
            'company' => $company,
            'contracts' => $contracts,
            'canManage' => $this->canManageContracts($actor, $company),
        ];
    }

    /**
     * @return array{
     *     contract: Contract,
     *     company: Company,
     *     coverage: list<array{id: int, name: string, code: string, sources: list<array<string, int|string|null>>}>,
     *     canManage: bool,
     *     products: Collection<int, Product>,
     *     modules: Collection<int, Module>
     * }
     */
    public function contractDetails(User $actor, int $contractId): array
    {
        $contract = $this->contractForActor($actor, $contractId, false);
        $contract->load([
            'company',
            'periods' => function (Relation $query): void {
                $query->orderByDesc('starts_at')->orderByDesc('id');
            },
            'periods.events.actor:id,name',
            'periods.suspensions',
            'periods.productItems.product:id,name,code',
            'periods.productItems.moduleSnapshots.module:id,name,code',
            'periods.productItems.events.actor:id,name',
            'periods.moduleItems.module:id,name,code',
            'periods.moduleItems.events.actor:id,name',
        ]);

        $canManage = $this->canManageContracts($actor, $contract->company);

        return [
            'contract' => $contract,
            'company' => $contract->company,
            'coverage' => $this->effectiveCoverage($contract->company_id, now()),
            'canManage' => $canManage,
            'products' => $canManage
                ? Product::query()->where('status', RecordStatus::Active->value)->orderBy('name')->get()
                : new Collection,
            'modules' => $canManage
                ? Module::query()->where('status', RecordStatus::Active->value)->orderBy('name')->get()
                : new Collection,
        ];
    }

    /**
     * @return list<array{id: int, name: string, code: string, sources: list<array<string, int|string|null>>}>
     */
    public function effectiveCoverageForCompany(User $actor, int $companyId): array
    {
        $company = $this->companyForActor($actor, $companyId, false);

        return $this->effectiveCoverage($company->getKey(), now());
    }

    /**
     * The caller must authorize the company before requesting its coverage.
     *
     * @return list<array{id: int, name: string, code: string, sources: list<array<string, int|string|null>>}>
     */
    public function coverageForAuthorizedCompany(Company $company, Carbon $at): array
    {
        return $this->effectiveCoverage((int) $company->getKey(), $at);
    }

    /**
     * @param  array{name: string, reference?: ?string, starts_at: string, ends_at: string, status: string, reason?: ?string}  $data
     */
    public function createContract(User $actor, int $companyId, array $data): Contract
    {
        return DB::transaction(function () use ($actor, $companyId, $data): Contract {
            $lockedActor = $this->lockActor($actor);
            $company = $this->companyForActor($lockedActor, $companyId, true);
            $this->ensureCompanyActive($company);

            $reference = isset($data['reference']) && trim($data['reference']) !== ''
                ? trim($data['reference'])
                : null;

            if ($reference !== null && Contract::query()
                ->where('company_id', $company->getKey())
                ->where('reference', $reference)
                ->exists()) {
                throw ValidationException::withMessages([
                    'reference' => 'Ya existe un contrato con esta referencia para la empresa.',
                ]);
            }

            $startsAt = Carbon::parse($data['starts_at']);
            $endsAt = Carbon::parse($data['ends_at']);
            $this->validatePeriod($startsAt, $endsAt);

            $contract = Contract::query()->create([
                'company_id' => $company->getKey(),
                'name' => trim($data['name']),
                'reference' => $reference,
            ]);
            $period = ContractPeriod::query()->create([
                'contract_id' => $contract->getKey(),
                'company_id' => $company->getKey(),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => ContractPeriodStatus::from($data['status']),
                'created_by_user_id' => $lockedActor->getKey(),
            ]);

            $this->recordPeriodEvent(
                $period,
                $lockedActor,
                ContractEventAction::Created,
                $startsAt,
                $data['reason'] ?? null,
                ['name' => $contract->name, 'reference' => $reference],
            );

            return $contract;
        });
    }

    public function renewContract(
        User $actor,
        int $contractId,
        string $startsAt,
        string $endsAt,
        ?string $reason,
    ): ContractPeriod {
        return DB::transaction(function () use ($actor, $contractId, $startsAt, $endsAt, $reason): ContractPeriod {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true);
            $this->ensureCompanyActive($contract->company);
            $previousPeriod = $contract->periods()
                ->orderByDesc('ends_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($previousPeriod->status, [
                ContractPeriodStatus::Active,
                ContractPeriodStatus::Expired,
            ], true)) {
                throw ValidationException::withMessages([
                    'contract' => 'Solo se puede renovar un contrato cuyo último período esté activo o vencido.',
                ]);
            }

            $start = Carbon::parse($startsAt);
            $end = Carbon::parse($endsAt);
            $this->validatePeriod($start, $end);

            if ($start->lessThan($previousPeriod->ends_at)) {
                throw ValidationException::withMessages([
                    'starts_at' => 'La renovación no puede solaparse con el período anterior.',
                ]);
            }

            $this->assertNoPeriodOverlap($contract, $start, $end);

            $period = ContractPeriod::query()->create([
                'contract_id' => $contract->getKey(),
                'company_id' => $contract->company_id,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => ContractPeriodStatus::Active,
                'created_by_user_id' => $lockedActor->getKey(),
            ]);

            $this->recordPeriodEvent(
                $period,
                $lockedActor,
                ContractEventAction::Renewed,
                $start,
                $reason,
                ['renewed_from_period_id' => (int) $previousPeriod->getKey()],
            );
            $this->copyUncancelledLines($previousPeriod, $period, $lockedActor);

            return $period;
        });
    }

    /**
     * @param  array{product_id: int, quantity: int, unit_price?: ?string, currency?: ?string}  $data
     */
    public function addProduct(
        User $actor,
        int $contractId,
        int $periodId,
        array $data,
    ): ContractProductItem {
        return DB::transaction(function () use ($actor, $contractId, $periodId, $data): ContractProductItem {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true, true);
            $this->ensureCompanyActive($contract->company);
            $period = $this->periodForContract($contract, $periodId, true);
            $this->ensurePeriodCanReceiveLines($period);
            $product = Product::query()
                ->where('status', RecordStatus::Active->value)
                ->with(['modules' => function ($query): void {
                    $query->where('status', RecordStatus::Active->value);
                }])
                ->lockForUpdate()
                ->findOrFail($data['product_id']);

            $duplicateExists = ContractProductItem::query()
                ->where('contract_period_id', $period->getKey())
                ->where('product_id', $product->getKey())
                ->whereDoesntHave('events', function (Builder $query): void {
                    $query->where('action', ContractEventAction::Cancelled->value);
                })
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'product_id' => 'Este producto ya tiene una línea vigente en el período.',
                ]);
            }

            $item = ContractProductItem::query()->create([
                'contract_id' => $contract->getKey(),
                'contract_period_id' => $period->getKey(),
                'company_id' => $contract->company_id,
                'product_id' => $product->getKey(),
                'quantity' => $data['quantity'],
                'unit_price' => $data['unit_price'] ?? null,
                'currency' => isset($data['currency']) ? strtoupper($data['currency']) : null,
                'created_by_user_id' => $lockedActor->getKey(),
            ]);

            foreach ($product->modules as $module) {
                ContractProductModuleSnapshot::query()->create([
                    'contract_product_item_id' => $item->getKey(),
                    'contract_id' => $contract->getKey(),
                    'contract_period_id' => $period->getKey(),
                    'company_id' => $contract->company_id,
                    'module_id' => $module->getKey(),
                ]);
            }

            $this->recordProductItemEvent(
                $item,
                $lockedActor,
                ContractEventAction::Added,
                now(),
                null,
                ['product_name' => $product->name, 'module_count' => $product->modules->count()],
            );

            return $item;
        });
    }

    public function addDirectModule(
        User $actor,
        int $contractId,
        int $periodId,
        int $moduleId,
        ?string $reason,
    ): ContractModuleItem {
        return DB::transaction(function () use (
            $actor,
            $contractId,
            $periodId,
            $moduleId,
            $reason,
        ): ContractModuleItem {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true, true);
            $this->ensureCompanyActive($contract->company);
            $period = $this->periodForContract($contract, $periodId, true);
            $this->ensurePeriodCanReceiveLines($period);
            $module = Module::query()
                ->where('status', RecordStatus::Active->value)
                ->lockForUpdate()
                ->findOrFail($moduleId);

            $duplicateExists = ContractModuleItem::query()
                ->where('contract_period_id', $period->getKey())
                ->where('module_id', $module->getKey())
                ->whereDoesntHave('events', function (Builder $query): void {
                    $query->where('action', ContractEventAction::Cancelled->value);
                })
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'module_id' => 'Este módulo ya tiene una línea directa vigente en el período.',
                ]);
            }

            $item = ContractModuleItem::query()->create([
                'contract_id' => $contract->getKey(),
                'contract_period_id' => $period->getKey(),
                'company_id' => $contract->company_id,
                'module_id' => $module->getKey(),
                'created_by_user_id' => $lockedActor->getKey(),
            ]);

            $this->recordModuleItemEvent(
                $item,
                $lockedActor,
                ContractEventAction::Added,
                now(),
                $reason,
                ['module_name' => $module->name],
            );

            return $item;
        });
    }

    public function cancelProduct(
        User $actor,
        int $contractId,
        int $periodId,
        int $itemId,
        string $reason,
    ): void {
        DB::transaction(function () use ($actor, $contractId, $periodId, $itemId, $reason): void {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true, true);
            $period = $this->periodForContract($contract, $periodId, true);
            $item = ContractProductItem::query()
                ->where('contract_period_id', $period->getKey())
                ->whereKey($itemId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->itemHasCancellation($item->events())) {
                throw ValidationException::withMessages([
                    'item' => 'La línea de producto ya está cancelada.',
                ]);
            }

            $this->recordProductItemEvent(
                $item,
                $lockedActor,
                ContractEventAction::Cancelled,
                now(),
                $reason,
            );
        });
    }

    public function cancelDirectModule(
        User $actor,
        int $contractId,
        int $periodId,
        int $itemId,
        string $reason,
    ): void {
        DB::transaction(function () use ($actor, $contractId, $periodId, $itemId, $reason): void {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true, true);
            $period = $this->periodForContract($contract, $periodId, true);
            $item = ContractModuleItem::query()
                ->where('contract_period_id', $period->getKey())
                ->whereKey($itemId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->itemHasCancellation($item->events())) {
                throw ValidationException::withMessages([
                    'item' => 'La línea de módulo directo ya está cancelada.',
                ]);
            }

            $this->recordModuleItemEvent(
                $item,
                $lockedActor,
                ContractEventAction::Cancelled,
                now(),
                $reason,
            );
        });
    }

    public function suspendPeriod(
        User $actor,
        int $contractId,
        int $periodId,
        string $reason,
    ): void {
        DB::transaction(function () use ($actor, $contractId, $periodId, $reason): void {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true, true);
            $period = $this->periodForContract($contract, $periodId, true);

            if ($period->status !== ContractPeriodStatus::Active
                || $period->ends_at->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'period' => 'Solo se puede suspender un período activo y no vencido.',
                ]);
            }

            $suspendedAt = now();
            ContractPeriodSuspension::query()->create([
                'contract_period_id' => $period->getKey(),
                'contract_id' => $contract->getKey(),
                'company_id' => $contract->company_id,
                'suspended_at' => $suspendedAt,
                'reason' => $reason,
                'suspended_by_user_id' => $lockedActor->getKey(),
            ]);
            $period->status = ContractPeriodStatus::Suspended;
            $period->save();
            $this->recordPeriodEvent(
                $period,
                $lockedActor,
                ContractEventAction::Suspended,
                $suspendedAt,
                $reason,
            );
        });
    }

    public function activatePeriod(
        User $actor,
        int $contractId,
        int $periodId,
        ?string $reason,
    ): void {
        DB::transaction(function () use ($actor, $contractId, $periodId, $reason): void {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true, true);
            $period = $this->periodForContract($contract, $periodId, true);

            if ($period->status !== ContractPeriodStatus::Draft
                || $period->ends_at->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'period' => 'Solo se puede activar un período en borrador y no vencido.',
                ]);
            }

            $period->status = ContractPeriodStatus::Active;
            $period->save();
            $this->recordPeriodEvent(
                $period,
                $lockedActor,
                ContractEventAction::Activated,
                now(),
                $reason,
            );
        });
    }

    public function resumePeriod(
        User $actor,
        int $contractId,
        int $periodId,
        ?string $reason,
    ): void {
        DB::transaction(function () use ($actor, $contractId, $periodId, $reason): void {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true, true);
            $period = $this->periodForContract($contract, $periodId, true);
            $suspension = $period->suspensions()
                ->whereNull('resumed_at')
                ->lockForUpdate()
                ->first();

            if ($period->status !== ContractPeriodStatus::Suspended || $suspension === null) {
                throw ValidationException::withMessages([
                    'period' => 'El período no tiene una suspensión vigente.',
                ]);
            }

            $resumedAt = now();
            $suspension->resumed_at = $resumedAt;
            $suspension->resumed_by_user_id = $lockedActor->getKey();
            $suspension->save();
            $period->status = $period->ends_at->lessThanOrEqualTo($resumedAt)
                ? ContractPeriodStatus::Expired
                : ContractPeriodStatus::Active;
            $period->save();
            $this->recordPeriodEvent(
                $period,
                $lockedActor,
                ContractEventAction::Resumed,
                $resumedAt,
                $reason,
            );
        });
    }

    public function cancelPeriod(
        User $actor,
        int $contractId,
        int $periodId,
        string $reason,
    ): void {
        DB::transaction(function () use ($actor, $contractId, $periodId, $reason): void {
            $lockedActor = $this->lockActor($actor);
            $contract = $this->contractForActor($lockedActor, $contractId, true, true);
            $period = $this->periodForContract($contract, $periodId, true);

            if (! in_array($period->status, [
                ContractPeriodStatus::Draft,
                ContractPeriodStatus::Active,
                ContractPeriodStatus::Suspended,
            ], true)) {
                throw ValidationException::withMessages([
                    'period' => 'El período ya está cancelado o vencido.',
                ]);
            }

            $cancelledAt = now();
            $period->status = ContractPeriodStatus::Cancelled;
            $period->save();
            $this->recordPeriodEvent(
                $period,
                $lockedActor,
                ContractEventAction::Cancelled,
                $cancelledAt,
                $reason,
            );
        });
    }

    private function effectiveCoverage(int $companyId, Carbon $at): array
    {
        $sources = [];
        $activePeriod = function (Builder $query) use ($at): void {
            $query->where('status', ContractPeriodStatus::Active->value)
                ->where('starts_at', '<=', $at)
                ->where('ends_at', '>', $at)
                ->whereDoesntHave('suspensions', function (Builder $suspensionQuery) use ($at): void {
                    $suspensionQuery->where('suspended_at', '<=', $at)
                        ->where(function (Builder $resumeQuery) use ($at): void {
                            $resumeQuery->whereNull('resumed_at')
                                ->orWhere('resumed_at', '>', $at);
                        });
                });
        };

        $productSnapshots = ContractProductModuleSnapshot::query()
            ->where('company_id', $companyId)
            ->whereHas('item', function (Builder $query) use ($activePeriod, $at): void {
                $query->whereDoesntHave('events', function (Builder $eventQuery) use ($at): void {
                    $eventQuery->where('action', ContractEventAction::Cancelled->value)
                        ->where('effective_at', '<=', $at);
                })->whereHas('period', $activePeriod);
            })
            ->with(['module:id,name,code', 'item.product:id,name', 'item.period.contract:id,name'])
            ->orderBy('id')
            ->get();

        foreach ($productSnapshots as $snapshot) {
            $this->addCoverageSource(
                $sources,
                $snapshot->module,
                [
                    'type' => 'product',
                    'label' => 'Producto: '.$snapshot->item->product->name,
                    'contract' => $snapshot->item->period->contract->name,
                    'periodId' => (int) $snapshot->contract_period_id,
                    'sourceId' => (int) $snapshot->contract_product_item_id,
                ],
            );
        }

        $directItems = ContractModuleItem::query()
            ->where('company_id', $companyId)
            ->whereDoesntHave('events', function (Builder $query) use ($at): void {
                $query->where('action', ContractEventAction::Cancelled->value)
                    ->where('effective_at', '<=', $at);
            })
            ->whereHas('period', $activePeriod)
            ->with(['module:id,name,code', 'period.contract:id,name'])
            ->orderBy('id')
            ->get();

        foreach ($directItems as $item) {
            $this->addCoverageSource(
                $sources,
                $item->module,
                [
                    'type' => 'direct',
                    'label' => 'Módulo contratado directamente',
                    'contract' => $item->period->contract->name,
                    'periodId' => (int) $item->contract_period_id,
                    'sourceId' => (int) $item->getKey(),
                ],
            );
        }

        return collect($sources)
            ->map(fn (array $module): array => $module)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{id: int, name: string, code: string, sources: list<array<string, int|string|null>>}>  $coverage
     * @param  array<string, int|string|null>  $source
     */
    private function addCoverageSource(array &$coverage, Module $module, array $source): void
    {
        $moduleId = (int) $module->getKey();
        $coverage[$moduleId] ??= [
            'id' => $moduleId,
            'name' => $module->name,
            'code' => $module->code,
            'sources' => [],
        ];
        $coverage[$moduleId]['sources'][] = $source;
    }

    /**
     * @param  array<string, int|string|null>  $metadata
     */
    private function recordPeriodEvent(
        ContractPeriod $period,
        User $actor,
        ContractEventAction $action,
        Carbon $effectiveAt,
        ?string $reason,
        array $metadata = [],
    ): ContractPeriodEvent {
        return ContractPeriodEvent::query()->create([
            'contract_period_id' => $period->getKey(),
            'contract_id' => $period->contract_id,
            'company_id' => $period->company_id,
            'actor_user_id' => $actor->getKey(),
            'action' => $action,
            'effective_at' => $effectiveAt,
            'reason' => $reason,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }

    /**
     * @param  array<string, int|string|null>  $metadata
     */
    private function recordProductItemEvent(
        ContractProductItem $item,
        User $actor,
        ContractEventAction $action,
        Carbon $effectiveAt,
        ?string $reason,
        array $metadata = [],
    ): ContractProductItemEvent {
        return ContractProductItemEvent::query()->create([
            'contract_product_item_id' => $item->getKey(),
            'contract_id' => $item->contract_id,
            'contract_period_id' => $item->contract_period_id,
            'company_id' => $item->company_id,
            'actor_user_id' => $actor->getKey(),
            'action' => $action,
            'effective_at' => $effectiveAt,
            'reason' => $reason,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }

    /**
     * @param  array<string, int|string|null>  $metadata
     */
    private function recordModuleItemEvent(
        ContractModuleItem $item,
        User $actor,
        ContractEventAction $action,
        Carbon $effectiveAt,
        ?string $reason,
        array $metadata = [],
    ): ContractModuleItemEvent {
        return ContractModuleItemEvent::query()->create([
            'contract_module_item_id' => $item->getKey(),
            'contract_id' => $item->contract_id,
            'contract_period_id' => $item->contract_period_id,
            'company_id' => $item->company_id,
            'actor_user_id' => $actor->getKey(),
            'action' => $action,
            'effective_at' => $effectiveAt,
            'reason' => $reason,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
    }

    private function copyUncancelledLines(
        ContractPeriod $source,
        ContractPeriod $destination,
        User $actor,
    ): void {
        $productItems = $source->productItems()
            ->whereDoesntHave('events', function (Builder $query): void {
                $query->where('action', ContractEventAction::Cancelled->value);
            })
            ->with(['product.modules' => function ($query): void {
                $query->where('status', RecordStatus::Active->value);
            }])
            ->orderBy('id')
            ->get();

        foreach ($productItems as $sourceItem) {
            if ($sourceItem->product->status !== RecordStatus::Active) {
                throw ValidationException::withMessages([
                    'contract' => 'No se puede renovar: un producto contratado está inactivo en el catálogo.',
                ]);
            }

            $item = ContractProductItem::query()->create([
                'contract_id' => $destination->contract_id,
                'contract_period_id' => $destination->getKey(),
                'company_id' => $destination->company_id,
                'product_id' => $sourceItem->product_id,
                'quantity' => $sourceItem->quantity,
                'unit_price' => $sourceItem->unit_price,
                'currency' => $sourceItem->currency,
                'created_by_user_id' => $actor->getKey(),
            ]);

            foreach ($sourceItem->product->modules as $module) {
                ContractProductModuleSnapshot::query()->create([
                    'contract_product_item_id' => $item->getKey(),
                    'contract_id' => $destination->contract_id,
                    'contract_period_id' => $destination->getKey(),
                    'company_id' => $destination->company_id,
                    'module_id' => $module->getKey(),
                ]);
            }

            $this->recordProductItemEvent(
                $item,
                $actor,
                ContractEventAction::Added,
                now(),
                null,
                ['renewed_from_item_id' => (int) $sourceItem->getKey()],
            );
        }

        $moduleItems = $source->moduleItems()
            ->whereDoesntHave('events', function (Builder $query): void {
                $query->where('action', ContractEventAction::Cancelled->value);
            })
            ->with('module')
            ->orderBy('id')
            ->get();

        foreach ($moduleItems as $sourceItem) {
            if ($sourceItem->module->status !== RecordStatus::Active) {
                throw ValidationException::withMessages([
                    'contract' => 'No se puede renovar: un módulo contratado directamente está inactivo.',
                ]);
            }

            $item = ContractModuleItem::query()->create([
                'contract_id' => $destination->contract_id,
                'contract_period_id' => $destination->getKey(),
                'company_id' => $destination->company_id,
                'module_id' => $sourceItem->module_id,
                'created_by_user_id' => $actor->getKey(),
            ]);
            $this->recordModuleItemEvent(
                $item,
                $actor,
                ContractEventAction::Added,
                now(),
                null,
                ['renewed_from_item_id' => (int) $sourceItem->getKey()],
            );
        }
    }

    private function assertNoPeriodOverlap(Contract $contract, Carbon $startsAt, Carbon $endsAt): void
    {
        $overlapExists = $contract->periods()
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->lockForUpdate()
            ->exists();

        if ($overlapExists) {
            throw ValidationException::withMessages([
                'starts_at' => 'El período se solapa con otro período del mismo contrato.',
            ]);
        }
    }

    private function validatePeriod(Carbon $startsAt, Carbon $endsAt): void
    {
        if ($startsAt->greaterThanOrEqualTo($endsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => 'La fecha de fin debe ser posterior al inicio.',
            ]);
        }
    }

    private function ensureCompanyActive(Company $company): void
    {
        if ($company->status !== RecordStatus::Active) {
            throw ValidationException::withMessages([
                'company' => 'No se pueden crear o ampliar contratos para una empresa inactiva.',
            ]);
        }
    }

    private function ensurePeriodCanReceiveLines(ContractPeriod $period): void
    {
        if (! in_array($period->status, [
            ContractPeriodStatus::Draft,
            ContractPeriodStatus::Active,
        ], true) || $period->ends_at->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'period' => 'Solo se pueden agregar líneas a un período en borrador o vigente.',
            ]);
        }
    }

    private function itemHasCancellation(HasMany $events): bool
    {
        return $events->where('action', ContractEventAction::Cancelled->value)->exists();
    }

    private function lockActor(User $actor): User
    {
        $lockedActor = User::query()->lockForUpdate()->findOrFail($actor->getKey());

        if (! $this->hasReadCapability($lockedActor)) {
            throw new AuthorizationException;
        }

        return $lockedActor;
    }

    private function companyForActor(User $actor, int $companyId, bool $write): Company
    {
        $query = $this->companyQueryForActor($actor, $write);

        if ($write) {
            $query->lockForUpdate();
        }

        $company = $query->findOrFail($companyId);

        if ($write && ! $this->isRoot($actor)) {
            $this->lockCurrentGrant($actor, $company, CompanyAccessScope::ClientAdministration);
        }

        return $company;
    }

    private function contractForActor(
        User $actor,
        int $contractId,
        bool $write,
        bool $lock = false,
    ): Contract {
        $companyIds = $this->companyQueryForActor($actor, $write)->select('companies.id');
        $query = Contract::query()->whereIn('company_id', $companyIds);

        if ($lock) {
            $query->lockForUpdate();
        }

        $contract = $query->with('company')->findOrFail($contractId);

        if ($lock && ! $this->isRoot($actor)) {
            $scope = $this->isAdministrator($actor)
                ? CompanyAccessScope::ClientAdministration
                : CompanyAccessScope::Commercial;
            $this->lockCurrentGrant($actor, $contract->company, $scope);
        }

        return $contract;
    }

    private function periodForContract(Contract $contract, int $periodId, bool $lock): ContractPeriod
    {
        $query = $contract->periods()->whereKey($periodId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function companyQueryForActor(User $actor, bool $write): Builder
    {
        $this->authorizeActor($actor, $write);
        $query = Company::query();

        if ($this->isRoot($actor)) {
            return $query;
        }

        $scope = $this->isAdministrator($actor)
            ? CompanyAccessScope::ClientAdministration
            : CompanyAccessScope::Commercial;

        $query->whereHas('accessGrants', function (Builder $grantQuery) use ($actor, $scope): void {
            $this->constrainCurrentGrant($grantQuery, $actor, $scope);
        });

        if ($this->isCommercial($actor)) {
            $query->where('status', RecordStatus::Active->value);
        }

        return $query;
    }

    private function authorizeActor(User $actor, bool $write): void
    {
        if ($write ? ! $this->hasWriteCapability($actor) : ! $this->hasReadCapability($actor)) {
            throw new AuthorizationException;
        }
    }

    private function hasReadCapability(User $actor): bool
    {
        if ($actor->identity_type !== IdentityType::DataellaEmployee
            || ! $actor->isActive()
            || ! $actor->can(SystemPermissionCode::PurchaseOrdersManage->value)) {
            return false;
        }

        if ($this->isRoot($actor)) {
            return $actor->can(SystemPermissionCode::ClientsManageGlobal->value);
        }

        if ($this->isAdministrator($actor)) {
            return $actor->can(SystemPermissionCode::ClientsManage->value);
        }

        return $this->isCommercial($actor)
            && $actor->can(SystemPermissionCode::CommercialPortfolioManage->value);
    }

    private function hasWriteCapability(User $actor): bool
    {
        if ($actor->identity_type !== IdentityType::DataellaEmployee
            || ! $actor->isActive()
            || ! $actor->can(SystemPermissionCode::PurchaseOrdersManage->value)) {
            return false;
        }

        if ($this->isRoot($actor)) {
            return $actor->can(SystemPermissionCode::ClientsManageGlobal->value);
        }

        return $this->isAdministrator($actor)
            && $actor->can(SystemPermissionCode::ClientsManage->value);
    }

    private function isRoot(User $actor): bool
    {
        return $this->activeRoleCode($actor) === RoleCode::Root->value;
    }

    private function isAdministrator(User $actor): bool
    {
        return $this->activeRoleCode($actor) === RoleCode::DataellaAdministrator->value;
    }

    private function isCommercial(User $actor): bool
    {
        return $this->activeRoleCode($actor) === RoleCode::DataellaCommercial->value;
    }

    private function activeRoleCode(User $actor): ?string
    {
        $roleCode = $actor->role()
            ->where('status', RecordStatus::Active->value)
            ->value('code');

        return is_string($roleCode) ? $roleCode : null;
    }

    private function lockCurrentGrant(
        User $actor,
        Company $company,
        CompanyAccessScope $scope,
    ): DataellaCompanyAccessGrant {
        $query = DataellaCompanyAccessGrant::query()
            ->where('actor_user_id', $actor->getKey())
            ->where('target_company_id', $company->getKey())
            ->where('scope_type', $scope->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->lockForUpdate();
        $grant = $query->first();

        if ($grant === null) {
            abort(404);
        }

        return $grant;
    }

    private function constrainCurrentGrant(
        Builder $query,
        User $actor,
        CompanyAccessScope $scope,
    ): void {
        $query->where('actor_user_id', $actor->getKey())
            ->where('scope_type', $scope->value)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', now())
            ->where(function (Builder $query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }
}
