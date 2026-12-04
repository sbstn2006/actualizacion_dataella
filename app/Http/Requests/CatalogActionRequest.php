<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class CatalogActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->can(SystemPermissionCode::CatalogManage->value);
    }

    public function rules(): array
    {
        return [
            'name_es' => ['required', 'string', 'max:15'],
            'name_en' => ['required', 'string', 'max:15'],
            'name_pt' => ['required', 'string', 'max:15'],
            'observation' => ['nullable', 'string', 'max:250'],
        ];
    }
}
