<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ContractReasonRequest;
use App\Http\Requests\StoreContractModuleItemRequest;
use App\Http\Requests\StoreContractProductItemRequest;
use App\Http\Requests\StoreContractRequest;
use App\Models\Contract;
use App\Models\ContractModuleItem;
use App\Models\ContractModuleItemEvent;
use App\Models\ContractPeriod;
use App\Models\ContractPeriodEvent;
use App\Models\ContractProductItem;
use App\Models\ContractProductItemEvent;
use App\Models\User;
use App\Services\Contracts\ContractManagementService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContractAdministrationController extends Controller
{
    public function index(
        Request $request,
        int $companyId,
        ContractManagementService $service,
    ): Response {
        $data = $service->companyContracts($this->authenticatedUser($request), $companyId);

        return Inertia::render('Admin/Contracts/Index', [
            'company' => [
                'id' => (int) $data['company']->getKey(),
                'name' => $data['company']->name,
            ],
            'contracts' => $data['contracts']
                ->map(fn (Contract $contract): array => $this->contractSummary($contract))
                ->all(),
            'canManage' => $data['canManage'],
        ]);
    }

    public function store(
        StoreContractRequest $request,
        int $companyId,
        ContractManagementService $service,
    ): RedirectResponse {
        $contract = $service->createContract(
            $this->authenticatedUser($request),
            $companyId,
            $request->validated(),
        );

        return redirect()->route('admin.contracts.show', $contract->getKey())
            ->with('success', 'El contrato fue creado.');
    }

    public function show(
        Request $request,
        int $contractId,
        ContractManagementService $service,
    ): Response {
        $data = $service->contractDetails($this->authenticatedUser($request), $contractId);

        return Inertia::render('Admin/Contracts/Show', [
            'company' => [
                'id' => (int) $data['company']->getKey(),
                'name' => $data['company']->name,
            ],
            'contract' => $this->contractDetailsData($data['contract'], $data['canManage']),
            'coverage' => $data['coverage'],
            'canManage' => $data['canManage'],
            'products' => $data['products']
                ->map(fn ($product): array => [
                    'id' => (int) $product->getKey(),
                    'name' => $product->name,
                    'code' => $product->code,
                ])
                ->all(),
            'modules' => $data['modules']
                ->map(fn ($module): array => [
                    'id' => (int) $module->getKey(),
                    'name' => $module->name,
                    'code' => $module->code,
                ])
                ->all(),
            'currencies' => config('currencies.codes'),
        ]);
    }

    public function renew(Request $request, int $contractId, ContractManagementService $service): RedirectResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:5000'],
        ]);

        $service->renewContract(
            $this->authenticatedUser($request),
            $contractId,
            $data['starts_at'],
            $data['ends_at'],
            $data['reason'] ?? null,
        );

        return back()->with('success', 'Se creó un nuevo período sin alterar el historial anterior.');
    }

    public function addProduct(
        StoreContractProductItemRequest $request,
        int $contractId,
        int $periodId,
        ContractManagementService $service,
    ): RedirectResponse {
        $service->addProduct(
            $this->authenticatedUser($request),
            $contractId,
            $periodId,
            $request->validated(),
        );

        return back()->with('success', 'El producto fue agregado al período y sus módulos quedaron registrados como snapshot.');
    }

    public function addDirectModule(
        StoreContractModuleItemRequest $request,
        int $contractId,
        int $periodId,
        ContractManagementService $service,
    ): RedirectResponse {
        $data = $request->validated();
        $service->addDirectModule(
            $this->authenticatedUser($request),
            $contractId,
            $periodId,
            (int) $data['module_id'],
            $data['reason'] ?? null,
        );

        return back()->with('success', 'El módulo fue agregado como fuente de contratación directa.');
    }

    public function suspend(
        ContractReasonRequest $request,
        int $contractId,
        int $periodId,
        ContractManagementService $service,
    ): RedirectResponse {
        $service->suspendPeriod(
            $this->authenticatedUser($request),
            $contractId,
            $periodId,
            $request->validated()['reason'],
        );

        return back()->with('success', 'El período fue suspendido y la operación quedó auditada.');
    }

    public function activate(
        Request $request,
        int $contractId,
        int $periodId,
        ContractManagementService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:5000'],
        ]);
        $service->activatePeriod(
            $this->authenticatedUser($request),
            $contractId,
            $periodId,
            $data['reason'] ?? null,
        );

        return back()->with('success', 'El período fue activado.');
    }

    public function resume(
        Request $request,
        int $contractId,
        int $periodId,
        ContractManagementService $service,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:5000'],
        ]);
        $service->resumePeriod(
            $this->authenticatedUser($request),
            $contractId,
            $periodId,
            $data['reason'] ?? null,
        );

        return back()->with('success', 'El período fue reanudado; el intervalo de suspensión se conserva.');
    }

    public function cancelPeriod(
        ContractReasonRequest $request,
        int $contractId,
        int $periodId,
        ContractManagementService $service,
    ): RedirectResponse {
        $service->cancelPeriod(
            $this->authenticatedUser($request),
            $contractId,
            $periodId,
            $request->validated()['reason'],
        );

        return back()->with('success', 'El período fue cancelado sin eliminar sus líneas ni su historial.');
    }

    public function cancelProduct(
        ContractReasonRequest $request,
        int $contractId,
        int $periodId,
        int $itemId,
        ContractManagementService $service,
    ): RedirectResponse {
        $service->cancelProduct(
            $this->authenticatedUser($request),
            $contractId,
            $periodId,
            $itemId,
            $request->validated()['reason'],
        );

        return back()->with('success', 'La línea de producto fue cancelada; las demás fuentes no se modificaron.');
    }

    public function cancelDirectModule(
        ContractReasonRequest $request,
        int $contractId,
        int $periodId,
        int $itemId,
        ContractManagementService $service,
    ): RedirectResponse {
        $service->cancelDirectModule(
            $this->authenticatedUser($request),
            $contractId,
            $periodId,
            $itemId,
            $request->validated()['reason'],
        );

        return back()->with('success', 'La línea de módulo directo fue cancelada sin afectar otras fuentes.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array{id: int, name: string, reference: ?string, latestPeriod: ?array<string, int|string|null>, periodCount: int}
     */
    private function contractSummary(Contract $contract): array
    {
        $latestPeriod = $contract->periods->first();

        return [
            'id' => (int) $contract->getKey(),
            'name' => $contract->name,
            'reference' => $contract->reference,
            'periodCount' => (int) $contract->periods_count,
            'latestPeriod' => $latestPeriod === null ? null : [
                'id' => (int) $latestPeriod->getKey(),
                'startsAt' => $latestPeriod->starts_at->toIso8601String(),
                'endsAt' => $latestPeriod->ends_at->toIso8601String(),
                'status' => $this->periodState($latestPeriod),
            ],
        ];
    }

    /**
     * @return array{id: int, name: string, reference: ?string, periods: list<array<string, mixed>>}
     */
    private function contractDetailsData(Contract $contract, bool $canManage): array
    {
        $latestPeriodId = $contract->periods->first()?->getKey();

        return [
            'id' => (int) $contract->getKey(),
            'name' => $contract->name,
            'reference' => $contract->reference,
            'periods' => $contract->periods
                ->map(fn (ContractPeriod $period): array => [
                    'id' => (int) $period->getKey(),
                    'startsAt' => $period->starts_at->toIso8601String(),
                    'endsAt' => $period->ends_at->toIso8601String(),
                    'status' => $this->periodState($period),
                    'canRenew' => $canManage
                        && $period->getKey() === $latestPeriodId
                        && in_array($period->status->value, ['active', 'expired'], true),
                    'events' => $this->periodEvents($period->events),
                    'products' => $period->productItems
                        ->map(fn (ContractProductItem $item): array => [
                            'id' => (int) $item->getKey(),
                            'name' => $item->product->name,
                            'code' => $item->product->code,
                            'quantity' => (int) $item->quantity,
                            'unitPrice' => $item->unit_price,
                            'currency' => $item->currency,
                            'modules' => $item->moduleSnapshots
                                ->map(fn ($snapshot): array => [
                                    'id' => (int) $snapshot->module->getKey(),
                                    'name' => $snapshot->module->name,
                                    'code' => $snapshot->module->code,
                                ])
                                ->all(),
                            'cancelled' => $this->itemCancelled($item->events),
                            'events' => $this->productEvents($item->events),
                        ])
                        ->all(),
                    'directModules' => $period->moduleItems
                        ->map(fn (ContractModuleItem $item): array => [
                            'id' => (int) $item->getKey(),
                            'moduleId' => (int) $item->module->getKey(),
                            'name' => $item->module->name,
                            'code' => $item->module->code,
                            'cancelled' => $this->itemCancelled($item->events),
                            'events' => $this->moduleEvents($item->events),
                        ])
                        ->all(),
                    'canSuspend' => $canManage && $period->status->value === 'active',
                    'canActivate' => $canManage
                        && $period->status->value === 'draft'
                        && $period->ends_at->isFuture(),
                    'canAddLines' => $canManage
                        && in_array($period->status->value, ['draft', 'active'], true)
                        && $period->ends_at->isFuture(),
                    'canResume' => $canManage && $period->status->value === 'suspended',
                    'canCancel' => $canManage
                        && in_array($period->status->value, ['draft', 'active', 'suspended'], true),
                ])
                ->all(),
        ];
    }

    private function periodState(ContractPeriod $period): string
    {
        if ($period->status->value === 'active' && $period->starts_at->isFuture()) {
            return 'scheduled';
        }

        return $period->effectiveStatus()->value;
    }

    private function itemCancelled(Collection $events): bool
    {
        return $events->contains(
            fn (ContractProductItemEvent|ContractModuleItemEvent $event): bool => $event->action->value === 'cancelled',
        );
    }

    /**
     * @param  Collection<int, ContractPeriodEvent>  $events
     * @return list<array{action: string, at: string, reason: ?string, actor: ?string}>
     */
    private function periodEvents(Collection $events): array
    {
        return $events
            ->sortBy(fn (ContractPeriodEvent $event): string => $event->effective_at->toIso8601String())
            ->map(fn (ContractPeriodEvent $event): array => [
                'action' => $event->action->value,
                'at' => $event->effective_at->toIso8601String(),
                'reason' => $event->reason,
                'actor' => $event->actor?->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, ContractProductItemEvent>  $events
     * @return list<array{action: string, at: string, reason: ?string, actor: ?string}>
     */
    private function productEvents(Collection $events): array
    {
        return $events
            ->sortBy(fn (ContractProductItemEvent $event): string => $event->effective_at->toIso8601String())
            ->map(fn (ContractProductItemEvent $event): array => [
                'action' => $event->action->value,
                'at' => $event->effective_at->toIso8601String(),
                'reason' => $event->reason,
                'actor' => $event->actor?->name,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, ContractModuleItemEvent>  $events
     * @return list<array{action: string, at: string, reason: ?string, actor: ?string}>
     */
    private function moduleEvents(Collection $events): array
    {
        return $events
            ->sortBy(fn (ContractModuleItemEvent $event): string => $event->effective_at->toIso8601String())
            ->map(fn (ContractModuleItemEvent $event): array => [
                'action' => $event->action->value,
                'at' => $event->effective_at->toIso8601String(),
                'reason' => $event->reason,
                'actor' => $event->actor?->name,
            ])
            ->values()
            ->all();
    }
}
