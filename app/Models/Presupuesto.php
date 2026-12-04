<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Presupuesto extends Model
{
    protected $table = 'presupuestos';

    public const int ACTIVE_STATE_ID = 1;

    public const int INACTIVE_STATE_ID = 2;

    public const CREATED_AT = 'fechaRegistro';

    public const UPDATED_AT = 'fechaActualizacion';

    protected $fillable = [
        'nombre',
        'vigencia',
        'formaPago',
        'cantidadCuotas',
        'descuento',
        'subtotal',
        'valorDescuento',
        'iva',
        'total',
        'representante',
        'observacion',
        'idEstado',
        'idEmpresa',
        'idPresupuestoPrincipal',
        'correo',
        'crea_proyecto',
        'nombre_proyecto',
    ];

    protected function casts(): array
    {
        return [
            'vigencia' => 'datetime',
            'cantidadCuotas' => 'integer',
            'descuento' => 'float',
            'subtotal' => 'float',
            'valorDescuento' => 'float',
            'iva' => 'float',
            'total' => 'float',
            'idEstado' => 'integer',
            'idEmpresa' => 'integer',
            'idPresupuestoPrincipal' => 'integer',
            'crea_proyecto' => 'integer',
        ];
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(PresupuestoGrupo::class, 'idPresupuesto', 'id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'idEmpresa', 'id');
    }
}
