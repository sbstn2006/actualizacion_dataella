<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenCompra extends Model
{
    protected $table = 'orden_de_compra';

    public const CREATED_AT = 'fechaIns';
    public const UPDATED_AT = 'fechaUpd';

    protected $fillable = [
        'idCliente',
        'observacion',
        'idEstado',
        'idPresupuesto',
        'referencia',
        'idUsuario',
        'estadoFacturacion',
        'numeroFacturacion',
    ];

    protected function casts(): array
    {
        return [
            'idCliente' => 'integer',
            'idEstado' => 'integer',
            'idPresupuesto' => 'integer',
            'idUsuario' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'idCliente', 'id');
    }

    public function presupuesto(): BelongsTo
    {
        return $this->belongsTo(Presupuesto::class, 'idPresupuesto', 'id');
    }
}