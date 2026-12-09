<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogoGrupo extends Model
{
    protected $table = 'grupo';

    public const CREATED_AT = 'fechaIns';
    public const UPDATED_AT = 'fechaUpd';

    protected $fillable = [
        'grupoES',
        'grupoPT',
        'grupoEN',
        'observacion',
        'idUsuario',
        'precio',
        'clasificacion',
        'idCategoria',
        'idTipo',
        'rango',
        'clasificacion_name_original',
        'nombre_label',
        'unidad_medida',
    ];

    protected function casts(): array
    {
        return [
            'idUsuario' => 'integer',
            'precio' => 'float',
            'idCategoria' => 'integer',
            'idTipo' => 'integer',
        ];
    }
}