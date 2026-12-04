<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use App\Models\CompanyProduct;
use App\Models\User;
use App\Services\Rbac\UserAccessAssignmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CompanyContactRequest extends FormRequest
{
    public function authorize(UserAccessAssignmentService $service): bool
    {
        $user = $this->user();

        if (! $user instanceof User
            || ! $user->can(SystemPermissionCode::CompanyUsersManage->value)
            || ! $user->can(SystemPermissionCode::UserModuleAssignmentsManage->value)) {
            return false;
        }

        return $service->companyAccess($user, (int) $this->route('companyId'))['canManage'];
    }

    public function rules(): array
    {
        $companyId = (int) $this->route('companyId');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'products' => ['nullable', 'array', 'max:100'],
            'products.*' => ['array:id,actions'],
            'products.*.id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('company_products', 'id')->where('company_id', $companyId),
            ],
            'products.*.actions' => ['nullable', 'array', 'max:100'],
            'products.*.actions.*' => [
                'integer',
                'distinct',
                Rule::exists('catalog_actions', 'id'),
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $assignments = $this->input('products', []);

                if (! is_array($assignments) || $validator->errors()->has('products')) {
                    return;
                }

                $productIds = collect($assignments)
                    ->filter(fn (mixed $assignment): bool => is_array($assignment) && isset($assignment['id']))
                    ->pluck('id')
                    ->filter(fn (mixed $id): bool => is_numeric($id))
                    ->map(fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values();

                if ($productIds->isEmpty()) {
                    return;
                }

                $products = CompanyProduct::query()
                    ->where('company_id', (int) $this->route('companyId'))
                    ->whereKey($productIds)
                    ->with('catalogActions:id')
                    ->get()
                    ->keyBy(fn (CompanyProduct $product): int => (int) $product->getKey());

                foreach ($assignments as $index => $assignment) {
                    if (! is_array($assignment) || ! isset($assignment['id']) || ! is_array($assignment['actions'] ?? [])) {
                        continue;
                    }

                    $product = $products->get((int) $assignment['id']);

                    if ($product === null) {
                        continue;
                    }

                    $availableActionIds = $product->catalogActions
                        ->map(fn ($action): int => (int) $action->getKey())
                        ->all();

                    foreach ($assignment['actions'] ?? [] as $actionIndex => $actionId) {
                        if (! is_numeric($actionId) || ! in_array((int) $actionId, $availableActionIds, true)) {
                            $validator->errors()->add(
                                "products.{$index}.actions.{$actionIndex}",
                                'La acción seleccionada no está asociada con este producto del cliente.',
                            );
                        }
                    }
                }
            },
        ];
    }
}
