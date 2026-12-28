<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InsumoMovimiento extends Model
{
    public const ENTRADA = 'entrada';
    public const SALIDA = 'salida';
    public const AJUSTE = 'ajuste';

    protected $fillable = ['insumo_id', 'tipo', 'cantidad', 'lote', 'caducidad', 'motivo', 'user_id'];

    protected $casts = [
        'cantidad' => 'float',
        'caducidad' => 'date:Y-m-d',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
