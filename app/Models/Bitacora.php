<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bitacora de auditoria. La llenan los triggers de la base; aqui solo se lee. */
class Bitacora extends Model
{
    protected $table = 'bitacora';

    public $timestamps = false;

    protected $casts = ['fecha' => 'datetime', 'antes' => 'array', 'despues' => 'array'];
}
