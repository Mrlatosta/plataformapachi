<?php

namespace App\Http\Controllers;

use App\Models\Laboratorio;
use App\Models\Reporte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/** Portal del laboratorio cliente: ve solo los pacientes y resultados que el envio. */
class LaboratorioPortalController extends Controller
{
    public function showLogin()
    {
        if (session('laboratorio_id')) {
            return redirect()->route('laboratorio.reportes');
        }

        return Inertia::render('Laboratorio/Login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'usuario' => 'required|string',
            'password' => 'required|string',
        ], [
            'usuario.required' => 'El usuario es obligatorio',
            'password.required' => 'La contraseña es obligatoria',
        ]);

        $laboratorio = Laboratorio::where('usuario', $request->usuario)->where('activo', true)->first();

        if (! $laboratorio?->password || ! Hash::check($request->password, $laboratorio->password)) {
            return back()->withErrors(['usuario' => 'Usuario o contraseña incorrectos']);
        }

        $request->session()->regenerate();
        session(['laboratorio_id' => $laboratorio->id, 'laboratorio_nombre' => $laboratorio->nombre]);

        return redirect()->route('laboratorio.reportes');
    }

    public function logout()
    {
        session()->forget(['laboratorio_id', 'laboratorio_nombre']);

        return redirect()->route('laboratorio.login');
    }

    public function reportes()
    {
        return Inertia::render('Laboratorio/Reportes', [
            'reportes' => MedicoPortalController::listado(Reporte::where('laboratorio_id', session('laboratorio_id'))),
            'laboratorioNombre' => session('laboratorio_nombre'),
        ]);
    }
}
