<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LaboratorioPrecio extends Model
{
    protected $table = 'laboratorio_precios';

    protected $fillable = ['laboratorio_id', 'estudio_id', 'precio'];

    protected $casts = ['precio' => 'decimal:2'];
}
