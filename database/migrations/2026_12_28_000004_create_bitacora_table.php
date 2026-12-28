<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bitacora de auditoria: quien, que y cuando. La escribe la propia base de datos
 * con triggers, asi tambien quedan los cambios masivos, los borrados en cascada,
 * los comandos y lo que se modifique directo en la base (aparece como "sistema").
 *
 * Una tabla nueva necesita su trigger: SELECT bitacora_activar('mi_tabla');
 * BitacoraTest falla si alguna se queda sin el.
 */
return new class extends Migration
{
    public const TABLAS = [
        'cita_estudios', 'citas', 'comisiones', 'cotizacion_estudios', 'cotizaciones', 'estudio_insumos', 'estudios',
        'examen_niveles', 'examenes', 'insumo_movimientos', 'insumos', 'jornada_participantes', 'jornadas',
        'laboratorio_precios', 'laboratorios', 'landing_imagenes', 'landing_promociones', 'landing_publicaciones',
        'medicos', 'pacientes', 'pagos', 'reporte_estudio', 'reportes', 'resultado_examen', 'users',
    ];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE bitacora (
                id bigserial PRIMARY KEY,
                fecha timestamp NOT NULL DEFAULT (clock_timestamp() AT TIME ZONE 'UTC'),
                -- Se copia el nombre: debe leerse igual aunque el usuario cambie o se borre
                actor_tipo varchar(20) NOT NULL,
                actor_id bigint,
                actor_nombre varchar(255),
                ip varchar(45),
                -- Une todo lo que cambio con un mismo clic
                peticion varchar(64) NOT NULL,
                accion varchar(20) NOT NULL,
                tabla varchar(64),
                registro_id bigint,
                reporte_id bigint,
                etiqueta text,
                descripcion text,
                antes jsonb,
                despues jsonb
            );
            CREATE INDEX bitacora_fecha_index ON bitacora (fecha);
            CREATE INDEX bitacora_peticion_index ON bitacora (peticion);
            CREATE INDEX bitacora_reporte_index ON bitacora (reporte_id);
            CREATE INDEX bitacora_registro_index ON bitacora (tabla, registro_id);

            -- Sin contraseñas ni tokens, y sin guardar imagenes completas
            CREATE FUNCTION bitacora_limpiar(fila jsonb) RETURNS jsonb LANGUAGE sql IMMUTABLE AS $$
                SELECT coalesce(jsonb_object_agg(key, CASE
                    WHEN key IN ('password', 'token_verificacion') AND value <> 'null'::jsonb THEN '"(oculto)"'::jsonb
                    WHEN key IN ('logo', 'datos') AND value <> 'null'::jsonb THEN '"(imagen)"'::jsonb
                    ELSE value END), '{}'::jsonb)
                FROM jsonb_each(fila)
                WHERE key NOT IN ('created_at', 'updated_at', 'remember_token', 'nombre_busqueda')
            $$;

            CREATE FUNCTION bitacora_registrar() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                ctx jsonb := nullif(current_setting('bitacora.contexto', true), '')::jsonb;
                vieja jsonb := CASE WHEN TG_OP <> 'INSERT' THEN to_jsonb(OLD) END;
                nueva jsonb := CASE WHEN TG_OP <> 'DELETE' THEN to_jsonb(NEW) END;
                fila jsonb := coalesce(nueva, vieja);
                a jsonb;
                d jsonb;
                nombre text;
                orden bigint;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    -- Se comparan los valores reales y despues se ocultan los delicados
                    SELECT jsonb_object_agg(v.key, v.value), jsonb_object_agg(v.key, nueva -> v.key) INTO a, d
                    FROM jsonb_each(vieja) v WHERE v.value IS DISTINCT FROM nueva -> v.key;
                    a := bitacora_limpiar(coalesce(a, '{}'));
                    d := bitacora_limpiar(coalesce(d, '{}'));
                    IF d = '{}'::jsonb THEN
                        RETURN NULL;
                    END IF;
                ELSIF TG_OP = 'INSERT' THEN
                    d := jsonb_strip_nulls(bitacora_limpiar(nueva)) - 'id';
                ELSE
                    a := jsonb_strip_nulls(bitacora_limpiar(vieja)) - 'id';
                END IF;

                -- Nombre legible, para que se entienda aunque despues se borre el registro
                nombre := CASE WHEN TG_TABLE_NAME = 'reportes' THEN concat_ws(' · ', fila ->> 'folio', fila ->> 'nombre_cliente')
                    ELSE coalesce(fila ->> 'folio', fila ->> 'nombre_examen', fila ->> 'nombre', fila ->> 'name', fila ->> 'titulo') END;
                IF nombre IS NULL AND fila ->> 'examen_id' IS NOT NULL THEN
                    SELECT e.nombre_examen INTO nombre FROM examenes e WHERE e.id = (fila ->> 'examen_id')::bigint;
                ELSIF nombre IS NULL AND fila ->> 'insumo_id' IS NOT NULL THEN
                    SELECT i.nombre INTO nombre FROM insumos i WHERE i.id = (fila ->> 'insumo_id')::bigint;
                ELSIF nombre IS NULL AND fila ->> 'estudio_id' IS NOT NULL THEN
                    SELECT e.nombre INTO nombre FROM estudios e WHERE e.id = (fila ->> 'estudio_id')::bigint;
                END IF;

                orden := CASE WHEN TG_TABLE_NAME = 'reportes' THEN (fila ->> 'id')::bigint ELSE (fila ->> 'reporte_id')::bigint END;
                IF orden IS NULL AND fila ->> 'reporte_estudio_id' IS NOT NULL THEN
                    SELECT re.reporte_id INTO orden FROM reporte_estudio re WHERE re.id = (fila ->> 'reporte_estudio_id')::bigint;
                END IF;

                INSERT INTO bitacora (actor_tipo, actor_id, actor_nombre, ip, peticion, accion, tabla, registro_id, reporte_id, etiqueta, antes, despues)
                VALUES (
                    coalesce(ctx ->> 'tipo', 'sistema'), (ctx ->> 'id')::bigint, ctx ->> 'nombre', ctx ->> 'ip',
                    coalesce(ctx ->> 'peticion', 'tx-' || txid_current()),
                    CASE TG_OP WHEN 'INSERT' THEN 'crear' WHEN 'UPDATE' THEN 'modificar' ELSE 'eliminar' END,
                    TG_TABLE_NAME, (fila ->> 'id')::bigint, orden, nombre, a, d
                );

                RETURN NULL;
            END $$;

            CREATE FUNCTION bitacora_activar(nombre_tabla text) RETURNS void LANGUAGE plpgsql AS $$
            BEGIN
                EXECUTE format('CREATE TRIGGER bitacora_cambios AFTER INSERT OR UPDATE OR DELETE ON %I FOR EACH ROW EXECUTE FUNCTION bitacora_registrar()', nombre_tabla);
            END $$;

            -- Lo escrito no se edita ni se borra desde el sistema
            CREATE FUNCTION bitacora_proteger() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'La bitacora no se puede modificar ni borrar';
            END $$;
            CREATE TRIGGER bitacora_protegida BEFORE UPDATE OR DELETE OR TRUNCATE ON bitacora
                FOR EACH STATEMENT EXECUTE FUNCTION bitacora_proteger();
        SQL);

        foreach (self::TABLAS as $tabla) {
            DB::select('SELECT bitacora_activar(?)', [$tabla]);
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP FUNCTION bitacora_registrar() CASCADE;
            DROP FUNCTION bitacora_activar(text);
            DROP TABLE bitacora;
            DROP FUNCTION bitacora_proteger();
            DROP FUNCTION bitacora_limpiar(jsonb);
        SQL);
    }
};
