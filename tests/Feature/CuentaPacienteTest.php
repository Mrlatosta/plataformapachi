<?php

namespace Tests\Feature;

use App\Models\Estudio;
use App\Models\Examen;
use App\Models\Laboratorio;
use App\Models\Pago;
use App\Models\Reporte;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Ticket 7: estados de cuenta por paciente. */
class CuentaPacienteTest extends TestCase
{
    use RefreshDatabase;

    private Estudio $estudio;
    private User $admin;
    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->estudio = Estudio::create(['nombre' => 'Química', 'precio' => 300]);
        Examen::create(['estudio_id' => $this->estudio->id, 'nombre_examen' => 'Glucosa', 'unidad' => 'mg/dL', 'valor_referencia' => '70 - 100']);
        $this->admin = User::factory()->create(['rol' => 'admin']);
        $this->recepcion = User::factory()->create(['rol' => 'recepcion']);
    }

    private function enviar(array $cambios = [], ?User $usuario = null)
    {
        return $this->actingAs($usuario ?? $this->recepcion)->postJson('/api/reportes', [
            'cliente' => ['nombre' => 'Ana Prueba', 'fecha_nacimiento' => '1990-01-01', 'sexo' => 'Femenino'],
            'toma_muestra' => '2026-12-01T08:00', 'fecha_reporte' => '2026-12-01T09:00', 'fecha_validacion' => '2026-12-01T09:30',
            'estudios' => [['id' => $this->estudio->id, 'precio' => 300,
                'examenes' => [['id' => $this->estudio->examenes()->first()->id, 'resultado' => '90']]]],
            ...$cambios,
        ]);
    }

    private function capturar(array $cambios = [], ?User $usuario = null): Reporte
    {
        return Reporte::findOrFail($this->enviar($cambios, $usuario)->assertOk()->json('id'));
    }

    private function cuenta(Reporte $orden): array
    {
        return $this->get("/pacientes/{$orden->paciente_id}/cuenta")->assertOk()->viewData('page')['props']['cuenta'];
    }

    public function test_solo_debe_lo_marcado_y_el_anticipo_cuenta(): void
    {
        $pagada = $this->capturar();
        $this->assertFalse($pagada->queda_a_deber);
        $this->get('/cuentas')->assertInertia(fn (Assert $p) => $p->has('pacientes', 0));

        $debe = $this->capturar(['queda_a_deber' => true, 'abono_inicial' => 100, 'aplica_iva' => true]);
        $cuenta = $this->cuenta($debe);
        $this->assertCount(1, $cuenta['pendientes']);
        $this->assertCount(1, $cuenta['sin_adeudo']);
        $this->assertEquals([348, 100, 248], [$cuenta['total'], $cuenta['abonado'], $cuenta['saldo']]);
        $this->assertSame($this->recepcion->name, $cuenta['pendientes'][0]['abonos'][0]['registro']);

        $this->get('/cuentas')->assertInertia(fn (Assert $p) => $p->has('pacientes', 1)
            ->where('pacientes.0.saldo', 248)->where('pacientes.0.tickets', 1));
        $this->get('/reportes')->assertInertia(fn (Assert $p) => $p->where('reportes.data.0.saldo', 248)->where('reportes.data.1.saldo', 0));
        $this->get("/reportes/{$debe->id}")->assertInertia(fn (Assert $p) => $p->where('reporte.queda_a_deber', true)->where('reporte.saldo', 248));

        // Un anticipo mayor que el total no guarda nada
        $antes = Reporte::count();
        $this->enviar(['queda_a_deber' => true, 'abono_inicial' => 301])->assertJsonValidationErrors('abono_inicial');
        $this->assertSame($antes, Reporte::count());
    }

    public function test_abono_al_total_cubre_primero_lo_mas_antiguo(): void
    {
        $nueva = $this->capturar(['queda_a_deber' => true, 'toma_muestra' => '2026-12-10T08:00']);
        $vieja = $this->capturar(['queda_a_deber' => true, 'toma_muestra' => '2026-10-10T08:00']);
        $url = "/pacientes/{$nueva->paciente_id}/abonos";
        $this->assertSame($nueva->paciente_id, $vieja->paciente_id);

        $this->post($url, ['monto' => 400.10])->assertSessionHasNoErrors();
        $this->assertEquals([0, 199.90], [$vieja->fresh()->saldo, $nueva->fresh()->saldo]);

        // De mas, en cero o negativo no se registra
        foreach ([199.91, 0, -5] as $monto) {
            $this->post($url, ['monto' => $monto])->assertSessionHasErrors('monto');
        }
        $this->post($url, ['monto' => 10, 'reporte_id' => $vieja->id])->assertSessionHasErrors('monto');
        $this->assertSame(2, Pago::count());

        $this->post($url, ['monto' => 199.90, 'reporte_id' => $nueva->id])->assertSessionHasNoErrors();
        $cuenta = $this->cuenta($nueva);
        $this->assertEquals(0, $cuenta['saldo']);
        $this->assertCount(2, $cuenta['liquidados']);
        $this->get("/pacientes/{$nueva->paciente_id}/estado-cuenta")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_no_se_abona_al_ticket_de_otro_paciente(): void
    {
        $ana = $this->capturar(['queda_a_deber' => true]);
        $otro = $this->capturar(['queda_a_deber' => true, 'cliente' => ['nombre' => 'Luis Otro', 'fecha_nacimiento' => '1980-01-01', 'sexo' => 'Masculino']]);

        $this->post("/pacientes/{$ana->paciente_id}/abonos", ['monto' => 50, 'reporte_id' => $otro->id])->assertSessionHasErrors('monto');
        $this->assertSame(0, Pago::count());
    }

    public function test_recepcion_marca_y_solo_el_administrador_anula_o_quita(): void
    {
        $orden = $this->capturar();
        $this->post("/cuentas/ordenes/{$orden->id}")->assertRedirect();
        $this->post("/pacientes/{$orden->paciente_id}/abonos", ['monto' => 50]);
        $pago = Pago::firstOrFail();

        $this->delete("/cuentas/abonos/{$pago->id}")->assertForbidden();
        $this->delete("/cuentas/ordenes/{$orden->id}")->assertForbidden();

        $this->actingAs($this->admin);
        $this->delete("/cuentas/ordenes/{$orden->id}")->assertSessionHasErrors('orden'); // tiene abonos
        $this->deleteJson("/api/pacientes/{$orden->paciente_id}")->assertStatus(422); // debe

        $this->delete("/cuentas/abonos/{$pago->id}")->assertSessionHasNoErrors();
        $this->assertSame($this->admin->id, $pago->fresh()->anulado_por);
        $this->assertEquals(300, $this->cuenta($orden)['saldo']);
        $this->delete("/cuentas/abonos/{$pago->id}")->assertNotFound(); // ya anulado

        $this->delete("/cuentas/ordenes/{$orden->id}")->assertSessionHasNoErrors();
        $this->assertFalse($orden->fresh()->queda_a_deber);
        $this->deleteJson("/api/pacientes/{$orden->paciente_id}")->assertOk();
    }

    public function test_la_maquila_no_entra_a_la_cuenta_del_paciente(): void
    {
        $lab = Laboratorio::create(['nombre' => 'Lab Cliente']);
        $maquila = $this->capturar(['laboratorio_id' => $lab->id, 'queda_a_deber' => true, 'abono_inicial' => 50]);
        $this->assertFalse($maquila->queda_a_deber);
        $this->assertSame(0, Pago::count());
        $this->post("/cuentas/ordenes/{$maquila->id}")->assertNotFound();
        $this->actingAs($this->admin)->patch("/laboratorios/ordenes/{$maquila->id}/pago", ['pagado' => true]);
        $this->delete('/cuentas/abonos/'.Pago::firstOrFail()->id)->assertNotFound();

        // Con abonos no se cambia a quien se le cobra; sin ellos, el adeudo pasa al laboratorio
        $directa = $this->capturar(['queda_a_deber' => true, 'abono_inicial' => 50]);
        $datos = fn () => ['cliente' => ['nombre' => 'Ana Prueba', 'fecha_nacimiento' => '1990-01-01', 'sexo' => 'Femenino'], 'laboratorio_id' => $lab->id,
            'estudios' => $directa->estudios()->get()->map(fn ($e) => ['id' => $e->id, 'estudio_id' => $e->estudio_id, 'precio' => 300])->all()];
        $this->actingAs($this->admin)->putJson("/api/reportes/{$directa->id}", $datos())->assertJsonValidationErrors('laboratorio_id');
        $directa->pagos()->update(['anulado_at' => now()]);
        $this->putJson("/api/reportes/{$directa->id}", $datos())->assertOk();
        $this->assertSame([$lab->id, false], [$directa->fresh()->laboratorio_id, $directa->fresh()->queda_a_deber]);
    }
}
