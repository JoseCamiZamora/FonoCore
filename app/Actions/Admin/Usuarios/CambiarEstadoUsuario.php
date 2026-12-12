<?php

namespace App\Actions\Admin\Usuarios;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Activa o desactiva un usuario (plan §4.3). Nunca lo borra: firma historias y aparece en la auditoría.
 * Nadie se desactiva a sí mismo y no se desactiva al último usuario activo que administra usuarios.
 * El usuario desactivado pierde su sesión en la siguiente petición (AsegurarUsuarioActivo).
 */
class CambiarEstadoUsuario
{
    /**
     * @throws ValidationException
     */
    public function __invoke(User $editor, User $usuario, bool $activo): User
    {
        if ($usuario->activo === $activo) {
            return $usuario;
        }

        if (! $activo && $editor->is($usuario)) {
            throw ValidationException::withMessages(['activo' => 'No puede desactivar su propio usuario.']);
        }

        return DB::transaction(function () use ($usuario, $activo) {
            if (! $activo) {
                GuardarUsuario::exigirOtroAdministrador($usuario, false, 'activo');
            }

            $usuario->forceFill(['activo' => $activo])->save();

            return $usuario;
        });
    }
}
