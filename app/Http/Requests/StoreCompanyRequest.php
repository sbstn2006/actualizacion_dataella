<?php

namespace App\Http\Requests;

use App\Enums\IdentityType;
use App\Enums\SystemPermissionCode;
use App\Models\User;
use App\Services\Auth\ColombianNit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'nit' => ['nullable', 'string', 'regex:/^\d{1,15}$/', Rule::unique('companies', 'nit')],
            'dv' => ['nullable', 'required_with:nit', 'string', 'regex:/^\d$/'],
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
            'reason' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->filled('nit')) {
                    if ($this->filled('dv') && ! $validator->errors()->has('dv')) {
                        $validator->errors()->add('dv', 'El DV requiere un NIT.');
                    }

                    return;
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if (! ColombianNit::isValid(
                    (string) $this->input('nit'),
                    (string) $this->input('dv')
                )) {
                    $validator->errors()->add(
                        'dv',
                        'El dígito de verificación no corresponde al NIT.'
                    );
                }
            },
        ];
    }
}
