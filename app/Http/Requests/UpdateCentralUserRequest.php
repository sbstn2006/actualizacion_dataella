<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCentralUserRequest extends FormRequest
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
        $target = User::query()->find($this->route('userId'));
        $scope = $target?->company_id === null ? 0 : (int) $target->company_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email_normalized')
                    ->where('email_scope', $scope)
                    ->ignore((int) $this->route('userId'), 'id'),
            ],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
            'idEstado' => ['required', 'integer', Rule::in([User::ACTIVE_STATE_ID, User::INACTIVE_STATE_ID])],
        ];
    }
}
