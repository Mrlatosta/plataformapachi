<?php

namespace App\Services;

use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Reporte;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas de pacientes directos: tickets que quedaron a deber, abonos y saldo.
 * Los de maquila no entran: esos los paga su laboratorio.
 */
class CuentaPaciente
{
    private const DIAS_LIQUIDADOS = 30;

    /** Ordenes marcadas "Queda a deber" (pagadas o no). */
    public static function aDeber(): Builder
    {
        return Reporte::where('queda_a_deber', true)->whereNull('laboratorio_id')->whereNotNull('paciente_id');
    }

    /** Pacientes con saldo, primero los que deben desde hace mas tiempo. */
    public static function conSaldo(): Collection
    {
        return self::aDeber()
            ->with(['estudios:id,reporte_id,precio', 'pagos', 'paciente:id,nombre,telefono'])
            ->orderBy('toma_muestra')
            ->get()
            ->filter(fn (Reporte $r) => $r->saldo > 0)
            ->groupBy('paciente_id')
            ->map(fn (Collection $ordenes) => [
                'paciente_id' => $ordenes[0]->paciente_id,
                'nombre' => $ordenes[0]->paciente->nombre,
                'telefono' => $ordenes[0]->paciente->telefono,
                'tickets' => $ordenes->count(),
                'desde' => $ordenes[0]->toma_muestra,
                'saldo' => round($ordenes->sum('saldo'), 2),
            ])
            ->values();
    }

    public static function saldo(int $pacienteId): float
    {
        return round(self::aDeber()->where('paciente_id', $pacienteId)->with(['estudios:id,reporte_id,precio', 'pagos'])->get()->sum('saldo'), 2);
    }

    /** Todos los tickets del paciente, separados en pendientes, liquidados y sin adeudo. */
    public static function estado(Paciente $paciente): array
    {
        $ordenes = $paciente->reportes()
            ->whereNull('laboratorio_id')
            ->with(['estudios.estudio:id,nombre', 'pagos' => fn ($q) => $q->orderBy('pagado_at')->orderBy('id'), 'pagos.registradoPor:id,name'])
            ->orderBy('toma_muestra')
            ->orderBy('id')
            ->get();

        [$aDeber, $sinAdeudo] = $ordenes->partition(fn (Reporte $r) => $r->queda_a_deber);
        [$pendientes, $liquidados] = $aDeber->partition(fn (Reporte $r) => $r->saldo > 0);
        $limite = now()->subDays(self::DIAS_LIQUIDADOS);
        $filas = fn (Collection $c) => $c->values()->map(fn (Reporte $r) => self::orden($r));

        return [
            'pendientes' => $filas($pendientes),
            'liquidados' => $filas($liquidados->reverse()),
            // Para el PDF: sirve de comprobante de lo que acaba de pagar
            'liquidados_recientes' => $filas($liquidados->filter(fn (Reporte $r) => $r->pagos->max('pagado_at')?->gte($limite))),
            'sin_adeudo' => $filas($sinAdeudo->reverse()),
            'total' => round($pendientes->sum('total'), 2),
            'abonado' => round($pendientes->sum('abonado'), 2),
            'saldo' => round($pendientes->sum('saldo'), 2),
        ];
    }

    private static function orden(Reporte $r): array
    {
        return [
            ...CuentaLaboratorio::orden($r),
            'abonos' => $r->pagos->values()->map(fn (Pago $p) => [
                'id' => $p->id,
                'monto' => (float) $p->monto,
                'fecha' => $p->pagado_at->copy()->setTimezone(config('app.local_timezone'))->format('Y-m-d'),
                'registro' => $p->registradoPor?->name,
            ]),
        ];
    }

    /**
     * Registra un abono a un ticket o, sin ticket, al saldo total: se cubren primero
     * los tickets mas antiguos.
     */
    public static function abonar(Paciente $paciente, float $monto, ?int $reporteId, User $usuario): void
    {
        DB::transaction(function () use ($paciente, $monto, $reporteId, $usuario) {
            // El candado evita que dos cobros a la vez paguen de mas
            $ordenes = self::aDeber()
                ->where('paciente_id', $paciente->id)
                ->when($reporteId, fn ($q) => $q->whereKey($reporteId))
                ->orderBy('toma_muestra')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->load(['estudios', 'pagos']);

            $resta = (int) round($monto * 100); // en centavos, para no arrastrar decimales
            $saldo = (int) round($ordenes->sum('saldo') * 100);
            if ($resta > $saldo) {
                throw ValidationException::withMessages([
                    'monto' => $saldo > 0
                        ? 'El abono es mayor que lo que debe ($'.number_format($saldo / 100, 2).').'
                        : 'No hay saldo pendiente que abonar.',
                ]);
            }

            foreach ($ordenes as $orden) {
                $parte = min($resta, (int) round($orden->saldo * 100));
                if ($parte <= 0) {
                    continue;
                }
                self::registrar($orden, $parte / 100, $usuario);
                $resta -= $parte;
            }
        });
    }

    /** Al capturar: la orden queda a deber, con lo que el paciente deja a cuenta. */
    public static function abrir(Reporte $reporte, float $anticipo, User $usuario): void
    {
        $reporte->update(['queda_a_deber' => true]);
        $reporte->load(['estudios', 'pagos']);

        if (round($anticipo, 2) > $reporte->total) {
            throw ValidationException::withMessages([
                'abono_inicial' => 'Lo que deja a cuenta es mayor que el total de la orden ($'.number_format($reporte->total, 2).').',
            ]);
        }
        if ($anticipo > 0) {
            self::registrar($reporte, $anticipo, $usuario);
        }
    }

    private static function registrar(Reporte $reporte, float $monto, User $usuario): void
    {
        Pago::create([
            'reporte_id' => $reporte->id,
            'monto' => $monto,
            'pagado_at' => now(),
            'registrado_por' => $usuario->id,
        ]);
    }
}
