<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Cotizacion;
use App\Models\CotizacionEstudio;
use App\Models\Estudio;
use App\Services\ReportePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Barryvdh\DomPDF\Facade\Pdf;

class CotizacionController extends Controller
{
    /**
     * Listar todas las cotizaciones
     */
    public function index()
    {
        $cotizaciones = Cotizacion::with(['estudios.estudio', 'paciente'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($cotizaciones);
    }

    /**
     * Obtener una cotización por ID
     */
    public function show($id)
    {
        $cotizacion = Cotizacion::with(['estudios.estudio.examenes', 'paciente'])->findOrFail($id);
        return response()->json($cotizacion);
    }

    /**
     * Guardar una nueva cotización en la BD
     */
    public function store(Request $request)
    {
        $validated = $this->validar($request);

        // T6: Recepción cotiza con los precios del catálogo y sin descuento
        if (! $request->user()->esAdmin()) {
            $catalogo = \App\Models\Estudio::whereIn('id', collect($validated['estudios'])->pluck('id'))->pluck('precio', 'id');
            $validated['estudios'] = collect($validated['estudios'])
                ->map(fn ($estudio) => [...$estudio, 'precio' => (float) ($catalogo[$estudio['id']] ?? 0)])
                ->all();
            $validated['descuento'] = 0;
        }

        try {
            $cotizacion = DB::transaction(function () use ($validated) {
                // Crear cotización
                $cotizacion = Cotizacion::create([
                    ...$this->datosConTotales($validated),
                    'folio' => Cotizacion::generarFolio(),
                    'estado' => 'pendiente_pago',
                ]);

                // Guardar estudios de la cotización
                foreach ($validated['estudios'] as $estudio) {
                    CotizacionEstudio::create([
                        'cotizacion_id' => $cotizacion->id,
                        'estudio_id' => $estudio['id'],
                        'precio' => $estudio['precio'],
                        'cantidad' => $estudio['cantidad'],
                        'descripcion' => $estudio['descripcion'] ?? null,
                    ]);
                }

                return $cotizacion;
            });

            // Cargar relaciones para la respuesta
            $cotizacion->load('estudios.estudio.examenes', 'paciente');

            return response()->json([
                'message' => 'Cotización guardada exitosamente',
                'cotizacion' => $cotizacion,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Error al guardar cotización', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'payload' => $request->all(),
            ]);

            return response()->json([
                'message' => 'No se pudo guardar la cotización. Verifica que la base de datos esté actualizada e intenta de nuevo.',
            ], 500);
        }
    }

    /**
     * Editar una cotización. Una vez pagada ya no se puede modificar.
     */
    public function update(Request $request, $id)
    {
        $validated = $this->validar($request);

        return DB::transaction(function () use ($request, $validated, $id) {
            // Bloqueada mientras se guarda, por si otra persona la marca como pagada a la vez
            $cotizacion = Cotizacion::lockForUpdate()->findOrFail($id);

            if ($cotizacion->estado !== 'pendiente_pago') {
                return response()->json([
                    'message' => "La cotización {$cotizacion->folio} ya está pagada y no se puede editar.",
                ], 409);
            }

            $guardados = $cotizacion->estudios()->get()->keyBy('estudio_id');

            // T6: Recepción no cambia precios ni descuento. Se conserva lo que ya tenía la
            // cotización (pudo ponerlo el administrador); lo agregado va a precio de catálogo.
            if (! $request->user()->esAdmin()) {
                $catalogo = Estudio::whereIn('id', collect($validated['estudios'])->pluck('id'))->pluck('precio', 'id');
                $validated['estudios'] = collect($validated['estudios'])
                    ->map(fn ($estudio) => [
                        ...$estudio,
                        'precio' => (float) ($guardados->get($estudio['id'])?->precio ?? $catalogo[$estudio['id']] ?? 0),
                    ])
                    ->all();
                $validated['descuento'] = (float) $cotizacion->descuento;
            }

            $cotizacion->update($this->datosConTotales($validated));

            // Se actualizan los renglones existentes para que la bitácora muestre solo lo que cambió
            $conservados = [];
            foreach ($validated['estudios'] as $estudio) {
                $renglon = $guardados->pull($estudio['id']) ?? $cotizacion->estudios()->make(['estudio_id' => $estudio['id']]);
                $renglon->fill([
                    'precio' => $estudio['precio'],
                    'cantidad' => $estudio['cantidad'],
                    'descripcion' => $estudio['descripcion'] ?? null,
                ])->save();
                $conservados[] = $renglon->id;
            }
            $cotizacion->estudios()->whereNotIn('id', $conservados)->delete();

            return response()->json([
                'message' => 'Cotización actualizada',
                'cotizacion' => $cotizacion->load('estudios.estudio.examenes', 'paciente'),
            ]);
        });
    }

    /**
     * Reglas comunes de alta y edición
     */
    private function validar(Request $request): array
    {
        return $request->validate([
            'paciente_id' => 'nullable|integer|exists:pacientes,id',
            'cliente.nombre' => 'required|string|max:255',
            'cliente.email' => 'nullable|email|max:255',
            'cliente.telefono' => 'nullable|string|max:20',
            'cliente.direccion' => 'nullable|string|max:500',
            'fecha_cotizacion' => 'required|date',
            'vigencia' => 'nullable|integer|min:1',
            'estudios' => 'required|array|min:1',
            'estudios.*.id' => 'required|integer|exists:estudios,id',
            'estudios.*.nombre' => 'required|string',
            'estudios.*.precio' => 'required|numeric|min:0',
            'estudios.*.cantidad' => 'required|integer|min:1',
            'estudios.*.descripcion' => 'nullable|string',
            'estudios.*.examenes' => 'nullable|array',
            'estudios.*.examenes.*.nombre_examen' => 'nullable|string',
            'descuento' => 'nullable|numeric|min:0|max:100',
            'aplica_iva' => 'nullable|boolean',
            'notas' => 'nullable|string|max:1000',
        ], [
            'cliente.nombre.required' => 'El nombre del cliente es obligatorio',
            'fecha_cotizacion.required' => 'La fecha de cotización es obligatoria',
            'estudios.required' => 'Debe agregar al menos un estudio',
            'estudios.min' => 'Debe agregar al menos un estudio',
            'estudios.*.precio.required' => 'Cada estudio debe tener un precio',
            'estudios.*.precio.min' => 'El precio debe ser mayor o igual a 0',
            'estudios.*.cantidad.required' => 'Cada estudio debe tener una cantidad',
            'estudios.*.cantidad.min' => 'La cantidad debe ser al menos 1',
        ]);
    }

    /**
     * Columnas de la cotización con sus totales ya calculados
     */
    private function datosConTotales(array $validated): array
    {
        // Calcular totales
        $subtotal = 0;
        foreach ($validated['estudios'] as $estudio) {
            $subtotal += $estudio['precio'] * $estudio['cantidad'];
        }

        $descuento = $validated['descuento'] ?? 0;
        $monto_descuento = $subtotal * ($descuento / 100);
        $base_gravable = $subtotal - $monto_descuento;

        $aplica_iva = filter_var($validated['aplica_iva'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $iva = $aplica_iva ? round($base_gravable * (config('facturacion.iva') / 100), 2) : 0;
        $total = round($base_gravable + $iva, 2);

        return [
            'paciente_id' => $validated['paciente_id'] ?? null,
            'nombre_cliente' => $validated['cliente']['nombre'],
            'email' => $validated['cliente']['email'] ?? null,
            'telefono' => $validated['cliente']['telefono'] ?? null,
            'direccion' => $validated['cliente']['direccion'] ?? null,
            'fecha_cotizacion' => $validated['fecha_cotizacion'],
            'vigencia' => $validated['vigencia'] ?? 30,
            'descuento' => $descuento,
            'aplica_iva' => $aplica_iva,
            'subtotal' => $subtotal,
            'iva' => $iva,
            'total' => $total,
            'notas' => $validated['notas'] ?? null,
        ];
    }

    /**
     * Actualizar el estado de una cotización
     */
    public function actualizarEstado(Request $request, $id)
    {
        $validated = $request->validate([
            'estado' => 'required|in:pendiente_pago,pendiente_captura,completada',
        ]);

        $cotizacion = Cotizacion::findOrFail($id);
        $cotizacion->update(['estado' => $validated['estado']]);

        return response()->json([
            'message' => 'Estado actualizado correctamente',
            'cotizacion' => $cotizacion->load('estudios.estudio', 'paciente'),
        ]);
    }

    /**
     * Eliminar una cotización
     */
    public function destroy($id)
    {
        $cotizacion = Cotizacion::findOrFail($id);
        $cotizacion->delete();

        return response()->json(['message' => 'Cotización eliminada correctamente']);
    }

    /**
     * Generar PDF de una cotización guardada
     */
    public function generarPDF($id)
    {
        $cotizacion = Cotizacion::with('estudios.estudio.examenes')->findOrFail($id);

        $estudios = $cotizacion->estudios->map(function ($ce) {
            return [
                'id' => $ce->estudio_id,
                'nombre' => $ce->estudio->nombre,
                'precio' => $ce->precio,
                'cantidad' => $ce->cantidad,
                'descripcion' => $ce->descripcion,
                'metodo' => $ce->estudio->metodo,
                'tiempo_entrega' => $ce->estudio->tiempo_entrega,
                'examenes' => $ce->estudio->examenes ? $ce->estudio->examenes->map(function ($ex) {
                    return ['nombre_examen' => $ex->nombre_examen];
                })->toArray() : [],
            ];
        })->toArray();

        $monto_descuento = $cotizacion->subtotal * ($cotizacion->descuento / 100);

        $data = [
            'fecha_cotizacion' => $cotizacion->fecha_cotizacion->format('Y-m-d'),
            'vigencia' => $cotizacion->vigencia,
            'cliente' => [
                'nombre' => $cotizacion->nombre_cliente,
                'email' => $cotizacion->email,
                'telefono' => $cotizacion->telefono,
                'direccion' => $cotizacion->direccion,
            ],
            'estudios' => $estudios,
            'subtotal' => $cotizacion->subtotal,
            'descuento' => $cotizacion->descuento,
            'monto_descuento' => $monto_descuento,
            'aplica_iva' => (bool) $cotizacion->aplica_iva,
            'porcentaje_iva' => (float) config('facturacion.iva'),
            'iva' => $cotizacion->iva,
            'total' => $cotizacion->total,
            'notas' => $cotizacion->notas ?? '',
            'folio' => $cotizacion->folio,
        ];

        $pdf = Pdf::loadView('pdf.cotizacion_biolab', $data)
            ->setPaper('letter', 'portrait');

        ReportePdf::numerarPaginas($pdf);

        return $pdf->download("cotizacion-{$cotizacion->folio}.pdf");
    }
}
