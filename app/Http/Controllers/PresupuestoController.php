<?php

namespace App\Http\Controllers;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Enums\SystemPermissionCode;
use App\Http\Requests\StorePresupuestoRequest;
use App\Models\Company;
use App\Models\Presupuesto;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use App\Services\Rbac\PresupuestoAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PresupuestoController extends Controller
{
    public function __construct(
        private readonly PresupuestoAdministrationService $presupuestoService,
        private readonly CompanyAdministrationService $companyAdministrationService,
    ) {}

    public function index(Request $request): Response
    {
        $actor = $this->authorizedBudgetUser($request);
        $filters = $request->validate([
            'idEmpresa' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $companies = $this->companyAdministrationService->companiesForBudgetManagement($actor);
        $companyIds = $companies->modelKeys();
        $companyId = isset($filters['idEmpresa']) ? (int) $filters['idEmpresa'] : null;

        if ($companyId !== null) {
            $this->companyForBudgetManagement($actor, $companyId);
        }

        $query = Presupuesto::query()
            ->whereIn('idEmpresa', $companyIds)
            ->with('company:id,name')
            ->orderByDesc('id');

        if ($companyId !== null) {
            $query->where('idEmpresa', $companyId);
        }

        $search = trim($filters['search'] ?? '');

        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('nombre', 'like', '%'.$search.'%')
                    ->orWhere('representante', 'like', '%'.$search.'%')
                    ->orWhere('nombre_proyecto', 'like', '%'.$search.'%');
            });
        }

        return Inertia::render('Presupuestos/Index', [
            'presupuestos' => $query->paginate(15)->withQueryString(),
            'companies' => $companies->map(static fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
                'nit' => $company->nit,
                'commercial_status' => $company->commercial_status,
                'status' => $company->status->value,
            ])->all(),
            'filters' => [
                'idEmpresa' => $companyId,
                'search' => $search,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $actor = $this->authorizedBudgetUser($request);

        return Inertia::render('Presupuestos/Create', [
            'companies' => $this->companyAdministrationService
                ->companiesForBudgetManagement($actor)
                ->map(static fn (Company $company): array => [
                    'id' => (int) $company->getKey(),
                    'name' => $company->name,
                    'nit' => $company->nit,
                    'commercial_status' => $company->commercial_status,
                    'status' => $company->status->value,
                ])
                ->all(),
            'defaultRepresentative' => $actor->name,
        ]);
    }

    public function store(StorePresupuestoRequest $request): RedirectResponse
    {
        $actor = $this->authorizedBudgetUser($request);
        $validated = $request->validated();
        $company = $this->companyForBudgetManagement($actor, (int) $validated['idEmpresa']);

        abort_unless($company->status === RecordStatus::Active, 403);

        $presupuesto = $this->presupuestoService->createPresupuesto(
            actor: $actor,
            payload: $validated,
            items: $validated['items'],
        );

        return redirect()
            ->route('presupuestos.index', ['idEmpresa' => $presupuesto->idEmpresa])
            ->with('success', "Presupuesto #{$presupuesto->id} creado correctamente.");
    }

    public function show(Request $request, Presupuesto $presupuesto): Response
    {
        $actor = $this->authorizedBudgetUser($request);
        $company = $this->companyForBudgetManagement($actor, (int) $presupuesto->idEmpresa);
        $presupuesto->load('grupos');

        return Inertia::render('Presupuestos/Show', [
            'presupuesto' => [
                'id' => (int) $presupuesto->getKey(),
                'nombre' => $presupuesto->nombre,
                'nombreProyecto' => $presupuesto->nombre_proyecto,
                'vigencia' => $presupuesto->vigencia?->toDateString(),
                'formaPago' => $presupuesto->formaPago,
                'cantidadCuotas' => $presupuesto->cantidadCuotas,
                'descuento' => $presupuesto->descuento,
                'subtotal' => $presupuesto->subtotal,
                'valorDescuento' => $presupuesto->valorDescuento,
                'iva' => $presupuesto->iva,
                'total' => $presupuesto->total,
                'representante' => $presupuesto->representante,
                'correo' => $presupuesto->correo,
                'observacion' => $presupuesto->observacion,
                'estado' => (int) $presupuesto->idEstado,
                'company' => [
                    'id' => (int) $company->getKey(),
                    'name' => $company->name,
                    'nit' => $company->nit,
                    'commercialStatus' => $company->commercial_status,
                ],
                'items' => $presupuesto->grupos
                    ->map(static fn ($item): array => [
                        'id' => (int) $item->getKey(),
                        'groupId' => (int) $item->idGrupo,
                        'quantity' => $item->cantidad,
                        'unitValue' => $item->valor_unitario,
                        'discountPercent' => $item->porcentajeDescuento,
                        'discountValue' => $item->valor_descuento,
                        'total' => $item->valor_total,
                        'type' => $item->tipo_presupuesto,
                        'months' => $item->cantidad_meses,
                        'observation' => $item->observacion_edit,
                    ])
                    ->all(),
            ],
        ]);
    }

    public function toggleActive(Request $request, Presupuesto $presupuesto): RedirectResponse
    {
        $actor = $this->authorizedBudgetUser($request);
        $this->companyForBudgetManagement($actor, (int) $presupuesto->idEmpresa);

        $presupuesto->update([
            'idEstado' => (int) $presupuesto->idEstado === Presupuesto::ACTIVE_STATE_ID
                ? Presupuesto::INACTIVE_STATE_ID
                : Presupuesto::ACTIVE_STATE_ID,
        ]);

        return back()->with('success', 'Estado del presupuesto actualizado.');
    }

    private function authorizedBudgetUser(Request $request): User
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User
                && $user->identity_type === IdentityType::DataellaEmployee
                && ($user->can(SystemPermissionCode::CommercialPortfolioManage->value)
                    || $user->can(SystemPermissionCode::ClientsManage->value)),
            403,
        );

        return $user;
    }

    private function companyForBudgetManagement(User $actor, int $companyId): Company
    {
        $company = $this->companyAdministrationService->company($actor, $companyId);
        abort_unless(in_array($company->commercial_status, ['client', 'lead'], true), 403);

        return $company;
    }
}
