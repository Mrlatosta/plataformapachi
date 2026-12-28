<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Insumo extends Model
{
    protected $fillable = ['nombre', 'unidad', 'stock_minimo', 'costo_unitario', 'cadena_frio', 'activo', 'notas'];

    protected $casts = [
        'stock_minimo' => 'float',
        'costo_unitario' => 'float',
        'cadena_frio' => 'boolean',
        'activo' => 'boolean',
    ];

    public function movimientos()
    {
        return $this->hasMany(InsumoMovimiento::class);
    }
}
