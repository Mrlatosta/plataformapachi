<?php

namespace App\Services;

use App\Models\Reporte;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Le dice a la base quien esta trabajando (los triggers de la bitacora lo leen) y
 * anota lo que no es un cambio de datos: accesos y descargas de resultados.
 */
class RegistroBitacora
{
    public static function contexto(Request $request): array
    {
        $usuario = $request->user();
        [$tipo, $id, $nombre] = match (true) {
            // Un mismo navegador puede tener abierto el panel y un portal: manda la ruta
            $request->is('medico/*') && $request->session()->has('medico_id') => ['medico', session('medico_id'), session('medico_nombre')],
            $request->is('laboratorio/*') && $request->session()->has('laboratorio_id') => ['laboratorio', session('laboratorio_id'), session('laboratorio_nombre')],
            $usuario !== null => ['usuario', $usuario->id, $usuario->name],
            default => ['publico', null, null],
        };

        return ['tipo' => $tipo, 'id' => $id, 'nombre' => $nombre, 'ip' => $request->ip(), 'peticion' => (string) Str::uuid()];
    }

    public static function fijar(Request $request): void
    {
        $contexto = self::contexto($request);
        $request->attributes->set('bitacora', $contexto);
        DB::select("SELECT set_config('bitacora.contexto', ?, false)", [json_encode($contexto)]);
    }

    /** $actor = [tipo, id, nombre] cuando todavia no hay sesion (al entrar). */
    public static function anotar(string $accion, string $descripcion, ?Reporte $reporte = null, ?array $actor = null): void
    {
        $contexto = request()->attributes->get('bitacora') ?? ['tipo' => 'sistema', 'id' => null, 'nombre' => null, 'ip' => null, 'peticion' => (string) Str::uuid()];
        [$tipo, $id, $nombre] = $actor ?? [$contexto['tipo'], $contexto['id'], $contexto['nombre']];

        DB::table('bitacora')->insert([
            'actor_tipo' => $tipo,
            'actor_id' => $id,
            'actor_nombre' => $nombre,
            'ip' => $contexto['ip'],
            'peticion' => $contexto['peticion'],
            'accion' => $accion,
            'reporte_id' => $reporte?->id,
            'etiqueta' => $reporte ? "{$reporte->folio} · {$reporte->nombre_cliente}" : null,
            'descripcion' => $descripcion,
        ]);
    }

    public static function descarga(Reporte $reporte, string $descripcion = 'Descargó el PDF de resultados'): void
    {
        self::anotar('descarga', $descripcion, $reporte);
    }

    public static function actor(User $usuario): array
    {
        return ['usuario', $usuario->id, $usuario->name];
    }
}
