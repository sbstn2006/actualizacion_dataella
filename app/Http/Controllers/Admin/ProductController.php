<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = $filters['search'] ?? '';
        $products = Product::query()
            ->with('category')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('classification', 'like', '%'.$search.'%')
                        ->orWhere('type', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (Product $product): array => [
                'id' => (int) $product->getKey(),
                'name' => $product->name,
                'code' => $product->code,
                'description' => $product->description,
                'categoryId' => $product->category_id === null ? null : (int) $product->category_id,
                'categoryName' => $product->category?->name_es,
                'classification' => $product->classification,
                'price' => $product->price,
                'type' => $product->type,
                'range' => $product->product_range,
                'unit' => $product->unit,
                'status' => $product->status->value,
            ]);

        return Inertia::render('Admin/Products/Index', [
            'products' => $products,
            'categories' => Category::query()->orderBy('name_es')->get(['id', 'name_es']),
            'search' => $search,
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        Product::query()->create($request->validated());

        return back()->with('success', 'El producto fue creado.');
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return back()->with('success', 'El producto fue actualizado.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->catalogItems()->exists()
            || $product->companyProducts()->exists()
            || $product->contractProductItems()->exists()
            || $product->modules()->exists()) {
            return back()->with('error', 'No se puede eliminar un producto que ya tiene relaciones comerciales o de acceso.');
        }

        $product->delete();

        return back()->with('success', 'El producto fue eliminado.');
    }
}
