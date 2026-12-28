<?php

namespace App\Services;

use App\Models\ReporteEstudio;
use Illuminate\Database\Eloquent\Builder;

/** Pacientes que ya deben (o estan por) repetir un estudio. */
class Repeticiones
{
    public const DIAS_PROXIMOS = 30;

    /**
     * Estudios con fecha de repeticion que siguen pendientes: si el paciente ya
     * volvio a hacerse el mismo estudio, el recordatorio se cumple solo.
     */
    public static function pendientes(): Builder
    {
        return ReporteEstudio::query()
            ->whereNotNull('repetir_el')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('reporte_estudio as otro')
                ->join('reportes as r2', 'r2.id', '=', 'otro.reporte_id')
                ->join('reportes as r1', 'r1.id', '=', 'reporte_estudio.reporte_id')
                ->whereColumn('otro.estudio_id', 'reporte_estudio.estudio_id')
                ->whereColumn('r2.paciente_id', 'r1.paciente_id')
                ->whereColumn('r2.toma_muestra', '>', 'r1.toma_muestra'));
    }

    public static function hoy(): \Carbon\Carbon
    {
        return now(config('app.local_timezone'))->startOfDay();
    }

    /** Vencidos sin contactar: el numero del aviso de la campana. */
    public static function porContactar(): int
    {
        return self::pendientes()
            ->whereNull('repetir_contactado_at')
            ->whereDate('repetir_el', '<=', self::hoy()->toDateString())
            ->count();
    }
}
