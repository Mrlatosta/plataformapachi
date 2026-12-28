<?php

namespace App\Http\Controllers;

use App\Models\ReporteEstudio;
use App\Services\Repeticiones;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Recordatorio de repeticion de estudios. */
class RepeticionController extends Controller
{
    public function page()
    {
        $hoy = Repeticiones::hoy();

        $filas = Repeticiones::pendientes()
            ->with(['estudio:id,nombre', 'reporte.paciente', 'reporte.laboratorio'])
            ->orderBy('repetir_el')
            ->orderBy('id')
            ->get()
            ->map(function (ReporteEstudio $re) use ($hoy) {
                $r = $re->reporte;
                $dias = (int) round($hoy->diffInDays($re->repetir_el->copy()->shiftTimezone($hoy->timezone), false));

                return [
                    'id' => $re->id,
                    'reporte_id' => $r->id,
                    'folio' => $r->folio,
                    'paciente_id' => $r->paciente_id,
                    'paciente' => $r->nombre_cliente,
                    // Paciente de maquila: el contacto es el laboratorio que lo envio
                    'laboratorio' => $r->laboratorio?->nombre,
                    'telefono' => $r->laboratorio ? $r->laboratorio->telefono : $r->paciente?->telefono,
                    'email' => $r->laboratorio ? $r->laboratorio->email : ($r->paciente?->email ?: $r->email),
                    'estudio' => $re->estudio?->nombre,
                    'ultima_toma' => $r->toma_muestra,
                    'repetir_el' => $re->repetir_el->format('Y-m-d'),
                    'dias' => $dias,
                    'situacion' => $dias <= 0 ? 'vencido' : ($dias <= Repeticiones::DIAS_PROXIMOS ? 'proximo' : 'despues'),
                    'contactado_at' => $re->repetir_contactado_at,
                ];
            });

        return Inertia::render('Repeticiones/Index', ['filas' => $filas]);
    }

    public function contactado(Request $request, int $id)
    {
        $contactado = $request->validate(['contactado' => 'required|boolean'])['contactado'];

        ReporteEstudio::whereNotNull('repetir_el')->findOrFail($id)->update([
            'repetir_contactado_at' => $contactado ? now() : null,
            'repetir_contactado_por' => $contactado ? $request->user()->id : null,
        ]);

        return back();
    }
}
