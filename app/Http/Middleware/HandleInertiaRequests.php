<?php

namespace App\Http\Middleware;

use App\Services\Repeticiones;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $usuario = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $usuario ? [
                    'id' => $usuario->id,
                    'name' => $usuario->name,
                    'email' => $usuario->email,
                    'email_verified_at' => $usuario->email_verified_at,
                    'rol' => $usuario->rol ?: 'admin',
                ] : null,
                // T6: que opciones mostrar; la seguridad real esta en el middleware 'rol'
                'permisos' => $usuario?->permisos() ?? [],
            ],
            // Aviso de la campana; si falla no debe tirar el resto del panel
            'repeticionesPendientes' => fn () => $usuario ? rescue(fn () => Repeticiones::porContactar(), 0) : 0,
        ];
    }
}
