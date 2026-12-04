<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = $filters['search'] ?? '';
        $categories = Category::query()
            ->withCount('products')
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
            ->through(static fn (Category $category): array => [
                'id' => (int) $category->getKey(),
                'name_es' => $category->name_es,
                'name_en' => $category->name_en,
                'name_pt' => $category->name_pt,
                'price' => $category->price,
                'observation' => $category->observation,
                'productsCount' => $category->products_count,
            ]);

        return Inertia::render('Admin/Categories/Index', [
            'categories' => $categories,
            'search' => $search,
        ]);
    }

    public function export(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = $filters['search'] ?? '';
        $categories = Category::query()
            ->withCount('products')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name_es', 'like', '%'.$search.'%')
                        ->orWhere('name_en', 'like', '%'.$search.'%')
                        ->orWhere('name_pt', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name_es')
            ->orderBy('id')
            ->get()
            ->map(static fn (Category $category): array => [
                'id' => (int) $category->getKey(),
                'name_es' => $category->name_es,
                'name_en' => $category->name_en,
                'name_pt' => $category->name_pt,
                'price' => $category->price,
                'observation' => $category->observation,
                'productsCount' => $category->products_count,
            ]);

        return Inertia::render('Admin/Categories/Print', [
            'categories' => $categories,
            'search' => $search,
        ]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        Category::query()->create($request->validated());

        return back()->with('success', 'La categoría fue creada.');
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        return back()->with('success', 'La categoría fue actualizada.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->products()->exists()) {
            return back()->with('error', 'No se puede eliminar una categoría asociada a productos.');
        }

        $category->delete();

        return back()->with('success', 'La categoría fue eliminada.');
    }
}
