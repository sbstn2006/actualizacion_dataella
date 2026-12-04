<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePresupuestoRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Ajusta aquí según tu sistema de permisos/roles (ej. Gate o permission)
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'idEmpresa' => ['required', 'integer'],
            'vigencia' => ['nullable', 'date'],
            'formaPago' => ['nullable', 'string', 'max:50'],
            'cantidadCuotas' => ['nullable', 'integer', 'min:0'],
            'descuento' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'representante' => ['nullable', 'string', 'max:255'],
            'correo' => ['nullable', 'email', 'max:255'],
            'observacion' => ['nullable', 'string', 'max:2000'],
            'idEstado' => ['nullable', 'integer'],
            'idPresupuestoPrincipal' => ['nullable', 'integer'],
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