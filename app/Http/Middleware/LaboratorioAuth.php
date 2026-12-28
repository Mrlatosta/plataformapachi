<?php

namespace App\Http\Middleware;

use App\Models\Laboratorio;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Portal de laboratorios (maquila). Al desactivar un laboratorio pierde el acceso de inmediato. */
class LaboratorioAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = session('laboratorio_id');

        if (! $id || ! Laboratorio::whereKey($id)->where('activo', true)->whereNotNull('usuario')->exists()) {
            session()->forget(['laboratorio_id', 'laboratorio_nombre']);

            return redirect()->route('laboratorio.login');
        }

        return $next($request);
    }
}
