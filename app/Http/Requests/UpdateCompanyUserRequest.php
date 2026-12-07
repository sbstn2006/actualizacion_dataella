<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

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
        $userId = (int) $this->route('userId');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email_normalized')
                    ->where('email_scope', $companyId)
                    ->ignore($userId, 'id'),
            ],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
            'company_role_id' => [
                'required',
                'integer',
                Rule::exists('company_roles', 'id')
                    ->where('company_id', $companyId)
                    ->where('status', 'active'),
            ],
            'idEstado' => ['required', 'integer', Rule::in([User::ACTIVE_STATE_ID, User::INACTIVE_STATE_ID])],
        ];
    }
}
