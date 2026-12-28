<?php

namespace App\Services;

use App\Models\Reporte;
use App\Models\ReporteEstudio;
use App\Models\ResultadoExamen;
use App\Support\RangoReferencia;
use Illuminate\Support\Collection;

/**
 * Historial de un paciente con la tendencia de cada parametro frente a su
 * resultado anterior.
 *
 * "Mejoro" se mide contra el valor de referencia, asi sirve igual para la glucosa
 * (bajar es bueno) y para la hemoglobina (bajar es malo):
 *  - fuera -> dentro del rango: mejoro; dentro -> fuera: empeoro;
 *  - fuera en ambos: mejoro si se acerco al rango, empeoro si se alejo;
 *  - dentro en ambos: se mantuvo.
 * Los de texto (Negativo / Positivo) se comparan igual contra el valor esperado.
 * Sin referencia con que juzgar solo se avisa que cambio.
 */
class EvolucionPaciente
{
    public const MEJORO = 'mejoro';
    public const EMPEORO = 'empeoro';
    public const MANTUVO = 'mantuvo';
    public const CAMBIO = 'cambio';

    /**
     * @param  Collection<int, Reporte>  $reportes  con ReportePdf::RELACIONES cargadas
     */
    public static function armar(Collection $reportes): array
    {
        $visitas = [];
        $estudios = [];

        // La fecha en que se tomo la muestra es la que ordena el historial
        foreach ($reportes->sortBy([['toma_muestra', 'asc'], ['id', 'asc']])->values() as $reporte) {
            $impresos = $reporte->estudios->filter(
                fn (ReporteEstudio $e) => $e->incluir_en_reporte !== false && $e->estaValidado(),
            );
            if ($impresos->isEmpty()) {
                continue;
            }

            $visitas[] = [
                'id' => $reporte->id,
                'folio' => $reporte->folio,
                'fecha' => $reporte->toma_muestra,
                'estudios' => $impresos->map(fn ($e) => $e->estudio?->nombre)->filter()->values()->all(),
            ];

            $vistos = [];
            foreach ($impresos as $estudio) {
                foreach ($estudio->resultados as $resultado) {
                    $texto = trim((string) $resultado->resultado);
                    if ($texto === '' || str_contains($texto, '*') || ! $resultado->examen) {
                        continue; // sin capturar o marcado para no imprimirse
                    }

                    $clave = self::clave($resultado, $estudio);
                    if (isset($vistos[$clave])) {
                        $clave .= '#'.$resultado->examen_id; // dos renglones iguales en la misma orden
                    }
                    $vistos[$clave] = true;

                    $estudios[$clave] ??= [
                        'estudio' => $estudio->estudio?->nombre ?? 'Otros',
                        'nombre' => $resultado->examen->nombre_examen,
                        'unidad' => $resultado->examen->unidad,
                        'referencia' => $resultado->examen->valor_referencia,
                        'valores' => [],
                    ];

                    $valor = self::valor($resultado, $reporte);
                    $anterior = end($estudios[$clave]['valores']) ?: null;
                    $estudios[$clave]['valores'][] = [
                        ...$valor,
                        ...($anterior ? self::comparar($anterior, $valor) : ['tendencia' => null, 'variacion' => null, 'diferencia' => null]),
                    ];
                }
            }
        }

        $parametros = collect($estudios)->map(function (array $p) {
            $ultimo = end($p['valores']);

            return [
                ...$p,
                'valores' => array_map(fn ($v) => collect($v)->except(['numero', 'distancia'])->all(), $p['valores']),
                'tendencia' => $ultimo['tendencia'],
                'fuera_rango' => $ultimo['fuera_rango'],
            ];
        })->values();

        return [
            'visitas' => $visitas,
            'estudios' => $parametros->groupBy('estudio')
                ->map(fn ($grupo, $nombre) => ['nombre' => $nombre, 'parametros' => $grupo->values()->all()])
                ->values()->all(),
            'resumen' => [
                'mejoro' => $parametros->where('tendencia', self::MEJORO)->count(),
                'empeoro' => $parametros->where('tendencia', self::EMPEORO)->count(),
                'mantuvo' => $parametros->where('tendencia', self::MANTUVO)->count(),
                'cambio' => $parametros->where('tendencia', self::CAMBIO)->count(),
                'fuera_rango' => $parametros->where('fuera_rango', true)->count(),
            ],
        ];
    }

    /**
     * Tendencia y variacion de un resultado respecto al anterior.
     *
     * @return array{tendencia: string, variacion: float|null, diferencia: float|null}
     */
    public static function comparar(array $anterior, array $actual): array
    {
        $a = $anterior['numero'];
        $b = $actual['numero'];
        $numericos = $a !== null && $b !== null;

        $cambio = [
            'variacion' => $numericos && abs($a) > 0 ? round(($b - $a) / abs($a) * 100, 1) : null,
            'diferencia' => $numericos ? round($b - $a, 4) : null,
        ];

        $igual = $numericos
            ? $a === $b
            : self::normalizar($anterior['resultado']) === self::normalizar($actual['resultado']);

        // Primero la marca del laboratorio: es la que el medico ve en el PDF
        if ($anterior['fuera_rango'] !== $actual['fuera_rango']) {
            $tendencia = $actual['fuera_rango'] ? self::EMPEORO : self::MEJORO;
        } elseif ($igual) {
            $tendencia = self::MANTUVO;
        } elseif ($actual['fuera_rango'] && $numericos && $anterior['distancia'] !== null && $actual['distancia'] !== null
            && $anterior['distancia'] !== $actual['distancia']) {
            $tendencia = $actual['distancia'] < $anterior['distancia'] ? self::MEJORO : self::EMPEORO;
        } elseif (! $actual['fuera_rango'] && $actual['evaluable'] && $anterior['evaluable']) {
            $tendencia = self::MANTUVO; // dentro del rango en ambos
        } else {
            $tendencia = self::CAMBIO;
        }

        return ['tendencia' => $tendencia, ...$cambio];
    }

    private static function valor(ResultadoExamen $resultado, Reporte $reporte): array
    {
        $examen = $resultado->examen;
        $numero = self::numero($resultado->resultado);
        $intervalo = RangoReferencia::intervalo($examen->valor_referencia, $reporte->sexo, $reporte->edad, $examen->niveles);
        $cualitativo = RangoReferencia::opcionesCualitativas($examen->valor_referencia) !== null;

        return [
            'reporte_id' => $reporte->id,
            'resultado' => $resultado->resultado,
            // Ordenes viejas guardaron "se espera Positivo" sin marcar el Negativo
            'fuera_rango' => (bool) $resultado->fuera_rango
                || RangoReferencia::cualitativoAnormal($resultado->resultado, $examen->valor_referencia),
            'direccion_rango' => $resultado->direccion_rango,
            'numero' => $numero,
            'distancia' => $numero !== null && $intervalo ? self::distancia($numero, $intervalo) : null,
            'evaluable' => ($numero !== null && $intervalo !== null) || $cualitativo,
        ];
    }

    /** Cuanto le falta al valor para entrar al rango (0 si ya esta dentro). */
    private static function distancia(float $numero, array $intervalo): float
    {
        [$min, $max] = $intervalo;

        return match (true) {
            $min !== null && $numero < $min => round($min - $numero, 6),
            $max !== null && $numero > $max => round($numero - $max, 6),
            default => 0.0,
        };
    }

    /** Numero solo si el resultado completo lo es: "1-2 por campo" o "1:80" son texto. */
    private static function numero($resultado): ?float
    {
        $texto = preg_replace('/(\d),(\d{3})(?!\d)/', '$1$2', trim((string) $resultado));
        $texto = str_replace(',', '.', $texto);

        return preg_match('/^[<>≤≥]?\s*(-?\d+(?:\.\d+)?)\s*%?$/u', $texto, $m) ? (float) $m[1] : null;
    }

    /**
     * El mismo parametro puede venir en dos estudios (glucosa de la QS-6 y de la QS-12).
     * Solo se juntan si nombre, unidad y referencia son iguales, para no mezclar la
     * glucosa en sangre con la de orina.
     */
    private static function clave(ResultadoExamen $resultado, ReporteEstudio $estudio): string
    {
        $examen = $resultado->examen;
        $referencia = self::normalizar($examen->valor_referencia);

        if ($referencia === '') {
            return 'examen:'.$examen->id;
        }

        // "Negativo" es referencia de muchos analitos distintos: esos solo dentro del mismo estudio
        $ambito = preg_match('/\d/', $referencia) ? '' : 'estudio:'.$estudio->estudio_id;

        return implode('|', [self::normalizar($examen->nombre_examen), self::normalizar($examen->unidad), $referencia, self::normalizar($examen->seccion), $ambito]);
    }

    private static function normalizar($texto): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(\Illuminate\Support\Str::ascii((string) $texto))));
    }
}
