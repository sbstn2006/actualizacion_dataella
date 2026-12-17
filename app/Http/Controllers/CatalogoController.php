<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatalogoRequest;
use App\Models\CatalogoGrupo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CatalogoController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($filters['search'] ?? '');

        $items = CatalogoGrupo::query()
            ->when($search !== '', fn ($q) => $q->where('grupoES', 'like', "%{$search}%"))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $categorias = DB::table('categoria')->orderBy('id')->get();
        $clasificaciones = DB::table('clasificaion_list')->orderBy('id')->get();
        $tiposProceso = DB::table('tipoproceso')->orderBy('id')->get();

        return Inertia::render('Catalogo/Index', [
            'items' => $items,
            'filters' => ['search' => $search],
            'categorias' => $categorias,
            'clasificaciones' => $clasificaciones,
            'tiposProceso' => $tiposProceso,
        ]);
    }

    public function store(CatalogoRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        CatalogoGrupo::create([
            ...$validated,
            'idUsuario' => $request->user()->id,
            'precio' => $validated['precio'] ?? 0,
        ]);

        return back()->with('success', 'Registro de catálogo guardado.');
    }

    public function update(CatalogoRequest $request, int $catalogo): RedirectResponse
    {
        CatalogoGrupo::query()->findOrFail($catalogo)->update($request->validated());

        return back()->with('success', 'Registro de catálogo actualizado.');
    }
}
