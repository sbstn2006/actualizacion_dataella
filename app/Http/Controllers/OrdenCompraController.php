<?php

namespace App\Http\Controllers;

use App\Enums\IdentityType;
use App\Enums\SystemPermissionCode;
use App\Models\Company;
use App\Models\OrdenCompra;
use App\Models\Presupuesto;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $query = OrdenCompra::query()
            ->with(['company', 'presupuesto.grupos'])
            ->whereIn('idCliente', $companyIds)
            ->orderByDesc('id');

        if ($companyId !== null) {
            $this->companyForOrderManagement($actor, $companyId);
            $query->where('idCliente', $companyId);
        }

        $presupuestos = Presupuesto::query()
            ->whereIn('idEmpresa', $companyIds)
            ->with('grupos')
            ->orderByDesc('id')
            ->get(['id', 'nombre', 'idEmpresa', 'total', 'vigencia']);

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

        $validated = $request->validate([
            'idCliente' => ['required', 'integer', Rule::exists('companies', 'id')],
            'idPresupuesto' => [
                'nullable',
                'integer',
                Rule::exists('presupuestos', 'id')
                    ->where('idEmpresa', $request->integer('idCliente')),
            ],
            'referencia' => ['nullable', 'string', 'max:100'],
            'observacion' => ['nullable', 'string', 'max:250'],
            'idEstado' => ['nullable', 'integer'],
            'estadoFacturacion' => ['nullable', 'string', 'max:10'],
            'numeroFacturacion' => ['nullable', 'string', 'max:50'],
        ]);

        $this->companyForOrderManagement($actor, (int) $validated['idCliente']);

        OrdenCompra::create([
            ...$validated,
            'idUsuario' => $actor->getKey(),
            'idEstado' => $validated['idEstado'] ?? 1,
        ]);

        return back()->with('success', 'Orden de compra guardada correctamente.');
    }

    public function updateStatus(Request $request, OrdenCompra $orden): RedirectResponse
    {
        $actor = $this->authorizedUser($request);
        $this->companyForOrderManagement($actor, (int) $orden->idCliente);

        $validated = $request->validate([
            'idEstado' => ['required', 'integer'],
        ]);

        $orden->update(['idEstado' => (int) $validated['idEstado']]);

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
}
