<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogActionRequest;
use App\Models\CatalogAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CatalogActionController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = $filters['search'] ?? '';
        $actions = CatalogAction::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name_es', 'like', '%'.$search.'%')
                        ->orWhere('name_en', 'like', '%'.$search.'%')
                        ->orWhere('name_pt', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name_es')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (CatalogAction $action): array => [
                'id' => (int) $action->getKey(),
                'name_es' => $action->name_es,
                'name_en' => $action->name_en,
                'name_pt' => $action->name_pt,
                'observation' => $action->observation,
            ]);

        return Inertia::render('Admin/Actions/Index', [
            'actions' => $actions,
            'search' => $search,
        ]);
    }

    public function store(CatalogActionRequest $request): RedirectResponse
    {
        CatalogAction::query()->create($request->validated());

        return back()->with('success', 'La acción fue creada.');
    }

    public function update(CatalogActionRequest $request, CatalogAction $catalogAction): RedirectResponse
    {
        $catalogAction->update($request->validated());

        return back()->with('success', 'La acción fue actualizada.');
    }

    public function destroy(CatalogAction $catalogAction): RedirectResponse
    {
        if ($catalogAction->companyProducts()->exists()) {
            return back()->with('error', 'No se puede eliminar una acción asignada a productos personalizados.');
        }

        $catalogAction->delete();

        return back()->with('success', 'La acción fue eliminada.');
    }
}
