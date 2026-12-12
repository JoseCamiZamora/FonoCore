<?php

namespace App\Actions\Admin\Usuarios;

use App\Models\User;
use App\Notifications\BienvenidaUsuario;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;
use LogicException;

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

        $broker = Password::broker('bienvenida');

        if (! $broker instanceof PasswordBroker) {
            throw new LogicException('El broker "bienvenida" debe ser un PasswordBroker de Laravel.');
        }

        $token = $broker->createToken($usuario);
        $usuario->notify(new BienvenidaUsuario($token));

        return true;
    }
}
