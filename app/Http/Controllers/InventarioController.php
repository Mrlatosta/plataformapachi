<?php

namespace App\Http\Controllers;

use App\Models\Estudio;
use App\Models\EstudioInsumo;
use App\Models\Insumo;
use App\Models\InsumoMovimiento;
use App\Models\ReporteEstudio;
use App\Services\Repeticiones;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Inventario minimo: insumos, movimientos, alertas y gasto aproximado por estudio. */
class InventarioController extends Controller
{
    private const DIAS_CADUCIDAD = 30;

    public function page(Request $request)
    {
        $insumos = Insumo::with(['movimientos' => fn ($q) => $q->orderBy('id')])->orderBy('nombre')->get();
        [$desde, $hasta] = $this->periodo($request);

        return Inertia::render('Inventario/Index', [
            'insumos' => $insumos->map(fn (Insumo $i) => $this->resumen($i)),
            'movimientos' => fn () => InsumoMovimiento::with(['usuario:id,name'])->latest('id')->limit(100)->get()
                ->map(fn (InsumoMovimiento $m) => [
                    ...$m->only(['id', 'insumo_id', 'tipo', 'cantidad', 'lote', 'motivo']),
                    'insumo' => $insumos->firstWhere('id', $m->insumo_id)?->nombre,
                    'unidad' => $insumos->firstWhere('id', $m->insumo_id)?->unidad,
                    'caducidad' => $m->caducidad?->format('Y-m-d'),
                    'usuario' => $m->usuario?->name,
                    'fecha' => $m->created_at,
                ]),
            'estudios' => fn () => $this->gastoPorEstudio(),
            'estimado' => fn () => [
                'desde' => $desde->toDateString(),
                'hasta' => $hasta->toDateString(),
                'filas' => $this->estimado($insumos, $desde, $hasta),
            ],
        ]);
    }

    /** Por defecto, el mes en curso. */
    private function periodo(Request $request): array
    {
        $datos = $request->validate([
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d|after_or_equal:desde',
        ], ['hasta.after_or_equal' => 'La fecha final debe ser posterior a la inicial.']);
        $tz = config('app.local_timezone');

        return [
            isset($datos['desde']) ? Carbon::parse($datos['desde'], $tz) : Repeticiones::hoy()->startOfMonth(),
            isset($datos['hasta']) ? Carbon::parse($datos['hasta'], $tz) : Repeticiones::hoy(),
        ];
    }

    private function resumen(Insumo $insumo): array
    {
        $existencia = round($insumo->movimientos->sum('cantidad'), 3);
        $caducidad = $this->proximaCaducidad($insumo->movimientos, $existencia);
        $dias = $caducidad ? (int) round(Repeticiones::hoy()->diffInDays(Carbon::parse($caducidad['caducidad'], config('app.local_timezone')), false)) : null;

        return [
            ...$insumo->only(['id', 'nombre', 'unidad', 'stock_minimo', 'costo_unitario', 'cadena_frio', 'activo', 'notas']),
            'existencia' => $existencia,
            'bajo_minimo' => $insumo->activo && $existencia <= $insumo->stock_minimo && ($insumo->stock_minimo > 0 || $existencia <= 0),
            'caducidad' => $caducidad['caducidad'] ?? null,
            'lote' => $caducidad['lote'] ?? null,
            'dias_caducidad' => $dias,
            'por_caducar' => $dias !== null && $dias <= self::DIAS_CADUCIDAD,
        ];
    }

    /**
     * Lote que caduca primero de lo que queda. Se supone que siempre se gasta antes
     * lo que caduca antes, asi que lo que hay en existencia es lo que caduca al final.
     */
    private function proximaCaducidad(Collection $movimientos, float $existencia): ?array
    {
        $entradas = $movimientos->where('cantidad', '>', 0)
            ->sortByDesc(fn ($m) => $m->caducidad?->format('Y-m-d') ?? '9999-12-31');
        $resta = $existencia;
        $primera = null;

        foreach ($entradas as $entrada) {
            if ($resta <= 0.0005) {
                break;
            }
            $resta -= $entrada->cantidad;
            if ($entrada->caducidad) {
                $primera = ['caducidad' => $entrada->caducidad->format('Y-m-d'), 'lote' => $entrada->lote];
            }
        }

        return $primera;
    }

    private function gastoPorEstudio(): Collection
    {
        $gastos = EstudioInsumo::get()->groupBy('estudio_id');

        return Estudio::orderBy('nombre')->get(['id', 'nombre'])->map(fn (Estudio $e) => [
            'id' => $e->id,
            'nombre' => $e->nombre,
            'insumos' => ($gastos[$e->id] ?? collect())->map->only(['insumo_id', 'cantidad'])->values(),
        ]);
    }

    /**
     * Lo que debio gastarse segun los estudios realizados contra las salidas
     * registradas: una diferencia grande apunta a merma o a salidas sin registrar.
     */
    private function estimado(Collection $insumos, Carbon $desde, Carbon $hasta): Collection
    {
        // toma_muestra se guarda en hora local; created_at, en la de la aplicacion
        $estimado = ReporteEstudio::query()
            ->join('reportes', 'reportes.id', '=', 'reporte_estudio.reporte_id')
            ->join('estudio_insumos', 'estudio_insumos.estudio_id', '=', 'reporte_estudio.estudio_id')
            ->where('reporte_estudio.estado', '!=', ReporteEstudio::PENDIENTE)
            ->where('reportes.toma_muestra', '>=', $desde->toDateString())
            ->where('reportes.toma_muestra', '<', $hasta->copy()->addDay()->toDateString())
            ->groupBy('estudio_insumos.insumo_id')
            ->selectRaw('estudio_insumos.insumo_id, count(*) as pruebas, sum(estudio_insumos.cantidad) as total')
            ->get()->keyBy('insumo_id');

        $inicio = $desde->copy()->setTimezone(config('app.timezone'));
        $fin = $hasta->copy()->addDay()->setTimezone(config('app.timezone'));

        return $insumos->map(function (Insumo $i) use ($estimado, $inicio, $fin) {
            $salidas = -1 * $i->movimientos
                ->filter(fn ($m) => $m->cantidad < 0 && $m->created_at->gte($inicio) && $m->created_at->lt($fin))
                ->sum('cantidad');
            $esperado = (float) ($estimado[$i->id]->total ?? 0);

            return [
                'id' => $i->id,
                'nombre' => $i->nombre,
                'unidad' => $i->unidad,
                'pruebas' => (int) ($estimado[$i->id]->pruebas ?? 0),
                'estimado' => round($esperado, 3),
                'salidas' => round($salidas, 3),
                'diferencia' => round($salidas - $esperado, 3),
                'costo_estimado' => round($esperado * $i->costo_unitario, 2),
            ];
        })->filter(fn ($f) => $f['estimado'] > 0 || $f['salidas'] > 0)->values();
    }

    private function validarInsumo(Request $request): array
    {
        return $request->validate([
            'nombre' => 'required|string|max:255',
            'unidad' => 'required|string|max:30',
            'stock_minimo' => 'required|numeric|min:0|max:99999999',
            'costo_unitario' => 'required|numeric|min:0|max:9999999',
            'cadena_frio' => 'boolean',
            'activo' => 'boolean',
            'notas' => 'nullable|string|max:500',
        ], [
            'nombre.required' => 'Escribe el nombre del insumo',
            'unidad.required' => 'Indica la unidad (pieza, ml, prueba...)',
        ]);
    }

    public function store(Request $request)
    {
        Insumo::create($this->validarInsumo($request));

        return back();
    }

    public function update(Request $request, int $id)
    {
        Insumo::findOrFail($id)->update($this->validarInsumo($request));

        return back();
    }

    /**
     * Entrada y salida mueven la cantidad indicada; en un ajuste se captura lo que
     * hay fisicamente y se registra la diferencia.
     */
    public function movimiento(Request $request, int $id)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in([InsumoMovimiento::ENTRADA, InsumoMovimiento::SALIDA, InsumoMovimiento::AJUSTE])],
            'cantidad' => ['required', 'numeric', 'max:99999999', $request->input('tipo') === InsumoMovimiento::AJUSTE ? 'min:0' : 'min:0.001'],
            'lote' => 'nullable|string|max:60',
            'caducidad' => 'nullable|date',
            'motivo' => 'nullable|string|max:255',
        ], [
            'cantidad.required' => 'Escribe la cantidad',
            'cantidad.min' => 'La cantidad debe ser mayor a 0',
        ]);

        DB::transaction(function () use ($id, $datos, $request) {
            // Con candado para que dos salidas a la vez no dejen la existencia en negativo
            $insumo = Insumo::lockForUpdate()->findOrFail($id);
            $existencia = round((float) $insumo->movimientos()->sum('cantidad'), 3);
            $cantidad = round((float) $datos['cantidad'], 3);

            if ($datos['tipo'] === InsumoMovimiento::SALIDA && $cantidad > $existencia) {
                throw ValidationException::withMessages([
                    'cantidad' => "Solo hay {$existencia} {$insumo->unidad} en existencia. Si el conteo real es otro, registra un ajuste.",
                ]);
            }

            $firmada = match ($datos['tipo']) {
                InsumoMovimiento::ENTRADA => $cantidad,
                InsumoMovimiento::SALIDA => -$cantidad,
                default => round($cantidad - $existencia, 3),
            };
            if ($firmada == 0) {
                throw ValidationException::withMessages(['cantidad' => 'El conteo coincide con la existencia; no hay nada que ajustar.']);
            }

            $esEntrada = $datos['tipo'] === InsumoMovimiento::ENTRADA;
            $insumo->movimientos()->create([
                'tipo' => $datos['tipo'],
                'cantidad' => $firmada,
                'lote' => $esEntrada ? ($datos['lote'] ?? null) : null,
                'caducidad' => $esEntrada ? ($datos['caducidad'] ?? null) : null,
                'motivo' => $datos['motivo'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        });

        return back();
    }

    /** Que insumos gasta un estudio y cuanto, aproximadamente. */
    public function gasto(Request $request, int $estudioId)
    {
        $estudio = Estudio::findOrFail($estudioId);
        $datos = $request->validate([
            'insumos' => 'present|array|max:50',
            'insumos.*.insumo_id' => 'required|integer|distinct|exists:insumos,id',
            'insumos.*.cantidad' => 'required|numeric|min:0.001|max:999999',
        ], [
            'insumos.*.insumo_id.required' => 'Elige el insumo de cada renglón',
            'insumos.*.insumo_id.distinct' => 'Hay un insumo repetido',
            'insumos.*.cantidad.*' => 'Cada cantidad debe ser mayor a 0',
        ]);

        DB::transaction(function () use ($estudio, $datos) {
            EstudioInsumo::where('estudio_id', $estudio->id)->delete();
            foreach ($datos['insumos'] as $fila) {
                EstudioInsumo::create(['estudio_id' => $estudio->id, 'insumo_id' => $fila['insumo_id'], 'cantidad' => $fila['cantidad']]);
            }
        });

        return back();
    }
}
