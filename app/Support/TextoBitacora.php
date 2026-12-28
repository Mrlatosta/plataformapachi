<?php

namespace App\Support;

use App\Models\Bitacora;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Traduce un renglon de la bitacora a algo que entienda quien audita. */
class TextoBitacora
{
    public const ACCIONES = ['crear' => 'Creó', 'modificar' => 'Modificó', 'eliminar' => 'Eliminó', 'sesion' => 'Sesión', 'descarga' => 'Descarga'];

    public const ACTORES = ['usuario' => 'Usuario', 'medico' => 'Portal de médicos', 'laboratorio' => 'Portal de laboratorios', 'publico' => 'Sin sesión', 'sistema' => 'Sistema'];

    /** tabla => [singular, plural] */
    public const TABLAS = [
        'reportes' => ['orden', 'órdenes'],
        'reporte_estudio' => ['estudio de la orden', 'estudios de la orden'],
        'resultado_examen' => ['resultado', 'resultados'],
        'pacientes' => ['paciente', 'pacientes'],
        'pagos' => ['pago', 'pagos'],
        'citas' => ['cita', 'citas'],
        'cita_estudios' => ['estudio de la cita', 'estudios de la cita'],
        'cotizaciones' => ['cotización', 'cotizaciones'],
        'cotizacion_estudios' => ['estudio cotizado', 'estudios cotizados'],
        'estudios' => ['estudio del catálogo', 'estudios del catálogo'],
        'examenes' => ['examen del catálogo', 'exámenes del catálogo'],
        'examen_niveles' => ['nivel de referencia', 'niveles de referencia'],
        'medicos' => ['médico', 'médicos'],
        'comisiones' => ['comisión', 'comisiones'],
        'laboratorios' => ['laboratorio', 'laboratorios'],
        'laboratorio_precios' => ['precio de laboratorio', 'precios de laboratorio'],
        'insumos' => ['insumo', 'insumos'],
        'insumo_movimientos' => ['movimiento de inventario', 'movimientos de inventario'],
        'estudio_insumos' => ['gasto por estudio', 'gastos por estudio'],
        'jornadas' => ['jornada', 'jornadas'],
        'jornada_participantes' => ['participante de jornada', 'participantes de jornada'],
        'landing_promociones' => ['promoción de la página web', 'promociones de la página web'],
        'landing_publicaciones' => ['publicación de la página web', 'publicaciones de la página web'],
        'landing_imagenes' => ['imagen de la página web', 'imágenes de la página web'],
        'users' => ['usuario', 'usuarios'],
    ];

    private const CAMPOS = [
        'name' => 'Nombre', 'email' => 'Correo', 'telefono' => 'Teléfono', 'direccion' => 'Dirección', 'password' => 'Contraseña',
        'nombre_cliente' => 'Paciente', 'nombre_examen' => 'Examen', 'fuera_rango' => 'Fuera de rango', 'direccion_rango' => 'Alto o bajo',
        'toma_muestra' => 'Toma de muestra', 'fecha_reporte' => 'Fecha de reporte', 'fecha_validacion' => 'Fecha de validación',
        'medico_solicitante' => 'Médico solicitante', 'medico_id' => 'Médico', 'laboratorio_id' => 'Laboratorio', 'paciente_id' => 'Paciente registrado',
        'estudio_id' => 'Estudio', 'examen_id' => 'Examen', 'insumo_id' => 'Insumo', 'user_id' => 'Registró', 'imagen_id' => 'Imagen',
        'aplica_iva' => 'Aplica IVA', 'iva' => 'IVA', 'token_verificacion' => 'Código del QR', 'elaboro' => 'Elaboró', 'valido' => 'Validó (firma)',
        'validado_por' => 'Validado por', 'validado_at' => 'Validado el', 'capturado_por' => 'Capturado por', 'capturado_at' => 'Capturado el', 'capturado_en' => 'Capturado el',
        'entregado_at' => 'Entregado el', 'incluir_en_reporte' => 'Sale en el PDF', 'metodo' => 'Método', 'tipo_muestra' => 'Tipo de muestra',
        'muestra_metodo_cambiado_por' => 'Muestra o método cambiado por', 'muestra_metodo_cambiado_at' => 'Muestra o método cambiado el',
        'repetir_el' => 'Repetir el', 'repetir_contactado_at' => 'Contactado el', 'repetir_contactado_por' => 'Contactado por',
        'queda_a_deber' => 'Queda a deber', 'pagado_at' => 'Pagado el', 'anulado_at' => 'Anulado el', 'pagada_at' => 'Pagada el', 'descuento' => 'Descuento (%)',
        'porcentaje' => 'Porcentaje', 'porcentaje_comision' => 'Comisión (%)', 'comision' => 'Comisión', 'creado_por' => 'Creado por',
        'seccion' => 'Sección', 'opciones_metodo' => 'Otros métodos', 'opciones_muestra' => 'Otras muestras', 'visible_publico' => 'Visible en la página web',
        'descripcion' => 'Descripción', 'titulo' => 'Título', 'tamano' => 'Tamaño', 'interpretacion' => 'Interpretación', 'stock_minimo' => 'Stock mínimo',
        'cadena_frio' => 'Cadena de frío', 'fecha_cotizacion' => 'Fecha de cotización', 'duracion_minutos' => 'Duración (min)', 'email_verified_at' => 'Correo verificado el',
    ];

    private const DINERO = ['precio', 'costo', 'monto', 'monto_base', 'comision', 'total', 'subtotal', 'costo_unitario', 'total_estimado', 'precio_anterior', 'precio_actual'];

    /** Columnas que guardan el id de otra tabla: [tabla, columna con el nombre] */
    private const LIGAS = [
        'medico_id' => ['medicos', 'nombre'], 'laboratorio_id' => ['laboratorios', 'nombre'], 'paciente_id' => ['pacientes', 'nombre'],
        'estudio_id' => ['estudios', 'nombre'], 'examen_id' => ['examenes', 'nombre_examen'], 'insumo_id' => ['insumos', 'nombre'],
        'user_id' => ['users', 'name'], 'reporte_id' => ['reportes', 'folio'],
    ];

    /** No aportan al leer un alta o una baja: ya se ven en el nombre del registro. */
    private const INTERNOS = ['reporte_id', 'reporte_estudio_id', 'cotizacion_id', 'cita_id', 'jornada_id', 'examen_id', 'orden', 'uuid', 'token_verificacion'];

    private array $nombres = [];

    public static function tabla(?string $tabla, int $cuantos = 1): string
    {
        return self::TABLAS[$tabla][$cuantos === 1 ? 0 : 1] ?? (string) $tabla;
    }

    public function campo(string $campo): string
    {
        return self::CAMPOS[$campo] ?? Str::ucfirst(str_replace('_', ' ', preg_replace('/_(id|at)$/', '', $campo)));
    }

    public function valor(string $campo, mixed $valor): string
    {
        if ($valor === null || $valor === '' || $valor === []) {
            return '(vacío)';
        }
        if (is_bool($valor)) {
            return $valor ? 'Sí' : 'No';
        }
        if (is_array($valor)) {
            return json_encode($valor, JSON_UNESCAPED_UNICODE);
        }
        if (is_numeric($valor)) {
            if ($liga = self::LIGAS[$campo] ?? (str_ends_with($campo, '_por') ? ['users', 'name'] : null)) {
                return $this->nombre($liga, (int) $valor);
            }

            return in_array($campo, self::DINERO, true) ? '$'.number_format((float) $valor, 2) : (string) $valor;
        }
        // Las marcas de tiempo del sistema estan en UTC; las fechas que captura el usuario, en hora local
        if (is_string($valor) && preg_match('/^\d{4}-\d\d-\d\d([T ]\d\d:\d\d)?/', $valor, $m)) {
            $fecha = Carbon::parse($valor);
            if (str_ends_with($campo, '_at')) {
                $fecha->setTimezone(config('app.local_timezone'));
            }

            return $fecha->format(isset($m[1]) ? 'd/m/Y H:i' : 'd/m/Y');
        }

        return (string) $valor;
    }

    private function nombre(array $liga, int $id): string
    {
        [$tabla, $columna] = $liga;

        return $this->nombres[$tabla][$id] ??= (string) (DB::table($tabla)->where('id', $id)->value($columna) ?? "#{$id} (ya no existe)");
    }

    /** @return list<array{campo: string, antes: ?string, ahora: ?string}> */
    public function cambios(Bitacora $b): array
    {
        $antes = $b->antes ?? [];
        $despues = $b->despues ?? [];
        $campos = array_keys($antes + $despues);
        if ($b->accion !== 'modificar') {
            $campos = array_diff($campos, self::INTERNOS);
        }

        return array_values(array_map(fn ($c) => [
            'campo' => $this->campo($c),
            'antes' => $b->accion === 'crear' ? null : $this->valor($c, $antes[$c] ?? null),
            'ahora' => $b->accion === 'eliminar' ? null : $this->valor($c, $despues[$c] ?? null),
        ], $campos));
    }

    /** "Creó 1 orden y 2 resultados. Modificó 1 paciente" a partir de filas [accion, tabla, cuantos]. */
    public static function resumen(iterable $conteos): string
    {
        return collect($conteos)->groupBy('accion')
            ->map(fn ($g, $accion) => self::ACCIONES[$accion].' '.$g->map(fn ($c) => $c->cuantos.' '.self::tabla($c->tabla, (int) $c->cuantos))->join(', ', ' y '))
            ->join('. ');
    }
}
