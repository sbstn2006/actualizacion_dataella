<?php

namespace App\Http\Requests;

use App\Enums\SystemPermissionCode;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CatalogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->can(SystemPermissionCode::CatalogManage->value);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'grupoES' => ['required', 'string', 'max:60'],
            'grupoEN' => ['nullable', 'string', 'max:60'],
            'grupoPT' => ['nullable', 'string', 'max:60'],
            'clasificacion' => ['nullable', 'string', 'max:100'],
            'precio' => ['nullable', 'numeric', 'min:0'],
            'idCategoria' => ['nullable', 'integer', Rule::exists('categoria', 'id')],
            'idTipo' => ['nullable', 'integer', Rule::in([1, 2])],
            'rango' => ['nullable', 'string', 'max:100'],
            'unidad_medida' => ['nullable', 'string', 'max:100'],
            'observacion' => ['nullable', 'string', 'max:250'],
        ];
    }
}
