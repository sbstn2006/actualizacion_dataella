<?php

namespace App\Http\Requests;

use App\Enums\IdentityType;
use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->identity_type === IdentityType::DataellaEmployee
            && $user->can(SystemPermissionCode::ClientsManage->value)
            && $user->can(SystemPermissionCode::ClientsManageGlobal->value);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('companies', 'name')],
            'reason' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
