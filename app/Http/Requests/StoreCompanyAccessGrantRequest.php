<?php

namespace App\Http\Requests;

use App\Enums\CompanyAccessScope;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyAccessGrantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'scope_type' => ['required', Rule::enum(CompanyAccessScope::class)],
            'starts_at' => ['required', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'reason' => ['required', 'string', 'max:5000'],
        ];
    }
}
