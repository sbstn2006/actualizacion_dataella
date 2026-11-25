<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Enums\SystemPermissionCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInternalUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(SystemPermissionCode::DataellaUsersRolesAssign->value) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where('status', RecordStatus::Active->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role_id.exists' => 'El rol seleccionado no existe o está inactivo.',
        ];
    }

    public function roleId(): int
    {
        return $this->integer('role_id');
    }
}
