<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\OrdenCompra;
use App\Models\Presupuesto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrdenCompraController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $companyId = $request->integer('idCliente') ?: null;

        $query = OrdenCompra::query()
            ->with(['company', 'presupuesto.grupos'])
            ->orderByDesc('id');

        if (! $this->hasGlobalScope($user) && ! empty($user->idEmpresa)) {
            $query->where('idCliente', (int) $user->idEmpresa);
        } elseif ($companyId) {
            $query->where('idCliente', $companyId);
        }

        $companies = Company::query()
            ->when(! $this->hasGlobalScope($user) && ! empty($user->idEmpresa), fn ($q) => $q->where('id', (int) $user->idEmpresa))
            ->orderBy('name')
            ->get(['id', 'name', 'nit']);

        $presupuestos = Presupuesto::query()
            ->when(! $this->hasGlobalScope($user) && ! empty($user->idEmpresa), fn ($q) => $q->where('idEmpresa', (int) $user->idEmpresa))
            ->with('grupos')
            ->orderByDesc('id')
            ->get(['id', 'nombre', 'idEmpresa', 'total', 'vigencia']);

        return Inertia::render('OrdenesCompra/Index', [
            'ordenes' => $query->paginate(15)->withQueryString(),
            'companies' => $companies,
            'presupuestos' => $presupuestos,
            'filters' => [
                'idCliente' => $companyId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor = $request->user();

        $validated = $request->validate([
            'idCliente' => ['required', 'integer'],
            'idPresupuesto' => ['nullable', 'integer'],
            'referencia' => ['nullable', 'string', 'max:100'],
            'observacion' => ['nullable', 'string', 'max:250'],
            'idEstado' => ['nullable', 'integer'],
            'estadoFacturacion' => ['nullable', 'string', 'max:10'],
            'numeroFacturacion' => ['nullable', 'string', 'max:50'],
        ]);

        if (! $this->hasGlobalScope($actor) && ! empty($actor->idEmpresa) && (int) $validated['idCliente'] !== (int) $actor->idEmpresa) {
            abort(403, 'No tienes permiso para crear órdenes de compra para este cliente.');
        }

        OrdenCompra::create([
            ...$validated,
            'idUsuario' => $actor?->id,
            'idEstado' => $validated['idEstado'] ?? 1,
        ]);

        return back()->with('success', 'Orden de compra guardada correctamente.');
    }

    public function updateStatus(Request $request, OrdenCompra $orden): RedirectResponse
    {
        $actor = $request->user();

        if (! $this->hasGlobalScope($actor) && ! empty($actor->idEmpresa) && (int) $orden->idCliente !== (int) $actor->idEmpresa) {
            abort(403);
        }

        $validated = $request->validate([
            'idEstado' => ['required', 'integer'],
        ]);

        $orden->update(['idEstado' => (int) $validated['idEstado']]);

        return back()->with('success', 'Estado de la orden actualizado.');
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
            return $user->can('purchase_orders.manage') || $user->can('platform.configure');
        }

        return false;
    }
}