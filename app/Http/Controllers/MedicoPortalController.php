<?php

namespace App\Http\Controllers;

use App\Models\Medico;
use App\Services\RegistroBitacora;
use App\Models\Paciente;
use App\Models\Reporte;
use App\Services\EvolucionPaciente;
use App\Services\ReportePdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class MedicoPortalController extends Controller
{
    public function showLogin()
    {
        if (session('medico_id')) {
            return redirect()->route('medico.reportes');
        }

        return Inertia::render('Medico/Login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'usuario'  => 'required|string',
            'password' => 'required|string',
        ], [
            'usuario.required'  => 'El usuario es obligatorio',
            'password.required' => 'La contraseña es obligatoria',
        ]);

        $medico = Medico::where('usuario', $request->usuario)
            ->where('activo', true)
            ->first();

        if (!$medico || !Hash::check($request->password, $medico->password)) {
            RegistroBitacora::anotar('sesion', 'Intento fallido de entrar al portal de médicos con «'.mb_substr($request->usuario, 0, 100).'»');

            return back()->withErrors(['usuario' => 'Usuario o contraseña incorrectos']);
        }

        $request->session()->regenerate();
        session(['medico_id' => $medico->id, 'medico_nombre' => $medico->nombre]);
        RegistroBitacora::anotar('sesion', 'Inició sesión', null, ['medico', $medico->id, $medico->nombre]);

        return redirect()->route('medico.reportes');
    }

    public function logout()
    {
        if (session()->has('medico_id')) {
            RegistroBitacora::anotar('sesion', 'Cerró sesión');
        }
        session()->forget(['medico_id', 'medico_nombre']);

        return redirect()->route('medico.login');
    }

    public function reportes()
    {
        return Inertia::render('Medico/Reportes', [
            'reportes' => self::listado(Reporte::where('medico_id', session('medico_id'))),
            'medicoNombre' => session('medico_nombre'),
        ]);
    }

    /**
     * Historial y evolucion del paciente de una orden. Solo cuenta lo que pidio
     * este medico: los estudios solicitados por otros no se muestran.
     */
    public function historial($id)
    {
        $propios = fn () => Reporte::where('medico_id', session('medico_id'));
        $reporte = $propios()->findOrFail($id);

        $reportes = $propios()->with(ReportePdf::RELACIONES)
            ->when(
                $reporte->paciente_id,
                fn ($q) => $q->where('paciente_id', $reporte->paciente_id),
                fn ($q) => $q->whereNull('paciente_id')->where('fecha_nacimiento', $reporte->fecha_nacimiento),
            )
            ->get()
            // Ordenes sin ligar a un paciente: mismo nombre y fecha de nacimiento
            ->filter(fn (Reporte $r) => $r->id === $reporte->id || $reporte->paciente_id
                || ($reporte->fecha_nacimiento
                    && Paciente::normalizarNombre($r->nombre_cliente) === Paciente::normalizarNombre($reporte->nombre_cliente)));

        $reciente = $reportes->sortBy([['toma_muestra', 'desc'], ['id', 'desc']])->first();

        return Inertia::render('Medico/Historial', [
            'paciente' => $reciente->only(['nombre_cliente', 'edad', 'sexo']),
            'evolucion' => EvolucionPaciente::armar($reportes),
            'medicoNombre' => session('medico_nombre'),
        ]);
    }

    /** Ordenes para los portales de medicos y laboratorios, con su estado real. */
    public static function listado(Builder $consulta): Collection
    {
        $reportes = $consulta->with(['estudios.estudio:id,nombre'])
            ->orderByDesc('toma_muestra')
            ->orderByDesc('id')
            ->get();

        $clave = fn (Reporte $r) => $r->paciente_id
            ?: Paciente::normalizarNombre($r->nombre_cliente).'|'.$r->fecha_nacimiento;
        $visitas = $reportes->countBy($clave);

        return $reportes->map(function (Reporte $r) use ($clave, $visitas) {
            $impresos = $r->estudios->filter(fn ($e) => $e->incluir_en_reporte !== false);

            return [
                'id' => $r->id,
                'folio' => $r->folio,
                'nombre_cliente' => $r->nombre_cliente,
                'toma_muestra' => $r->toma_muestra,
                'estudios' => $r->estudios->map(fn ($e) => $e->estudio->nombre ?? '')->values(),
                'visitas' => $visitas[$clave($r)],
                // El PDF del portal solo lleva lo validado
                'listo' => $impresos->contains(fn ($e) => $e->estaValidado()),
                'parcial' => $r->estudios->contains(fn ($e) => ! $e->estaValidado()),
            ];
        })->values();
    }
}
