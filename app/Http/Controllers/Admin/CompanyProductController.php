<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyProductRequest;
use App\Models\CatalogAction;
use App\Models\Company;
use App\Models\CompanyProduct;
use App\Models\Product;
use App\Models\User;
use App\Services\Rbac\CompanyAdministrationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CompanyProductController extends Controller
{
    public function directory(
        Request $request,
        CompanyAdministrationService $service,
    ): Response {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $search = $filters['search'] ?? '';
        $companies = $service->companies($actor, $search !== '' ? $search : null);
        $companies->getCollection()->loadCount('companyProducts');

        return Inertia::render('Admin/CompanyProducts/Directory', [
            'companies' => $companies->through(static fn (Company $company): array => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
                'nit' => $company->nit,
                'status' => $company->status->value,
                'assignedProductsCount' => (int) $company->company_products_count,
            ]),
            'search' => $search,
        ]);
    }

    public function index(
        Request $request,
        int $companyId,
        CompanyAdministrationService $service,
    ): Response {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $company = $this->companyForManagement($request, $companyId, $service);
        $search = $filters['search'] ?? '';
        $companyProducts = $company->companyProducts()
            ->with(['product', 'catalogActions'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('custom_name', 'like', '%'.$search.'%')
                        ->orWhereHas('product', function (Builder $productQuery) use ($search): void {
                            $productQuery->where('name', 'like', '%'.$search.'%')
                                ->orWhere('code', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(static fn (CompanyProduct $companyProduct): array => [
                'id' => (int) $companyProduct->getKey(),
                'productId' => (int) $companyProduct->product_id,
                'productName' => $companyProduct->product->name,
                'productCode' => $companyProduct->product->code,
                'customName' => $companyProduct->custom_name,
                'configuration' => $companyProduct->configuration ?? [],
                'status' => $companyProduct->status->value,
                'actions' => $companyProduct->catalogActions
                    ->map(static fn (CatalogAction $action): array => [
                        'id' => (int) $action->getKey(),
                        'name' => $action->name_es,
                    ])
                    ->all(),
            ]);

        return Inertia::render('Admin/CompanyProducts/Index', [
            'company' => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
            ],
            'companyProducts' => $companyProducts,
            'products' => Product::query()
                ->where('status', RecordStatus::Active->value)
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'actions' => CatalogAction::query()
                ->orderBy('name_es')
                ->get(['id', 'name_es', 'name_en', 'name_pt']),
            'search' => $search,
        ]);
    }

    public function store(
        CompanyProductRequest $request,
        int $companyId,
        CompanyAdministrationService $service,
    ): RedirectResponse {
        $company = $this->companyForManagement($request, $companyId, $service);
        abort_unless($company->status->value === 'active', 403);

        $data = $request->validated();
        $actions = $data['actions'] ?? [];
        unset($data['actions']);

        DB::transaction(function () use ($company, $data, $actions): void {
            $companyProduct = $company->companyProducts()->create($data);
            $companyProduct->catalogActions()->sync($actions);
        });

        return back()->with('success', 'El producto personalizado fue creado.');
    }

    public function update(
        CompanyProductRequest $request,
        int $companyId,
        int $companyProductId,
        CompanyAdministrationService $service,
    ): RedirectResponse {
        $company = $this->companyForManagement($request, $companyId, $service);
        abort_unless($company->status->value === 'active', 403);
        $companyProduct = $company->companyProducts()->findOrFail($companyProductId);
        $data = $request->validated();
        $actions = $data['actions'] ?? [];
        unset($data['actions']);

        $removedActions = $companyProduct->catalogActions()
            ->pluck('catalog_actions.id')
            ->diff($actions);

        if ($removedActions->isNotEmpty()
            && DB::table('company_contact_product_actions')
                ->where('company_product_id', $companyProduct->getKey())
                ->whereIn('catalog_action_id', $removedActions)
                ->exists()) {
            return back()->with('error', 'Primero quita las acciones de los usuarios que las tienen asignadas.');
        }

        DB::transaction(function () use ($companyProduct, $data, $actions): void {
            $companyProduct->update($data);
            $companyProduct->catalogActions()->sync($actions);
        });

        return back()->with('success', 'El producto personalizado fue actualizado.');
    }

    public function destroy(
        Request $request,
        int $companyId,
        int $companyProductId,
        CompanyAdministrationService $service,
    ): RedirectResponse {
        $company = $this->companyForManagement($request, $companyId, $service);
        $companyProduct = $company->companyProducts()->findOrFail($companyProductId);

        if ($companyProduct->functionalUsers()->exists()) {
            return back()->with('error', 'No se puede eliminar un producto que está asociado a usuarios del cliente.');
        }

        DB::transaction(function () use ($companyProduct): void {
            $companyProduct->catalogActions()->detach();
            $companyProduct->delete();
        });

        return back()->with('success', 'El producto personalizado fue eliminado.');
    }

    private function companyForManagement(
        Request $request,
        int $companyId,
        CompanyAdministrationService $service,
    ): Company {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $company = $service->company($actor, $companyId);
        abort_unless($service->canManageCompany($actor, $company), 403);

        return $company;
    }
}
