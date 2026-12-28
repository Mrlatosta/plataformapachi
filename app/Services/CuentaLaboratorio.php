<?php

namespace App\Services;

use App\Models\Laboratorio;
use App\Models\Reporte;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Cuentas de maquila: ordenes, montos y saldo de un laboratorio cliente. */
class CuentaLaboratorio
{
    /** Resumen de todos los laboratorios: [laboratorio_id => ['ordenes' => n, 'saldo' => $]]. */
    public static function saldos(): Collection
    {
        return Reporte::with(['estudios:id,reporte_id,precio', 'pagos'])
            ->whereNotNull('laboratorio_id')
            ->get()
            ->groupBy('laboratorio_id')
            ->map(fn (Collection $ordenes) => [
                'ordenes' => $ordenes->count(),
                'saldo' => round($ordenes->sum('saldo'), 2),
            ]);
    }

    /** Estado de cuenta de un mes ("2026-12"), segun la fecha de toma de muestra. */
    public static function mes(Laboratorio $laboratorio, string $mes): array
    {
        $inicio = Carbon::createFromFormat('!Y-m', $mes);
        $fin = $inicio->copy()->addMonth();

        $ordenes = $laboratorio->reportes()
            ->with(['estudios.estudio:id,nombre', 'pagos'])
            ->where('toma_muestra', '<', $fin)
            ->orderBy('toma_muestra')
            ->orderBy('id')
            ->get();

        [$delMes, $anteriores] = $ordenes->partition(fn (Reporte $r) => Carbon::parse($r->toma_muestra)->gte($inicio));

        $saldoMes = round($delMes->sum('saldo'), 2);
        $saldoAnterior = round($anteriores->sum('saldo'), 2);

        return [
            'mes' => $mes,
            'mes_texto' => $inicio->locale('es')->translatedFormat('F Y'),
            'ordenes' => $delMes->values()->map(fn (Reporte $r) => self::orden($r)),
            // Ordenes de meses pasados que siguen sin pagarse
            'anteriores' => $anteriores->filter(fn (Reporte $r) => $r->saldo > 0)->values()->map(fn (Reporte $r) => self::orden($r)),
            'estudios' => $delMes->sum(fn (Reporte $r) => $r->estudios->count()),
            'total' => round($delMes->sum('total'), 2),
            'abonado' => round($delMes->sum('total') - $delMes->sum('saldo'), 2),
            'saldo_mes' => $saldoMes,
            'saldo_anterior' => $saldoAnterior,
            'saldo_total' => round($saldoMes + $saldoAnterior, 2),
        ];
    }

    public static function orden(Reporte $r): array
    {
        return [
            'id' => $r->id,
            'folio' => $r->folio,
            'paciente' => $r->nombre_cliente,
            'fecha' => $r->toma_muestra,
            'estudios' => $r->estudios->map(fn ($e) => ['nombre' => $e->estudio?->nombre, 'precio' => (float) $e->precio])->values(),
            'monto_descuento' => $r->monto_descuento,
            'iva' => $r->monto_iva,
            'total' => $r->total,
            'abonado' => $r->abonado,
            'saldo' => $r->saldo,
            'pagado' => $r->saldo <= 0,
            'pagado_at' => $r->pagos->max('pagado_at')?->copy()->setTimezone(config('app.local_timezone'))->format('Y-m-d'),
        ];
    }
}
