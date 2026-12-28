<?php

namespace Tests\Unit;

use App\Models\Estudio;
use App\Models\Examen;
use App\Models\Reporte;
use App\Models\ReporteEstudio;
use App\Models\ResultadoExamen;
use App\Services\EvolucionPaciente;
use App\Support\RangoReferencia;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tendencia de cada parametro frente a su resultado anterior (sin base de datos). */
class EvolucionPacienteTest extends TestCase
{
    private function orden(int $id, string $fecha, string $resultado, string $referencia, array $extra = []): Reporte
    {
        $examen = new Examen(['nombre_examen' => $extra['examen'] ?? 'Analito', 'unidad' => 'mg/dL', 'valor_referencia' => $referencia]);
        $examen->id = $extra['examen_id'] ?? 1;
        $examen->setRelation('niveles', new Collection);

        $fila = new ResultadoExamen([
            'examen_id' => $examen->id,
            'resultado' => $resultado,
            'fuera_rango' => $extra['fuera'] ?? RangoReferencia::fueraDeRango($resultado, $referencia),
        ]);
        $fila->setRelation('examen', $examen);

        $estudio = new ReporteEstudio(['estudio_id' => $extra['estudio_id'] ?? 1, 'estado' => $extra['estado'] ?? ReporteEstudio::VALIDADO, 'incluir_en_reporte' => $extra['incluir'] ?? true]);
        $estudio->setRelation('estudio', new Estudio(['nombre' => $extra['estudio'] ?? 'Química']));
        $estudio->setRelation('resultados', new Collection([$fila]));

        $reporte = new Reporte(['folio' => "RPT-{$id}", 'toma_muestra' => $fecha, 'sexo' => 'Femenino', 'edad' => 40]);
        $reporte->id = $id;
        $reporte->setRelation('estudios', new Collection([$estudio]));

        return $reporte;
    }

    public static function casos(): array
    {
        return [
            'glucosa baja hacia el rango' => ['180', '130', '70 - 100', 'mejoro', -27.8],
            'glucosa entra al rango' => ['130', '95', '70 - 100', 'mejoro', -26.9],
            'glucosa se aleja' => ['130', '180', '70 - 100', 'empeoro', 38.5],
            'hemoglobina baja y sale del rango' => ['13', '10', '12 - 16', 'empeoro', -23.1],
            'hemoglobina baja mas' => ['11', '9', '12 - 16', 'empeoro', -18.2],
            'hemoglobina sube hacia el rango' => ['9', '11', '12 - 16', 'mejoro', 22.2],
            'de muy alto a poco bajo' => ['200', '65', '70 - 100', 'mejoro', -67.5],
            'dentro en ambos' => ['80', '95', '70 - 100', 'mantuvo', 18.8],
            'mismo valor fuera' => ['130', '130.0', '70 - 100', 'mantuvo', 0.0],
            'negativo a positivo' => ['Negativo', 'POSITIVO', 'Negativo', 'empeoro', null],
            'positivo a negativo' => ['Positivo', 'Negativo', 'Negativo', 'mejoro', null],
            'sigue negativo' => ['Negativo', 'NEGATIVO', 'Negativo', 'mantuvo', null],
            'se espera positivo y cambio a negativo' => ['Positivo', 'Negativo', 'Positivo', 'empeoro', null],
            'se espera positivo y sigue positivo' => ['Positivo', 'Positivo', 'Positivo', 'mantuvo', null],
            'sin referencia solo avisa' => ['5', '8', '', 'cambio', 60.0],
            'texto libre distinto' => ['Claro', 'Turbio', 'Claro', 'cambio', null],
            'anterior en cero no divide' => ['0', '5', '0 - 10', 'mantuvo', null],
        ];
    }

    #[DataProvider('casos')]
    public function test_tendencia(string $antes, string $ahora, string $referencia, string $tendencia, ?float $variacion): void
    {
        $evolucion = EvolucionPaciente::armar(collect([
            $this->orden(2, '2026-06-01 08:00:00', $ahora, $referencia),
            $this->orden(1, '2026-01-01 08:00:00', $antes, $referencia),
        ]));

        $parametro = $evolucion['estudios'][0]['parametros'][0];
        $this->assertSame([$antes, $ahora], array_column($parametro['valores'], 'resultado')); // cronologico
        $this->assertNull($parametro['valores'][0]['tendencia']);
        $this->assertSame($tendencia, $parametro['tendencia']);
        $this->assertSame($variacion, $parametro['valores'][1]['variacion']);
        $this->assertSame(1, $evolucion['resumen'][$tendencia]);
    }

    public function test_junta_el_mismo_analito_de_dos_estudios_pero_no_sangre_con_orina(): void
    {
        $evolucion = EvolucionPaciente::armar(collect([
            $this->orden(1, '2026-01-01', '130', '70 - 100', ['examen' => 'Glucosa', 'examen_id' => 1]),
            $this->orden(2, '2026-02-01', '95', '70 - 100', ['examen' => 'Glucosa', 'examen_id' => 9, 'estudio_id' => 2, 'estudio' => 'Química de 12']),
            $this->orden(3, '2026-03-01', '50', '0 - 15', ['examen' => 'Glucosa', 'examen_id' => 20, 'estudio_id' => 3, 'estudio' => 'Orina']),
        ]));

        $parametros = collect($evolucion['estudios'])->flatMap(fn ($e) => $e['parametros']);
        $this->assertSame([2, 1], $parametros->map(fn ($p) => count($p['valores']))->all());
    }

    public function test_no_muestra_lo_que_no_esta_validado_ni_lo_excluido(): void
    {
        $evolucion = EvolucionPaciente::armar(collect([
            $this->orden(1, '2026-01-01', '90', '70 - 100'),
            $this->orden(2, '2026-02-01', '300', '70 - 100', ['estado' => ReporteEstudio::CAPTURADO]),
            $this->orden(3, '2026-03-01', '300', '70 - 100', ['incluir' => false]),
        ]));

        $this->assertCount(1, $evolucion['visitas']);
        $this->assertCount(1, $evolucion['estudios'][0]['parametros'][0]['valores']);
    }
}
