<?php

namespace App\Http\Controllers\Admin;

use App\Enums\IdentityType;
use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyContactRequest;
use App\Models\CatalogAction;
use App\Models\Company;
use App\Models\CompanyContact;
use App\Models\CompanyProduct;
use App\Models\User;
use App\Services\Rbac\UserAccessAssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CompanyContactController extends Controller
{
    private const int PAGE_SIZE = 15;

    public function index(
        Request $request,
        int $companyId,
        UserAccessAssignmentService $service,
    ): Response {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $company = $this->companyForManagement($request, $companyId, $service);
        $search = trim($filters['search'] ?? '');
        $contacts = $company->functionalUsers()
            ->with(['companyProducts.product', 'catalogActions'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PAGE_SIZE)
            ->withQueryString()
            ->through(static function (CompanyContact $contact): array {
                $actionsByProductId = $contact->catalogActions
                    ->groupBy(fn (CatalogAction $action): int => (int) $action->pivot->company_product_id);

                return [
                    'id' => (int) $contact->getKey(),
                    'name' => $contact->name,
                    'email' => $contact->email,
                    'phone' => $contact->phone,
                    'status' => $contact->status->value,
                    'products' => $contact->companyProducts
                        ->map(fn (CompanyProduct $companyProduct): array => [
                            'id' => (int) $companyProduct->getKey(),
                            'name' => $companyProduct->custom_name ?: $companyProduct->product->name,
                            'status' => $companyProduct->status->value,
                            'actions' => $actionsByProductId
                                ->get((int) $companyProduct->getKey(), collect())
                                ->map(fn (CatalogAction $action): array => [
                                    'id' => (int) $action->getKey(),
                                    'name' => $action->name_es,
                                ])
                                ->values()
                                ->all(),
                        ])
                        ->all(),
                ];
            });

        return Inertia::render('Admin/CompanyContacts/Index', [
            'company' => [
                'id' => (int) $company->getKey(),
                'name' => $company->name,
            ],
            'backUrl' => $request->user()?->identity_type === IdentityType::CompanyEmployee
                ? route('admin.companies.user-access.index', $companyId)
                : route('admin.companies.show', $companyId),
            'contacts' => $contacts,
            'products' => $company->companyProducts()
                ->with(['product', 'catalogActions'])
                ->orderBy('id')
                ->get()
                ->map(fn (CompanyProduct $companyProduct): array => [
                    'id' => (int) $companyProduct->getKey(),
                    'name' => $companyProduct->custom_name ?: $companyProduct->product->name,
                    'productName' => $companyProduct->product->name,
                    'productCode' => $companyProduct->product->code,
                    'status' => $companyProduct->status->value,
                    'actions' => $companyProduct->catalogActions
                        ->map(fn (CatalogAction $action): array => [
                            'id' => (int) $action->getKey(),
                            'name' => $action->name_es,
                        ])
                        ->all(),
                ])
                ->all(),
            'search' => $search,
        ]);
    }

    public function store(
        CompanyContactRequest $request,
        int $companyId,
        UserAccessAssignmentService $service,
    ): RedirectResponse {
        $company = $this->companyForManagement($request, $companyId, $service, write: true);
        $data = $request->validated();
        $assignments = $data['products'] ?? [];
        unset($data['products']);

        DB::transaction(function () use ($company, $data, $assignments): void {
            $contact = $company->functionalUsers()->create($data);
            $this->syncAssignments($contact, $company, $assignments);
        });

        return back()->with('success', 'El usuario del cliente fue creado.');
    }

    public function update(
        CompanyContactRequest $request,
        int $companyId,
        int $contactId,
        UserAccessAssignmentService $service,
    ): RedirectResponse {
        $company = $this->companyForManagement($request, $companyId, $service, write: true);
        $contact = $company->functionalUsers()->findOrFail($contactId);
        $data = $request->validated();
        $assignments = $data['products'] ?? [];
        unset($data['products']);

        DB::transaction(function () use ($contact, $company, $data, $assignments): void {
            $contact->update($data);
            $this->syncAssignments($contact, $company, $assignments);
        });

        return back()->with('success', 'El usuario del cliente fue actualizado.');
    }

    public function destroy(
        Request $request,
        int $companyId,
        int $contactId,
        UserAccessAssignmentService $service,
    ): RedirectResponse {
        $company = $this->companyForManagement($request, $companyId, $service, write: true);
        $contact = $company->functionalUsers()->findOrFail($contactId);

        DB::transaction(function () use ($contact): void {
            $contact->catalogActions()->detach();
            $contact->companyProducts()->detach();
            $contact->delete();
        });

        return back()->with('success', 'El usuario del cliente fue eliminado.');
    }

    /**
     * @param  array<int, array{id: int, actions?: list<int>}>  $assignments
     */
    private function syncAssignments(CompanyContact $contact, Company $company, array $assignments): void
    {
        $contact->catalogActions()->detach();
        $contact->companyProducts()->sync(
            collect($assignments)
                ->mapWithKeys(fn (array $assignment): array => [
                    (int) $assignment['id'] => ['company_id' => (int) $company->getKey()],
                ])
                ->all(),
        );

        foreach ($assignments as $assignment) {
            foreach ($assignment['actions'] ?? [] as $actionId) {
                $contact->catalogActions()->attach((int) $actionId, [
                    'company_id' => (int) $company->getKey(),
                    'company_product_id' => (int) $assignment['id'],
                ]);
            }
        }
    }

    private function companyForManagement(
        Request $request,
        int $companyId,
        UserAccessAssignmentService $service,
        bool $write = false,
    ): Company {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $access = $service->companyAccess($actor, $companyId);
        abort_unless($access['canManage'], 403);
        $company = $access['company'];

        if ($write && $company->status !== RecordStatus::Active) {
            throw ValidationException::withMessages([
                'company' => 'No se pueden modificar usuarios de una empresa inactiva.',
            ]);
        }

        return $company;
    }
}
