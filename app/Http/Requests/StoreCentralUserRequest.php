<?php

namespace App\Http\Requests;

use App\Enums\IdentityType;
use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCentralUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->can(SystemPermissionCode::DataellaUsersView->value)
            && $user->can(SystemPermissionCode::DataellaUsersRolesAssign->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $companyId = $this->input('company_id');
        $scope = is_numeric($companyId) ? (int) $companyId : 0;
        $identityType = $this->input('identity_type');
        $employeeIdentity = IdentityType::DataellaEmployee->value;
        $roleExists = Rule::exists('roles', 'id')->where('status', 'active');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email_normalized')->where('email_scope', $scope),
            ],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'identity_type' => ['required', Rule::in(array_column(IdentityType::cases(), 'value'))],
            'company_id' => [
                Rule::requiredIf(fn (): bool => $this->input('identity_type') !== $employeeIdentity),
                'nullable',
                'integer',
                'exists:companies,id',
                Rule::prohibitedIf(fn (): bool => $this->input('identity_type') === $employeeIdentity),
            ],
            'role_id' => [
                Rule::requiredIf(fn (): bool => $identityType === $employeeIdentity),
                'nullable',
                'integer',
                $roleExists,
                Rule::prohibitedIf(fn (): bool => $identityType !== $employeeIdentity),
            ],
            'company_role_id' => ['prohibited'],
        ];
    }
}
