<?php

namespace Tests\Feature;

use App\Models\Cotizacion;
use App\Models\Estudio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Las cotizaciones se pueden editar hasta que se pagan. */
class CotizacionEditarTest extends TestCase
{
    use RefreshDatabase;

    private Estudio $quimica;
    private Estudio $orina;
    private Estudio $lipasa;
    private User $admin;
    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->quimica = Estudio::create(['nombre' => 'Química', 'precio' => 300]);
        $this->orina = Estudio::create(['nombre' => 'Orina', 'precio' => 100]);
        $this->lipasa = Estudio::create(['nombre' => 'Lipasa', 'precio' => 200]);
        $this->admin = User::factory()->create(['rol' => 'admin']);
        $this->recepcion = User::factory()->create(['rol' => 'recepcion']);
    }

    private function datos(array $estudios, array $cambios = []): array
    {
        return [
            'cliente' => ['nombre' => 'Ana Prueba'],
            'fecha_cotizacion' => '2026-12-26',
            'vigencia' => 30,
            'estudios' => array_map(fn ($e) => ['id' => $e[0]->id, 'nombre' => $e[0]->nombre, 'precio' => $e[1], 'cantidad' => $e[2] ?? 1], $estudios),
            ...$cambios,
        ];
    }

    /** Química a precio especial de 250 y orina a 100, con 10 % de descuento: 315 */
    private function cotizacion(): Cotizacion
    {
        $id = $this->actingAs($this->admin)
            ->postJson('/api/cotizaciones', $this->datos([[$this->quimica, 250], [$this->orina, 100]], ['descuento' => 10]))
            ->assertCreated()->json('cotizacion.id');

        return Cotizacion::findOrFail($id);
    }

    public function test_el_admin_edita_y_se_recalcula_con_el_mismo_folio(): void
    {
        $cotizacion = $this->cotizacion();
        $renglon = $cotizacion->estudios()->where('estudio_id', $this->quimica->id)->value('id');

        $this->putJson("/api/cotizaciones/{$cotizacion->id}", $this->datos(
            [[$this->quimica, 280, 2], [$this->lipasa, 200]],
            ['cliente' => ['nombre' => 'Ana Corregida'], 'descuento' => 0, 'aplica_iva' => true, 'notas' => 'Nueva nota'],
        ))->assertOk()->assertJsonCount(2, 'cotizacion.estudios');

        $editada = $cotizacion->fresh();
        $this->assertSame([$cotizacion->folio, 'Ana Corregida', 'Nueva nota', 'pendiente_pago'], [$editada->folio, $editada->nombre_cliente, $editada->notas, $editada->estado]);
        $this->assertEquals([760, 121.6, 881.6], [$editada->subtotal, $editada->iva, $editada->total]);
        $this->assertEqualsCanonicalizing([$this->quimica->id, $this->lipasa->id], $editada->estudios->pluck('estudio_id')->all());
        $this->assertTrue($editada->estudios->contains('id', $renglon));
        $this->assertSame(1, Cotizacion::count());
    }

    public function test_recepcion_edita_sin_alterar_precios_ni_descuento(): void
    {
        $cotizacion = $this->cotizacion();

        $this->actingAs($this->recepcion)->putJson("/api/cotizaciones/{$cotizacion->id}", $this->datos(
            [[$this->quimica, 1], [$this->lipasa, 1]], ['descuento' => 90],
        ))->assertOk();

        // 250 especial + 200 de catálogo, menos el 10 % que puso el administrador
        $this->assertEquals([450, 10, 405], [$cotizacion->fresh()->subtotal, $cotizacion->fresh()->descuento, $cotizacion->fresh()->total]);
    }

    public function test_pagada_ya_no_se_edita(): void
    {
        foreach (['pendiente_captura', 'completada'] as $estado) {
            $cotizacion = $this->cotizacion();
            $this->putJson("/api/cotizaciones/{$cotizacion->id}/estado", ['estado' => $estado])->assertOk();

            $this->putJson("/api/cotizaciones/{$cotizacion->id}", $this->datos([[$this->lipasa, 1]]))
                ->assertStatus(409)->assertJsonPath('message', "La cotización {$cotizacion->folio} ya está pagada y no se puede editar.");

            $this->assertEquals(315, $cotizacion->fresh()->total);
            $this->assertSame(2, $cotizacion->estudios()->count());
        }
    }

    public function test_no_se_guarda_sin_estudios(): void
    {
        $cotizacion = $this->cotizacion();

        $this->putJson("/api/cotizaciones/{$cotizacion->id}", $this->datos([]))->assertUnprocessable();
        $this->assertSame(2, $cotizacion->estudios()->count());
    }
}
