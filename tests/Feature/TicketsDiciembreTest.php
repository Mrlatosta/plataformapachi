<?php

namespace Tests\Feature;

use App\Models\Estudio;
use App\Models\Examen;
use App\Models\Insumo;
use App\Models\Laboratorio;
use App\Models\Medico;
use App\Models\Pago;
use App\Models\Reporte;
use App\Models\User;
use App\Services\Repeticiones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Tickets de diciembre 2026: evolucion en el portal, maquila, repeticiones e inventario. */
class TicketsDiciembreTest extends TestCase
{
    use RefreshDatabase;

    private Estudio $quimica;
    private Estudio $biometria;
    private User $admin;
    private User $recepcion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->quimica = Estudio::create(['nombre' => 'Química', 'precio' => 300]);
        Examen::create(['estudio_id' => $this->quimica->id, 'nombre_examen' => 'Glucosa', 'unidad' => 'mg/dL', 'valor_referencia' => '70 - 100']);
        $this->biometria = Estudio::create(['nombre' => 'Biometría', 'precio' => 200]);
        Examen::create(['estudio_id' => $this->biometria->id, 'nombre_examen' => 'Hemoglobina', 'unidad' => 'g/dL', 'valor_referencia' => '12 - 16']);
        $this->admin = User::factory()->create(['rol' => 'admin']);
        $this->recepcion = User::factory()->create(['rol' => 'recepcion']);
    }

    private function capturar(array $cambios = [], ?User $usuario = null, string $resultado = '90', array $delEstudio = [], ?Estudio $estudio = null): Reporte
    {
        $estudio ??= $this->quimica;
        $id = $this->actingAs($usuario ?? $this->admin)->postJson('/api/reportes', [
            'cliente' => ['nombre' => 'Ana Prueba', 'fecha_nacimiento' => '1990-01-01', 'sexo' => 'Femenino', 'telefono' => '9981234567'],
            'toma_muestra' => '2026-12-01T08:00', 'fecha_reporte' => '2026-12-01T09:00', 'fecha_validacion' => '2026-12-01T09:30',
            'estudios' => [[
                'id' => $estudio->id, 'precio' => 300,
                'examenes' => [['id' => $estudio->examenes()->first()->id, 'resultado' => $resultado, 'fuera_rango' => false]],
                ...$delEstudio,
            ]],
            ...$cambios,
        ])->assertOk()->json('id');

        return Reporte::findOrFail($id);
    }

    private function laboratorio(array $datos = []): Laboratorio
    {
        return Laboratorio::create(['nombre' => 'Lab Cliente', 'usuario' => 'labcliente', 'password' => 'secreta1', ...$datos]);
    }

    // ---------- Ticket 1 ----------

    public function test_el_medico_ve_la_evolucion_solo_de_lo_que_el_pidio(): void
    {
        $medico = Medico::create(['nombre' => 'Dra. Uno', 'usuario' => 'uno', 'password' => 'secreta1', 'activo' => true]);
        $otro = Medico::create(['nombre' => 'Dr. Dos', 'usuario' => 'dos', 'password' => 'secreta1', 'activo' => true]);
        $primera = $this->capturar(['medico_id' => $medico->id, 'toma_muestra' => '2026-06-01T08:00'], null, '180', [
            'examenes' => [['id' => $this->quimica->examenes()->first()->id, 'resultado' => '180', 'fuera_rango' => true]],
        ]);
        $ajena = $this->capturar(['medico_id' => $otro->id, 'toma_muestra' => '2026-08-01T08:00'], null, '500');
        $this->capturar(['medico_id' => $medico->id], null, '95');

        $this->post('/medico/login', ['usuario' => 'uno', 'password' => 'secreta1'])->assertRedirect('/medico/reportes');
        $this->get("/medico/reportes/{$primera->id}/historial")->assertInertia(fn (Assert $p) => $p
            ->component('Medico/Historial')
            ->has('evolucion.visitas', 2)
            ->where('evolucion.estudios.0.parametros.0.valores.0.resultado', '180')
            ->where('evolucion.estudios.0.parametros.0.valores.1.resultado', '95')
            ->where('evolucion.estudios.0.parametros.0.tendencia', 'mejoro'));
        $this->get("/medico/reportes/{$ajena->id}/historial")->assertNotFound();
        $this->get('/medico/reportes')->assertInertia(fn (Assert $p) => $p->has('reportes', 2)->where('reportes.0.visitas', 2)->where('reportes.0.listo', true));

        $medico->update(['activo' => false]);
        $this->get('/medico/reportes')->assertRedirect('/medico/login');
    }

    // ---------- Ticket 2 ----------

    public function test_alta_de_laboratorio_con_logo_y_acceso_solo_a_sus_pacientes(): void
    {
        $this->actingAs($this->admin)->post('/laboratorios', [
            'nombre' => 'Lab Norte', 'usuario' => 'norte', 'password' => 'secreta1', 'activo' => 1,
            'logo' => UploadedFile::fake()->image('logo.jpg', 1500, 500),
        ])->assertSessionHasNoErrors();
        $norte = Laboratorio::where('usuario', 'norte')->firstOrFail();
        $this->assertSame([600, 200], array_slice(getimagesizefromstring(base64_decode($norte->logo)), 0, 2));
        $this->post('/laboratorios', ['nombre' => 'LAB  NORTE'])->assertSessionHasErrors('nombre');

        $propia = $this->capturar(['laboratorio_id' => $norte->id]);
        $ajena = $this->capturar(['laboratorio_id' => $this->laboratorio()->id]);
        $directa = $this->capturar();

        $this->get('/laboratorio/reportes')->assertRedirect('/laboratorio/login');
        $this->post('/laboratorio/login', ['usuario' => 'norte', 'password' => 'mala'])->assertSessionHasErrors('usuario');
        $this->post('/laboratorio/login', ['usuario' => 'norte', 'password' => 'secreta1'])->assertRedirect('/laboratorio/reportes');
        $this->get('/laboratorio/reportes')->assertInertia(fn (Assert $p) => $p->has('reportes', 1)->where('reportes.0.id', $propia->id));
        $this->get("/laboratorio/reportes/{$propia->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/laboratorio/reportes/{$ajena->id}/pdf")->assertNotFound();
        $this->get("/laboratorio/reportes/{$directa->id}/pdf")->assertNotFound();
        // La sesion del laboratorio no abre el portal de medicos
        $this->get('/medico/reportes')->assertRedirect('/medico/login');
    }

    public function test_precios_propios_y_los_de_biolab_por_defecto(): void
    {
        $lab = $this->laboratorio();
        $this->actingAs($this->admin)->put("/laboratorios/{$lab->id}/precios", ['precios' => [['estudio_id' => $this->quimica->id, 'precio' => 180]]])->assertSessionHasNoErrors();

        // Recepcion no manda precios: el servidor pone los del laboratorio
        $this->assertEquals(180, $this->capturar(['laboratorio_id' => $lab->id], $this->recepcion)->estudios[0]->precio);
        $this->assertEquals(200, $this->capturar(['laboratorio_id' => $lab->id], $this->recepcion, '14', [], $this->biometria)->estudios[0]->precio);
        $this->assertEquals(300, $this->capturar([], $this->recepcion)->estudios[0]->precio);

        $this->actingAs($this->admin)->put("/laboratorios/{$lab->id}/precios", ['precios' => []]);
        $this->assertSame(0, $lab->precios()->count());
    }

    public function test_interruptor_de_pago_saldo_y_estado_de_cuenta(): void
    {
        $lab = $this->laboratorio();
        $noviembre = $this->capturar(['laboratorio_id' => $lab->id, 'toma_muestra' => '2026-11-30T23:30']);
        $diciembre = $this->capturar(['laboratorio_id' => $lab->id, 'aplica_iva' => true]);
        $cuenta = fn () => $this->get("/laboratorios/{$lab->id}?mes=2026-12")->assertOk()->viewData('page')['props']['cuenta'];

        $this->actingAs($this->admin);
        $antes = $cuenta();
        $this->assertCount(1, $antes['ordenes']);
        $this->assertEquals([348, 300, 648], [$antes['saldo_mes'], $antes['saldo_anterior'], $antes['saldo_total']]);

        $this->patch("/laboratorios/ordenes/{$diciembre->id}/pago", ['pagado' => true]);
        $this->patch("/laboratorios/ordenes/{$diciembre->id}/pago", ['pagado' => true]); // doble clic
        $this->assertSame(1, Pago::where('reporte_id', $diciembre->id)->count());
        $this->assertEquals([0, 300, 348], [$cuenta()['saldo_mes'], $cuenta()['saldo_total'], $cuenta()['abonado']]);

        $this->patch("/laboratorios/ordenes/{$diciembre->id}/pago", ['pagado' => false]);
        $this->assertEquals(648, $cuenta()['saldo_total']);
        $this->assertNotNull(Pago::where('reporte_id', $diciembre->id)->first()->anulado_at); // queda registro

        $this->get("/laboratorios/{$lab->id}/estado-cuenta?mes=2026-12")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/laboratorios')->assertInertia(fn (Assert $p) => $p->where('laboratorios.0.saldo', 648)->missing('laboratorios.0.logo')->missing('laboratorios.0.password'));

        // Una orden directa no entra al cobro de maquila
        $this->patch('/laboratorios/ordenes/'.$this->capturar()->id.'/pago', ['pagado' => true])->assertNotFound();
        $this->delete("/laboratorios/{$lab->id}")->assertSessionHasErrors('laboratorio');
    }

    public function test_recepcion_no_administra_laboratorios_ni_inventario_ni_cambia_el_laboratorio(): void
    {
        $lab = $this->laboratorio();
        $orden = $this->capturar(['laboratorio_id' => $lab->id]);
        $this->actingAs($this->recepcion);
        $this->get('/laboratorios')->assertForbidden();
        $this->get("/laboratorios/{$lab->id}/estado-cuenta")->assertForbidden();
        $this->patch("/laboratorios/ordenes/{$orden->id}/pago", ['pagado' => true])->assertForbidden();
        $this->get('/inventario')->assertForbidden();
        $this->get('/repeticiones')->assertOk();
        $this->getJson('/api/laboratorios')->assertOk()->assertJsonMissingPath('0.usuario');

        $this->putJson("/api/reportes/{$orden->id}", ['laboratorio_id' => null, 'cliente' => ['nombre' => 'Ana Prueba'], 'estudios' => [['id' => $orden->estudios[0]->id]]])->assertOk();
        $this->assertSame($lab->id, $orden->fresh()->laboratorio_id);
    }

    // ---------- Ticket 3 ----------

    public function test_repeticiones_vencidas_proximas_y_cumplidas(): void
    {
        $this->travelTo('2026-12-28 15:00:00');
        $vencida = $this->capturar(['toma_muestra' => '2026-09-01T08:00'], null, '90', ['repetir_el' => '2026-12-01']);
        $this->capturar(['toma_muestra' => '2026-10-01T08:00'], null, '14', ['repetir_el' => '2027-01-10'], $this->biometria);

        $this->assertSame(1, Repeticiones::porContactar());
        $this->get('/repeticiones')->assertInertia(fn (Assert $p) => $p
            ->has('filas', 2)
            ->where('filas.0.situacion', 'vencido')->where('filas.0.dias', -27)->where('filas.0.telefono', '9981234567')
            ->where('filas.1.situacion', 'proximo')->where('filas.1.dias', 13)
            ->where('repeticionesPendientes', 1));

        $fila = $vencida->estudios[0];
        $this->patch("/repeticiones/{$fila->id}", ['contactado' => true]);
        $this->assertSame(0, Repeticiones::porContactar());

        // Cambiar la fecha reactiva el aviso; guardar sin cambiarla no
        $guardar = fn ($fecha) => $this->putJson("/api/reportes/{$vencida->id}", [
            'cliente' => ['nombre' => 'Ana Prueba'], 'estudios' => [['id' => $fila->id, 'repetir_el' => $fecha]],
        ])->assertOk();
        $guardar('2026-12-01');
        $this->assertNotNull($fila->fresh()->repetir_contactado_at);
        $guardar('2026-12-15');
        $this->assertNull($fila->fresh()->repetir_contactado_at);

        // El paciente volvio a hacerse la quimica: sale solo
        $this->capturar(['toma_muestra' => '2026-12-20T08:00']);
        $this->get('/repeticiones')->assertInertia(fn (Assert $p) => $p->has('filas', 1)->where('filas.0.estudio', 'Biometría'));
    }

    // ---------- Ticket 5 ----------

    public function test_inventario_movimientos_alertas_y_consumo_estimado(): void
    {
        $this->travelTo('2026-12-28 15:00:00');
        $this->actingAs($this->admin)->post('/inventario', ['nombre' => 'Reactivo glucosa', 'unidad' => 'ml', 'stock_minimo' => 20, 'costo_unitario' => 2.5])->assertSessionHasNoErrors();
        $insumo = Insumo::firstOrFail();
        $mover = fn (array $d) => $this->post("/inventario/{$insumo->id}/movimientos", $d);
        $mover(['tipo' => 'entrada', 'cantidad' => 30, 'lote' => 'A', 'caducidad' => '2027-01-05'])->assertSessionHasNoErrors();
        $mover(['tipo' => 'entrada', 'cantidad' => 10, 'lote' => 'B', 'caducidad' => '2027-06-01']);

        $props = fn () => $this->get('/inventario')->assertOk()->viewData('page')['props'];
        $this->assertEquals([40, 'A', true, false], array_values(collect($props()['insumos'][0])->only(['existencia', 'lote', 'por_caducar', 'bajo_minimo'])->sortKeysUsing(
            fn ($a, $b) => array_search($a, ['existencia', 'lote', 'por_caducar', 'bajo_minimo']) <=> array_search($b, ['existencia', 'lote', 'por_caducar', 'bajo_minimo']))->all()));

        $mover(['tipo' => 'salida', 'cantidad' => 41])->assertSessionHasErrors('cantidad');
        $mover(['tipo' => 'salida', 'cantidad' => 30])->assertSessionHasNoErrors();
        // Se gasto el lote A: queda el B
        $this->assertSame(['B', false, true], [$props()['insumos'][0]['lote'], $props()['insumos'][0]['por_caducar'], $props()['insumos'][0]['bajo_minimo']]);
        $mover(['tipo' => 'ajuste', 'cantidad' => 8]);
        $this->assertEquals(8, $props()['insumos'][0]['existencia']);

        $this->put("/inventario/estudios/{$this->quimica->id}", ['insumos' => [['insumo_id' => $insumo->id, 'cantidad' => 1.5]]])->assertSessionHasNoErrors();
        $this->capturar();
        $this->capturar(['toma_muestra' => '2026-12-28T20:00']);
        $this->capturar(['toma_muestra' => '2026-11-15T08:00']); // fuera del periodo

        $fila = $props()['estimado']['filas'][0];
        // Salidas: 30 + 2 del ajuste
        $this->assertEquals([2, 3, 32, 29, 7.5], [$fila['pruebas'], $fila['estimado'], $fila['salidas'], $fila['diferencia'], $fila['costo_estimado']]);
        $this->assertEquals(8, $props()['insumos'][0]['existencia']); // capturar no descuenta
    }
}
