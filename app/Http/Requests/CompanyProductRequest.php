<?php

namespace App\Http\Requests;

use App\Enums\IdentityType;
use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->identity_type === IdentityType::DataellaEmployee
            && $user->can(SystemPermissionCode::ClientsManage->value);
    }

    public function rules(): array
    {
        return [
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('status', 'active'),
            ],
            'custom_name' => ['nullable', 'string', 'max:255'],
            'configuration' => ['nullable', 'array', 'max:50'],
            'configuration.*.label' => ['required', 'string', 'max:100'],
            'configuration.*.value' => ['nullable', 'string', 'max:1000'],
            'actions' => ['nullable', 'array', 'max:100'],
            'actions.*' => ['integer', 'distinct', Rule::exists('catalog_actions', 'id')],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }
}
