<?php

namespace App\Http\Controllers;

use App\Enums\IdentityType;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\Presupuesto;
use App\Models\PresupuestoGrupo;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrdenCompraController extends Controller
{
    public function __construct(
        private readonly CompanyAdministrationService $companyAdministrationService,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $this->authorizedUser($request);
        $filters = $request->validate([
            'idCliente' => ['nullable', 'integer'],
        ]);
        $companyId = isset($filters['idCliente']) ? (int) $filters['idCliente'] : null;
        $companies = $this->companyAdministrationService->companiesForBudgetManagement($actor);
        $companyIds = $companies->modelKeys();

        $hasLegacyBudgetTables = $this->hasLegacyBudgetTables();
        $query = PurchaseOrder::query()
            ->with(['company:id,name,nit', 'items'])
            ->whereIn('company_id', $companyIds)
            ->orderByDesc('id');

        if ($companyId !== null) {
            $this->companyForOrderManagement($actor, $companyId);
            $query->where('company_id', $companyId);
        }

        if ($hasLegacyBudgetTables) {
            $query->with('budget.grupos');
        }

        $presupuestos = $hasLegacyBudgetTables
            ? Presupuesto::query()
                ->whereIn('idEmpresa', $companyIds)
                ->with('grupos')
                ->orderByDesc('id')
                ->get(['id', 'nombre', 'idEmpresa', 'total', 'vigencia'])
            : collect();

        return Inertia::render('OrdenesCompra/Index', [
            'ordenes' => $query->paginate(15)->withQueryString(),
            'companies' => $companies->map(static fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
                'nit' => $company->nit,
            ])->all(),
            'presupuestos' => $presupuestos,
            'filters' => [
                'idCliente' => $companyId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $this->authorizedUser($request);
        $hasLegacyBudgetTables = $this->hasLegacyBudgetTables();
        $budgetRules = ['nullable', 'integer'];
        $budgetRules[] = $hasLegacyBudgetTables
            ? Rule::exists('presupuestos', 'id')->where('idEmpresa', $request->integer('idCliente'))
            : 'prohibited';

        $validated = $request->validate([
            'idCliente' => ['required', 'integer', Rule::exists('companies', 'id')],
            'idPresupuesto' => $budgetRules,
            'referencia' => ['nullable', 'string', 'max:100'],
            'observacion' => ['nullable', 'string', 'max:250'],
            'idEstado' => ['nullable', 'integer'],
            'estadoFacturacion' => ['nullable', 'string', 'max:10'],
            'numeroFacturacion' => ['nullable', 'string', 'max:50'],
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*' => ['required', 'array:producto,valor,fecha_inicio,fecha_fin,estado,observacion'],
            'rows.*.producto' => ['required', 'string', 'max:160'],
            'rows.*.valor' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'rows.*.fecha_inicio' => ['nullable', 'date'],
            'rows.*.fecha_fin' => ['nullable', 'date'],
            'rows.*.estado' => ['required', 'string', 'max:30'],
            'rows.*.observacion' => ['nullable', 'string', 'max:250'],
        ]);

        $this->companyForOrderManagement($actor, (int) $validated['idCliente']);

        DB::transaction(function () use ($validated, $actor): void {
            $purchaseOrder = PurchaseOrder::create([
                'company_id' => (int) $validated['idCliente'],
                'legacy_budget_id' => $validated['idPresupuesto'] ?? null,
                'reference' => $validated['referencia'] ?? null,
                'observation' => $validated['observacion'] ?? null,
                'status_id' => (int) ($validated['idEstado'] ?? 1),
                'billing_status' => $validated['estadoFacturacion'] ?? null,
                'invoice_number' => $validated['numeroFacturacion'] ?? null,
                'created_by_user_id' => $actor->getKey(),
            ]);

            foreach (array_values($validated['rows']) as $sortOrder => $row) {
                $purchaseOrder->items()->create([
                    'product' => $row['producto'],
                    'amount' => $row['valor'] ?? null,
                    'start_date' => $row['fecha_inicio'] ?? null,
                    'end_date' => $row['fecha_fin'] ?? null,
                    'status' => $row['estado'],
                    'observation' => $row['observacion'] ?? null,
                    'sort_order' => $sortOrder,
                ]);
            }
        });

        return back()->with('success', 'Orden de compra guardada correctamente.');
    }

    public function updateStatus(Request $request, PurchaseOrder $orden): RedirectResponse
    {
        $actor = $this->authorizedUser($request);
        $this->companyForOrderManagement($actor, (int) $orden->company_id);

        $validated = $request->validate([
            'idEstado' => ['required', 'integer'],
        ]);

        $orden->update(['status_id' => (int) $validated['idEstado']]);

        return back()->with('success', 'Estado de la orden actualizado.');
    }

    private function authorizedUser(Request $request): User
    {
        $actor = $request->user();
        abort_unless(
            $actor instanceof User
                && $actor->isActive()
                && $actor->identity_type === IdentityType::DataellaEmployee
                && $actor->can(SystemPermissionCode::PurchaseOrdersManage->value),
            403,
        );

        return $actor;
    }

    private function companyForOrderManagement(User $actor, int $companyId): Company
    {
        $company = $this->companyAdministrationService->company($actor, $companyId);
        abort_unless(in_array($company->commercial_status, ['client', 'lead'], true), 403);

        return $company;
    }

    private function hasLegacyBudgetTables(): bool
    {
        return Schema::hasTable((new Presupuesto)->getTable())
            && Schema::hasTable((new PresupuestoGrupo)->getTable());
    }
}
