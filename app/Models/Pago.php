<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Abono a una orden. No se borra: se anula, para saber quien lo hizo. */
class Pago extends Model
{
    protected $fillable = ['reporte_id', 'monto', 'pagado_at', 'registrado_por', 'anulado_at', 'anulado_por'];

    protected $casts = [
        'monto' => 'decimal:2',
        'pagado_at' => 'datetime',
        'anulado_at' => 'datetime',
    ];

    public function registradoPor()
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
