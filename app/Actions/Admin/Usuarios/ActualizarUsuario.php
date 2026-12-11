<?php

namespace App\Actions\Admin\Usuarios;

use App\Enums\Permiso;
use App\Models\User;
use App\Support\Usuarios\DatosUsuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edita nombre, correo, roles y empresa de un usuario. No cambia la contraseña ni el estado.
 */
class ActualizarUsuario extends GuardarUsuario
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(User $usuario, array $datos): User
    {
        $limpios = $this->validar($datos, $usuario);

        return DB::transaction(function () use ($usuario, $limpios) {
            self::exigirOtroAdministrador($usuario, DatosUsuario::otorgan($limpios['roles'], Permiso::GestionarUsuarios), 'roles');

            $usuario->fill(['name' => $limpios['name'], 'email' => $limpios['email']]);
            $usuario->empresa_id = $limpios['empresa_id'];
            $usuario->save();
            $usuario->syncRoles($limpios['roles']);

            return $usuario;
        });
    }
}
