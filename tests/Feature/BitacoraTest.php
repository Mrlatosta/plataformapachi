<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Estudio;
use App\Models\Examen;
use App\Models\Medico;
use App\Models\Paciente;
use App\Models\Reporte;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Bitacora de auditoria: quien, que y cuando. */
class BitacoraTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $recepcion;
    private Estudio $estudio;
    private Examen $examen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Admin Uno', 'rol' => 'admin']);
        $this->recepcion = User::factory()->create(['name' => 'Recepción Uno', 'rol' => 'recepcion']);
        $this->estudio = Estudio::create(['nombre' => 'Química', 'precio' => 300]);
        $this->examen = Examen::create(['estudio_id' => $this->estudio->id, 'nombre_examen' => 'Glucosa', 'valor_referencia' => '70 - 100']);
    }

    private function capturar(User $usuario, array $cambios = []): Reporte
    {
        return Reporte::findOrFail($this->actingAs($usuario)->postJson('/api/reportes', [
            'cliente' => ['nombre' => 'Ana Prueba', 'fecha_nacimiento' => '1990-01-01', 'sexo' => 'Femenino'],
            'toma_muestra' => '2026-12-01T08:00', 'fecha_reporte' => '2026-12-01T09:00', 'fecha_validacion' => '2026-12-01T09:30',
            'estudios' => [['id' => $this->estudio->id, 'precio' => 300, 'examenes' => [['id' => $this->examen->id, 'resultado' => '90']]]],
            ...$cambios,
        ])->assertOk()->json('id'));
    }

    public function test_todas_las_tablas_del_negocio_tienen_bitacora(): void
    {
        $internas = ['bitacora', 'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'password_reset_tokens', 'sessions'];
        $conTrigger = collect(DB::select("select tgrelid::regclass::text as t from pg_trigger where tgname = 'bitacora_cambios'"))->pluck('t');
        $todas = collect(DB::select("select tablename as t from pg_tables where schemaname = 'public'"))->pluck('t');

        $this->assertSame([], $todas->diff($internas)->diff($conTrigger)->values()->all(), 'Falta: SELECT bitacora_activar(tabla)');
        $this->assertSame([], $conTrigger->diff(array_keys(\App\Support\TextoBitacora::TABLAS))->values()->all(), 'Falta su nombre en TextoBitacora::TABLAS');
    }

    public function test_corregir_un_resultado_validado_guarda_quien_y_los_dos_valores(): void
    {
        $orden = $this->capturar($this->admin);
        $re = $orden->estudios()->first();
        $r = $re->resultados()->first();
        $this->actingAs($this->recepcion)->putJson("/api/reportes/{$orden->id}", [
            'cliente' => ['nombre' => 'Ana Prueba', 'fecha_nacimiento' => '1990-01-01', 'sexo' => 'Femenino'],
            'estudios' => [['id' => $re->id, 'estudio_id' => $re->estudio_id, 'resultados' => [['id' => $r->id, 'resultado' => '120', 'fuera_rango' => false]]]],
        ])->assertOk();

        $b = Bitacora::where('tabla', 'resultado_examen')->where('accion', 'modificar')->sole();
        $this->assertSame([['resultado' => '90'], ['resultado' => '120']], [$b->antes, $b->despues]);
        $this->assertSame(['usuario', $this->recepcion->id, 'Recepción Uno', $orden->id, 'Glucosa'], [$b->actor_tipo, $b->actor_id, $b->actor_nombre, $b->reporte_id, $b->etiqueta]);
        $this->assertSame('127.0.0.1', $b->ip);
        $this->assertEqualsWithDelta(now()->timestamp, $b->fecha->timestamp, 60);

        // Todo el guardado queda junto y se encuentra por folio
        $this->assertSame($b->peticion, Bitacora::where('tabla', 'reporte_estudio')->where('accion', 'modificar')->sole()->peticion);
        $this->actingAs($this->admin)->get("/bitacora?buscar={$orden->folio}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->has('movimientos.data', 2)
            ->where('movimientos.data.0.actor', 'Recepción Uno')
            ->where('movimientos.data.0.orden', "{$orden->folio} · Ana Prueba")
            ->where('movimientos.data.0.cambios', fn ($c) => collect($c)->contains(fn ($x) => $x['nombre'] === 'Glucosa'
                && $x['campos'][0] === ['campo' => 'Resultado', 'antes' => '90', 'ahora' => '120']))
            ->where('movimientos.data.1.resumen', 'Creó 1 orden, 1 estudio de la orden y 1 resultado'));
    }

    public function test_cambios_masivos_borrados_y_comandos_tambien_quedan(): void
    {
        $orden = $this->capturar($this->admin);
        $medico = Medico::create(['nombre' => 'Dra. Uno']);
        DB::table('reportes')->where('id', $orden->id)->update(['medico_id' => $medico->id]); // sin eventos de Eloquent
        $this->assertSame($medico->id, Bitacora::where('tabla', 'reportes')->where('accion', 'modificar')->sole()->despues['medico_id']);

        $this->actingAs($this->admin)->deleteJson("/api/pacientes/{$orden->paciente_id}")->assertOk();
        $borrado = Bitacora::where('tabla', 'pacientes')->where('accion', 'eliminar')->sole();
        $this->assertSame(['Ana Prueba', 'Admin Uno'], [$borrado->antes['nombre'], $borrado->actor_nombre]);

        // Sin nadie en sesion (consola o base de datos)
        DB::select("select set_config('bitacora.contexto', '', false)");
        $this->estudio->update(['precio' => 350]);
        $b = Bitacora::where('tabla', 'estudios')->where('accion', 'modificar')->sole();
        $this->assertSame('sistema', $b->actor_tipo);
        $this->assertEquals([['precio' => 300], ['precio' => 350]], [$b->antes, $b->despues]);

        // Guardar sin cambiar nada no ensucia la bitacora
        $antes = Bitacora::count();
        $this->estudio->touch();
        $this->assertSame($antes, Bitacora::count());
    }

    public function test_no_guarda_contrasenas_ni_tokens(): void
    {
        $orden = $this->capturar($this->admin);
        $this->put("/usuarios/{$this->recepcion->id}", ['name' => 'Recepción Uno', 'email' => $this->recepcion->email, 'rol' => 'recepcion', 'activo' => true, 'password' => 'NuevaClave99'])->assertSessionHasNoErrors();

        $b = Bitacora::where('tabla', 'users')->where('accion', 'modificar')->sole();
        $this->assertSame(['password' => '(oculto)'], $b->despues); // se sabe que cambio, no cual es
        $todo = Bitacora::all()->toJson();
        $this->assertStringNotContainsString($this->recepcion->fresh()->password, stripslashes($todo));
        $this->assertStringNotContainsString($orden->token_verificacion, $todo);
    }

    public function test_accesos_y_descargas(): void
    {
        $medico = Medico::create(['nombre' => 'Dra. Uno', 'usuario' => 'uno', 'password' => 'secreta1', 'activo' => true]);
        $orden = $this->capturar($this->admin, ['medico_id' => $medico->id]);
        $this->post('/logout');
        $this->post('/login', ['email' => $this->recepcion->email, 'password' => 'mala']);
        $this->post('/login', ['email' => $this->recepcion->email, 'password' => 'password']);
        $this->get("/api/reportes/{$orden->id}/pdf")->assertOk();
        $this->post('/medico/login', ['usuario' => 'uno', 'password' => 'secreta1']);
        $this->get("/medico/reportes/{$orden->id}/pdf")->assertOk();

        $this->assertSame([
            ['usuario', 'Admin Uno', 'Cerró sesión'],
            ['publico', null, "Intento fallido de entrar al panel con «{$this->recepcion->email}»"],
            ['usuario', 'Recepción Uno', 'Inició sesión'],
            ['usuario', 'Recepción Uno', 'Descargó el PDF de resultados'],
            ['medico', 'Dra. Uno', 'Inició sesión'],
            ['medico', 'Dra. Uno', 'Descargó el PDF de resultados'],
        ], Bitacora::whereNotNull('descripcion')->orderBy('id')->get()->map(fn ($b) => [$b->actor_tipo, $b->actor_nombre, $b->descripcion])->all());
    }

    public function test_solo_el_administrador_la_ve_y_nadie_la_edita(): void
    {
        $this->actingAs($this->recepcion)->get('/bitacora')->assertForbidden();
        $this->get('/bitacora/exportar')->assertForbidden();

        $this->actingAs($this->admin);
        Paciente::create(['nombre' => '=HYPERLINK("x")']);
        $csv = $this->get('/bitacora/exportar?tabla=pacientes')->assertOk()->streamedContent();
        $this->assertStringContainsString("Creó,paciente", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv); // no se ejecuta como formula
        $this->get('/bitacora?tabla=pacientes&accion=crear&desde=2020-01-01&hasta=2020-01-02')->assertInertia(fn (Assert $p) => $p->has('movimientos.data', 0));

        foreach (['update bitacora set actor_nombre = null', 'delete from bitacora', 'truncate bitacora'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail("Se permitio: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('no se puede modificar', $e->getMessage());
            }
        }
    }
}
