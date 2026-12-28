<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Gasto aproximado de un insumo por cada estudio realizado. */
class EstudioInsumo extends Model
{
    protected $fillable = ['estudio_id', 'insumo_id', 'cantidad'];

    protected $casts = ['cantidad' => 'float'];
}
