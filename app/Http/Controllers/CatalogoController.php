<?php

namespace App\Http\Controllers;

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
        $search = trim((string) $request->string('search'));

        $items = CatalogoGrupo::query()
            ->when($search !== '', fn ($q) => $q->where('grupoES', 'like', "%{$search}%"))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $categorias = DB::table('categoria')->orderBy('id')->get();
        $clasificaciones = DB::table('clasificaion_list')->orderBy('id')->get();

        return Inertia::render('Catalogo/Index', [
            'items' => $items,
            'filters' => ['search' => $search],
            'categorias' => $categorias,
            'clasificaciones' => $clasificaciones,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'grupoES' => ['required', 'string', 'max:60'],
            'grupoEN' => ['nullable', 'string', 'max:60'],
            'grupoPT' => ['nullable', 'string', 'max:60'],
            'clasificacion' => ['nullable', 'string', 'max:100'],
            'precio' => ['nullable', 'numeric', 'min:0'],
            'idCategoria' => ['nullable', 'integer'],
            'idTipo' => ['nullable', 'integer'],
            'rango' => ['nullable', 'string', 'max:100'],
            'unidad_medida' => ['nullable', 'string', 'max:100'],
            'observacion' => ['nullable', 'string', 'max:250'],
        ]);

        CatalogoGrupo::create([
            ...$validated,
            'idUsuario' => $request->user()?->id,
            'precio' => $validated['precio'] ?? 0,
        ]);

        return back()->with('success', 'Registro de catálogo guardado.');
    }

    public function update(Request $request, CatalogoGrupo $catalogo): RedirectResponse
    {
        $validated = $request->validate([
            'grupoES' => ['required', 'string', 'max:60'],
            'grupoEN' => ['nullable', 'string', 'max:60'],
            'grupoPT' => ['nullable', 'string', 'max:60'],
            'clasificacion' => ['nullable', 'string', 'max:100'],
            'precio' => ['nullable', 'numeric', 'min:0'],
            'idCategoria' => ['nullable', 'integer'],
            'idTipo' => ['nullable', 'integer'],
            'rango' => ['nullable', 'string', 'max:100'],
            'unidad_medida' => ['nullable', 'string', 'max:100'],
            'observacion' => ['nullable', 'string', 'max:250'],
        ]);

        $catalogo->update($validated);

        return back()->with('success', 'Registro de catálogo actualizado.');
    }
}