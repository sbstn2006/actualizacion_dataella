<?php

namespace App\Http\Requests;

use App\Enums\IdentityType;
use App\Enums\SystemPermissionCode;
use App\Models\Presupuesto;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePresupuestoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && $user->identity_type === IdentityType::DataellaEmployee
            && ($user->can(SystemPermissionCode::CommercialPortfolioManage->value)
                || $user->can(SystemPermissionCode::ClientsManage->value));
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'idEmpresa' => ['required', 'integer', Rule::exists('companies', 'id')],
            'vigencia' => ['nullable', 'date'],
            'formaPago' => ['nullable', 'string', 'max:50'],
            'cantidadCuotas' => ['nullable', 'integer', 'min:0'],
            'descuento' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'representante' => ['nullable', 'string', 'max:255'],
            'correo' => ['nullable', 'email', 'max:255'],
            'observacion' => ['nullable', 'string', 'max:2000'],
            'idEstado' => [
                'nullable',
                'integer',
                Rule::in([Presupuesto::ACTIVE_STATE_ID, Presupuesto::INACTIVE_STATE_ID]),
            ],
            'idPresupuestoPrincipal' => [
                'nullable',
                'integer',
                Rule::exists('presupuestos', 'id')
                    ->where('idEmpresa', $this->input('idEmpresa')),
            ],
            'crea_proyecto' => ['nullable', 'boolean'],
            'nombre_proyecto' => ['nullable', 'string', 'max:255'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.idGrupo' => ['required', 'integer'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0'],
            'items.*.valor_unitario' => ['required', 'numeric', 'min:0'],
            'items.*.porcentajeDescuento' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.descuento' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.creditos' => ['nullable', 'numeric', 'min:0'],
            'items.*.tipo_presupuesto' => ['nullable', 'string', 'max:20'],
            'items.*.cantidad_meses' => ['nullable', 'integer', 'min:0'],
            'items.*.observacion_edit' => ['nullable', 'string', 'max:500'],
        ];
    }
}
