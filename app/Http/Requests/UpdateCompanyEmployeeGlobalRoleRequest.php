<?php

namespace App\Http\Requests;

use App\Enums\RoleCode;
use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyEmployeeGlobalRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->can(SystemPermissionCode::DataellaUsersRolesAssign->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')
                    ->where('status', 'active')
                    ->whereIn('code', [
                        RoleCode::CompanyAdministrator->value,
                        RoleCode::OperationalUser->value,
                    ]),
            ],
        ];
    }
}
