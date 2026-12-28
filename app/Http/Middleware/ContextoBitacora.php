<?php

namespace App\Http\Middleware;

use App\Services\RegistroBitacora;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pasa a la base quien hace la peticion, para que la bitacora lo guarde. */
class ContextoBitacora
{
    public function handle(Request $request, Closure $next): Response
    {
        RegistroBitacora::fijar($request);

        return $next($request);
    }
}
