<?php

namespace App\Actions\Admin\Usuarios;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Crea un usuario con sus roles y le envía el enlace de bienvenida para que cree su contraseña
 * (decisión del 11 dic 2026). Mientras no la cree, su contraseña es aleatoria y nadie la conoce.
 */
class CrearUsuario extends GuardarUsuario
{
    public function __construct(private EnviarEnlaceBienvenida $enviarEnlace) {}

    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(array $datos): User
    {
        $limpios = $this->validar($datos);

        $usuario = DB::transaction(function () use ($limpios) {
            $usuario = new User([
                'name' => $limpios['name'],
                'email' => $limpios['email'],
                'password' => Str::password(64),
            ]);
            $usuario->empresa_id = $limpios['empresa_id'];
            $usuario->save();
            $usuario->syncRoles($limpios['roles']);

            return $usuario;
        });

        ($this->enviarEnlace)($usuario);

        return $usuario;
    }
}
