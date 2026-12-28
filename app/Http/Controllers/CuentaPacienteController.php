<?php

namespace App\Http\Controllers;

use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Reporte;
use App\Services\CuentaPaciente;
use App\Services\ReportePdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Ticket 7: cuentas de pacientes que acumulan tickets sin pagar.
 * Recepcion cobra y marca adeudos; quitar un adeudo o anular un abono es del administrador.
 */
class CuentaPacienteController extends Controller
{
    public function page()
    {
        return Inertia::render('Cuentas/Index', ['pacientes' => CuentaPaciente::conSaldo()]);
    }

    public function show(int $id)
    {
        $paciente = Paciente::findOrFail($id);

        return Inertia::render('Cuentas/Show', [
            'paciente' => $paciente->only(['id', 'nombre', 'telefono', 'email']),
            'cuenta' => CuentaPaciente::estado($paciente),
        ]);
    }

    public function abonar(Request $request, int $id)
    {
        $datos = $request->validate([
            'monto' => 'required|numeric|min:0.01|max:9999999',
            'reporte_id' => 'nullable|integer',
        ], ['monto.*' => 'Escribe cuánto abona, mayor que 0']);

        CuentaPaciente::abonar(Paciente::findOrFail($id), (float) $datos['monto'], $datos['reporte_id'] ?? null, $request->user());

        return back();
    }

    /** Marca una orden ya guardada (por ejemplo, una deuda anterior al sistema). */
    public function marcar(int $orden)
    {
        Reporte::whereNull('laboratorio_id')->whereNotNull('paciente_id')->findOrFail($orden)->update(['queda_a_deber' => true]);

        return back();
    }

    public function desmarcar(int $orden)
    {
        DB::transaction(function () use ($orden) {
            $reporte = CuentaPaciente::aDeber()->lockForUpdate()->findOrFail($orden);
            if ($reporte->pagos()->exists()) {
                throw ValidationException::withMessages(['orden' => "{$reporte->folio} ya tiene abonos. Anúlalos antes de quitarla de la cuenta."]);
            }
            $reporte->update(['queda_a_deber' => false]);
        });

        return back();
    }

    /** El abono no se borra: queda registrado quien lo anulo. */
    public function anular(Request $request, int $pago)
    {
        Pago::whereNull('anulado_at')
            ->whereIn('reporte_id', CuentaPaciente::aDeber()->select('id'))
            ->findOrFail($pago)
            ->update(['anulado_at' => now(), 'anulado_por' => $request->user()->id]);

        return back();
    }

    public function pdf(int $id)
    {
        $paciente = Paciente::findOrFail($id);
        $pdf = Pdf::loadView('pdf.estado_cuenta_paciente', [
            'paciente' => $paciente,
            'cuenta' => CuentaPaciente::estado($paciente),
        ])->setPaper('letter', 'portrait');
        ReportePdf::numerarPaginas($pdf, 8);

        return $pdf->download('Estado de cuenta - '.Str::slug($paciente->nombre).' - '.now(config('app.local_timezone'))->format('Y-m-d').'.pdf');
    }
}
