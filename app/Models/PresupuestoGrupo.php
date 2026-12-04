<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresupuestoGrupo extends Model
{
    protected $table = 'presupuestos_grupos';

    public $timestamps = false;

    protected $fillable = [
        'creditos',
        'cantidad',
        'porcentajeDescuento',
        'valor_unitario',
        'valor_descuento',
        'valor_total',
        'idPresupuesto',
        'idGrupo',
        'tipo_presupuesto',
        'descuento',
        'cantidad_meses',
        'observacion_edit',
    ];

    protected function casts(): array
    {
        return [
            'creditos' => 'float',
            'cantidad' => 'float',
            'porcentajeDescuento' => 'float',
            'valor_unitario' => 'float',
            'valor_descuento' => 'float',
            'valor_total' => 'float',
            'idPresupuesto' => 'integer',
            'idGrupo' => 'integer',
            'descuento' => 'float',
            'cantidad_meses' => 'integer',
        ];
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class, 'idPresupuesto', 'id');
    }
}