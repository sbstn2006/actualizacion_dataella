<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->can(SystemPermissionCode::CompanyUsersManage->value)
            && $user->can(SystemPermissionCode::UserModuleAssignmentsManage->value);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $companyId = (int) $this->route('companyId');

        return [
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('company_roles', 'name')->where('company_id', $companyId),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'product_ids' => ['present', 'array'],
            'product_ids.*' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')],
            'module_action_ids' => ['present', 'array'],
            'module_action_ids.*' => ['required', 'integer', 'distinct', Rule::exists('module_actions', 'id')],
        ];
    }
}
