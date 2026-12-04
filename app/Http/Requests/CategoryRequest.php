<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class CategoryRequest extends FormRequest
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
            'name_es' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'name_pt' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'observation' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
