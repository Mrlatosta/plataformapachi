<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\User;
use App\Services\RegistroBitacora;
use App\Support\TextoBitacora;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Consulta de la bitacora de auditoria (solo el administrador). Nadie puede editarla. */
class BitacoraController extends Controller
{
    private const DIAS = 30;
    /** Una jornada o una lista de precios cambia cientos de registros de golpe. */
    private const DETALLE = 60;

    private function filtros(Request $request): array
    {
        $f = $request->validate([
            'buscar' => 'nullable|string|max:100',
            'usuario' => 'nullable|integer',
            'accion' => 'nullable|in:'.implode(',', array_keys(TextoBitacora::ACCIONES)),
            'tabla' => 'nullable|in:'.implode(',', array_keys(TextoBitacora::TABLAS)),
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d',
        ]);

        // Al abrir la pantalla: lo reciente. Con cualquier filtro se respeta lo que pidan
        if (! $request->query()) {
            $f['desde'] = now(config('app.local_timezone'))->subDays(self::DIAS)->format('Y-m-d');
        }

        return $f + ['buscar' => '', 'usuario' => null, 'accion' => null, 'tabla' => null, 'desde' => null, 'hasta' => null];
    }

    private function consulta(array $f): Builder
    {
        $dia = fn (string $fecha) => Carbon::createFromFormat('!Y-m-d', $fecha, config('app.local_timezone'));

        return Bitacora::query()
            ->when($f['usuario'], fn ($q, $id) => $q->where('actor_tipo', 'usuario')->where('actor_id', $id))
            ->when($f['accion'], fn ($q, $v) => $q->where('accion', $v))
            ->when($f['tabla'], fn ($q, $v) => $q->where('tabla', $v))
            ->when($f['desde'], fn ($q, $v) => $q->where('fecha', '>=', $dia($v)->utc()))
            ->when($f['hasta'], fn ($q, $v) => $q->where('fecha', '<', $dia($v)->addDay()->utc()))
            ->when(trim((string) $f['buscar']) !== '', function ($q) use ($f) {
                $texto = '%'.addcslashes(trim($f['buscar']), '%_\\').'%';
                $q->where(fn ($q) => $q
                    ->where('etiqueta', 'ilike', $texto)
                    ->orWhere('descripcion', 'ilike', $texto)
                    ->orWhere('actor_nombre', 'ilike', $texto)
                    // Resultados, estudios y pagos de las ordenes que coinciden
                    ->orWhereIn('reporte_id', fn ($s) => $s->select('id')->from('reportes')
                        ->where('folio', 'ilike', $texto)->orWhere('nombre_cliente', 'ilike', $texto)));
            });
    }

    public function page(Request $request)
    {
        $f = $this->filtros($request);
        $texto = new TextoBitacora;

        // Un clic puede cambiar muchos registros: se muestran juntos
        $pagina = $this->consulta($f)
            ->toBase()
            ->selectRaw('peticion, max(id) as ultimo')
            ->groupBy('peticion')
            ->orderByDesc('ultimo')
            ->simplePaginate(25)
            ->appends(array_filter($f));
        $peticiones = $pagina->getCollection()->pluck('peticion');

        $conteos = $this->consulta($f)->toBase()->whereIn('peticion', $peticiones)->whereNotNull('tabla')
            ->selectRaw('peticion, accion, tabla, count(*) as cuantos, min(id) as primero')
            ->groupBy('peticion', 'accion', 'tabla')->orderBy('primero')->get()->groupBy('peticion');
        $filas = Bitacora::fromSub(
            $this->consulta($f)->whereIn('peticion', $peticiones)->selectRaw('*, row_number() over (partition by peticion order by id) as n'),
            'b',
        )->where('n', '<=', self::DETALLE)->orderBy('id')->get()->groupBy('peticion');

        $pagina->through(function ($grupo) use ($filas, $conteos, $texto) {
            $renglones = $filas[$grupo->peticion];
            $total = ($conteos[$grupo->peticion] ?? collect())->sum('cuantos');
            $cambios = $renglones->whereNotNull('tabla')->values();
            $primera = $renglones->first();
            $orden = $renglones->first(fn ($r) => $r->reporte_id && ($r->tabla === 'reportes' || $r->tabla === null)) ?? $renglones->firstWhere('reporte_id');

            return [
                'id' => $grupo->peticion,
                'fecha' => $primera->fecha->setTimezone(config('app.local_timezone'))->format('Y-m-d H:i:s'),
                'actor' => $primera->actor_nombre ?? TextoBitacora::ACTORES[$primera->actor_tipo],
                'actor_tipo' => TextoBitacora::ACTORES[$primera->actor_tipo],
                'ip' => $primera->ip,
                'resumen' => $renglones->whereNotNull('descripcion')->pluck('descripcion')
                    ->push(TextoBitacora::resumen($conteos[$grupo->peticion] ?? []))->filter()->join('. '),
                'reporte_id' => $orden?->reporte_id,
                'cambios' => $cambios->map(fn (Bitacora $b) => [
                    'id' => $b->id,
                    'accion' => $b->accion,
                    'titulo' => TextoBitacora::ACCIONES[$b->accion].' '.TextoBitacora::tabla($b->tabla),
                    'nombre' => $b->etiqueta ?? "#{$b->registro_id}",
                    'campos' => $texto->cambios($b),
                ]),
                'faltan' => $total - $cambios->count(),
            ];
        });

        // Folio de cada orden, aunque el cambio haya sido solo en un resultado
        $folios = \App\Models\Reporte::whereIn('id', $pagina->getCollection()->pluck('reporte_id')->filter())->get(['id', 'folio', 'nombre_cliente'])->keyBy('id');
        $pagina->through(fn ($g) => [...$g, 'orden' => ($r = $folios[$g['reporte_id']] ?? null) ? "{$r->folio} · {$r->nombre_cliente}" : null]);

        return Inertia::render('Bitacora/Index', [
            'movimientos' => $pagina,
            'filtros' => $f,
            'usuarios' => User::orderBy('name')->get(['id', 'name']),
            'acciones' => TextoBitacora::ACCIONES,
            'tablas' => collect(TextoBitacora::TABLAS)->map(fn ($t) => Str($t[1])->ucfirst())->sort(),
        ]);
    }

    /** Un renglon por campo cambiado, para entregarlo a quien audita. */
    public function exportar(Request $request)
    {
        $f = $this->filtros($request);
        RegistroBitacora::anotar('descarga', 'Descargó la bitácora');
        $consulta = $this->consulta($f)->where('id', '<=', (int) Bitacora::max('id'));

        return response()->streamDownload(function () use ($consulta) {
            $texto = new TextoBitacora;
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF"); // para que Excel lea los acentos
            // Un texto que empieza con = + - @ no debe ejecutarse como formula en Excel
            $seguro = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && ! is_numeric($v) ? "'".$v : $v;
            $fila = fn (array $v) => fputcsv($salida, array_map($seguro, $v), ',', '"', '');
            $fila(['Fecha', 'Quién', 'Tipo', 'IP', 'Acción', 'Dónde', 'Registro', 'Campo', 'Antes', 'Ahora']);

            foreach ($consulta->lazyByIdDesc(500) as $b) {
                $base = [
                    $b->fecha->setTimezone(config('app.local_timezone'))->format('Y-m-d H:i:s'),
                    $b->actor_nombre ?? '', TextoBitacora::ACTORES[$b->actor_tipo], $b->ip,
                    $b->descripcion ?? TextoBitacora::ACCIONES[$b->accion], TextoBitacora::tabla($b->tabla), $b->etiqueta ?? ($b->registro_id ? "#{$b->registro_id}" : ''),
                ];
                foreach ($texto->cambios($b) ?: [['campo' => '', 'antes' => '', 'ahora' => '']] as $c) {
                    $fila([...$base, $c['campo'], $c['antes'], $c['ahora']]);
                }
            }
            fclose($salida);
        }, 'Bitacora BIOLAB '.now(config('app.local_timezone'))->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
