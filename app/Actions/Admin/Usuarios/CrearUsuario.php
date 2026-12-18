<?php

namespace App\Actions\Admin\Usuarios;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea un usuario con sus roles y la contraseña que le pone el Super admin (decisión del 18 dic 2026:
 * no se envía correo de bienvenida). La persona puede cambiarla luego en Ajustes → Contraseña.
 */
class CrearUsuario extends GuardarUsuario
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(array $datos): User
    {
        $limpios = $this->validar($datos, null, contrasenaObligatoria: true);

        return DB::transaction(function () use ($limpios) {
            $usuario = new User([
                'name' => $limpios['name'],
                'email' => $limpios['email'],
                'password' => $limpios['password'],
            ]);
            $usuario->empresa_id = $limpios['empresa_id'];
            $usuario->email_verified_at = now();
            $usuario->save();
            $usuario->syncRoles($limpios['roles']);

            return $usuario;
        });
    }
}
