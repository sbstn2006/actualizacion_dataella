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
            'nit' => ['nullable', 'string', 'max:50', Rule::unique('companies', 'nit')],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'string', 'max:255'],
            'prefix' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'commercial_status' => ['nullable', 'string', Rule::in(['client', 'lead'])],
            'emails' => ['nullable', 'array'],
            'emails.*.email' => ['nullable', 'email:rfc,dns', 'max:255'],
            'emails.*.is_primary' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
