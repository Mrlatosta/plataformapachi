<?php

namespace App\Http\Middleware;

use App\Models\Medico;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Portal de medicos. Al desactivar un medico pierde el acceso de inmediato. */
class MedicoAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = session('medico_id');

        if (! $id || ! Medico::whereKey($id)->where('activo', true)->whereNotNull('usuario')->exists()) {
            session()->forget(['medico_id', 'medico_nombre']);

            return redirect()->route('medico.login');
        }

        return $next($request);
    }
}
