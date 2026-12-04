<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->can(SystemPermissionCode::CatalogManage->value);
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $codeRule = Rule::unique('products', 'code');

        if ($product instanceof Product) {
            $codeRule->ignore($product->getKey());
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:100', $codeRule],
            'description' => ['nullable', 'string'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'classification' => ['required', 'string', 'max:100'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'type' => ['required', 'string', 'max:100'],
            'product_range' => ['required', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:50'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }
}
