<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePresupuestoRequest;
use App\Models\Company;
use App\Models\Presupuesto;
use App\Services\Rbac\PresupuestoAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PresupuestoController extends Controller
{
    public function __construct(
        private readonly PresupuestoAdministrationService $presupuestoService,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $companyId = $request->integer('idEmpresa') ?: null;

        $query = Presupuesto::query()
            ->with(['company', 'grupos'])
            ->orderByDesc('id');

        // Aplica alcance por empresa si el usuario está restringido a una empresa
        if (! $this->hasGlobalScope($user) && ! empty($user->idEmpresa)) {
            $query->where('idEmpresa', (int) $user->idEmpresa);
        } elseif ($companyId) {
            $query->where('idEmpresa', $companyId);
        }

        if ($request->filled('search')) {
            $search = (string) $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('representante', 'like', "%{$search}%")
                    ->orWhere('nombre_proyecto', 'like', "%{$search}%");
            });
        }

        $companies = Company::query()
            ->when(! $this->hasGlobalScope($user) && ! empty($user->idEmpresa), fn ($q) => $q->where('id', (int) $user->idEmpresa))
            ->orderBy('name')
            ->get(['id', 'name', 'nit', 'commercial_status']);

        return Inertia::render('Presupuestos/Index', [
            'presupuestos' => $query->paginate(15)->withQueryString(),
            'companies' => $companies,
            'filters' => [
                'idEmpresa' => $companyId,
                'search' => (string) $request->string('search'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();

        $companies = Company::query()
            ->when(! $this->hasGlobalScope($user) && ! empty($user->idEmpresa), fn ($q) => $q->where('id', (int) $user->idEmpresa))
            ->orderBy('name')
            ->get(['id', 'name', 'nit', 'commercial_status']);

        return Inertia::render('Presupuestos/Create', [
            'companies' => $companies,
            'defaultRepresentative' => $user?->name ?? '',
        ]);
    }

    public function store(StorePresupuestoRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $validated = $request->validated();

        if (! $this->hasGlobalScope($actor) && ! empty($actor->idEmpresa) && (int) $validated['idEmpresa'] !== (int) $actor->idEmpresa) {
            abort(403, 'No tienes permiso para crear presupuestos para otra empresa.');
        }

        $presupuesto = $this->presupuestoService->createPresupuesto(
            actor: $actor,
            payload: $validated,
            items: $validated['items'],
        );

        return redirect()
            ->route('presupuestos.index', ['idEmpresa' => $presupuesto->idEmpresa])
            ->with('success', "Presupuesto #{$presupuesto->id} creado correctamente.");
    }

    public function toggleActive(Request $request, Presupuesto $presupuesto): RedirectResponse
    {
        $actor = $request->user();

        if (! $this->hasGlobalScope($actor) && ! empty($actor->idEmpresa) && (int) $presupuesto->idEmpresa !== (int) $actor->idEmpresa) {
            abort(403);
        }

        $presupuesto->update([
            'idEstado' => (int) $presupuesto->idEstado === 1 ? 0 : 1,
        ]);

        return back()->with('success', 'Estado del presupuesto actualizado.');
    }

    private function hasGlobalScope($user): bool
    {
        if (! $user) {
            return false;
        }

        $role = strtolower((string) ($user->role ?? $user->rol ?? ''));
        if (in_array($role, ['root', 'superadmin', 'admin'], true)) {
            return true;
        }

        if (! empty($user->is_root) || ! empty($user->is_super_admin)) {
            return true;
        }

        if (method_exists($user, 'hasRole')) {
            foreach (['root', 'superadmin', 'admin'] as $roleName) {
                if ($user->hasRole($roleName)) {
                    return true;
                }
            }
        }

        if (method_exists($user, 'can')) {
            return $user->can('platform.configure') || $user->can('clients.manage');
        }

        return false;
    }
}