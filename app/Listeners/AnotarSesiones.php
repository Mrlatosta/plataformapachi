<?php

namespace App\Listeners;

use App\Services\RegistroBitacora;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/** Entradas, salidas e intentos fallidos del panel (Laravel lo detecta solo). */
class AnotarSesiones
{
    public function handleLogin(Login $evento): void
    {
        RegistroBitacora::anotar('sesion', 'Inició sesión', null, RegistroBitacora::actor($evento->user));
    }

    public function handleLogout(Logout $evento): void
    {
        if ($evento->user) {
            RegistroBitacora::anotar('sesion', 'Cerró sesión', null, RegistroBitacora::actor($evento->user));
        }
    }

    public function handleFailed(Failed $evento): void
    {
        RegistroBitacora::anotar('sesion', 'Intento fallido de entrar al panel con «'.mb_substr((string) ($evento->credentials['email'] ?? ''), 0, 100).'»');
    }
}
