<?php

namespace App\Http\Requests;

use App\Services\Auth\ColombianNit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'login_type' => ['required', 'string', 'in:company,internal'],
            'nit' => ['exclude_unless:login_type,company', 'required', 'string', 'regex:/^\d{1,15}$/'],
            'dv' => ['exclude_unless:login_type,company', 'required', 'string', 'regex:/^\d$/'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()
                    || $this->input('login_type') !== 'company') {
                    return;
                }

                if (! ColombianNit::isValid((string) $this->input('nit'), (string) $this->input('dv'))) {
                    $validator->errors()->add('dv', 'El dígito de verificación no corresponde al NIT.');
                }
            },
        ];
    }
}
