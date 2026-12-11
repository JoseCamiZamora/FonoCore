<?php

namespace App\Actions\Admin\Usuarios;

use App\Models\User;
use App\Notifications\BienvenidaUsuario;
use Illuminate\Support\Facades\Password;

/**
 * Envía (o reenvía) al usuario el enlace para crear su contraseña. Un enlace nuevo invalida el anterior.
 * No se envía a usuarios inactivos.
 */
class EnviarEnlaceBienvenida
{
    public function __invoke(User $usuario): bool
    {
        if (! $usuario->activo) {
            return false;
        }

        $token = Password::broker('bienvenida')->createToken($usuario);
        $usuario->notify(new BienvenidaUsuario($token));

        return true;
    }
}
