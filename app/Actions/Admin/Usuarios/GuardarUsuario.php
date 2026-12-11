<?php

namespace App\Actions\Admin\Usuarios;

use App\Enums\Permiso;
use App\Models\User;
use App\Support\Usuarios\DatosUsuario;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Validación común de CrearUsuario y ActualizarUsuario, y la regla de no dejar el sistema
 * sin quien administre usuarios (también la usa CambiarEstadoUsuario).
 */
abstract class GuardarUsuario
{
    /**
     * @param  array<string, mixed>  $datos
     * @return array{name: string, email: string, roles: list<string>, empresa_id: int|null}
     *
     * @throws ValidationException
     */
    protected function validar(array $datos, ?User $usuario = null): array
    {
        $limpios = DatosUsuario::normalizar($datos);

        $validador = Validator::make(
            $limpios,
            DatosUsuario::reglas($limpios['roles'], $usuario),
            DatosUsuario::mensajes(),
            DatosUsuario::atributos(),
        );

        $validador->after(function ($validador) use ($limpios) {
            if (DatosUsuario::empresaCombinada($limpios['roles'])) {
                $validador->errors()->add('roles', 'El rol Empresa va solo: no se combina con otros roles.');
            }
        });

        $validador->validate();

        return $limpios;
    }

    /**
     * Falla si, tras el cambio, ningún usuario activo podría administrar usuarios: el sistema
     * quedaría sin quien cree o reactive cuentas. Se mide por el permiso, no por el nombre del rol.
     *
     * @param  bool  $loConservara  si $usuario seguirá activo y con el permiso después del cambio
     *
     * @throws ValidationException
     */
    public static function exigirOtroAdministrador(User $usuario, bool $loConservara, string $campo): void
    {
        $permiso = Permiso::GestionarUsuarios->value;

        if ($loConservara || ! $usuario->activo || ! $usuario->hasPermissionTo($permiso)) {
            return;
        }

        $hayOtro = User::permission($permiso)
            ->activos()
            ->whereKeyNot($usuario->id)
            ->lockForUpdate()
            ->exists();

        if (! $hayOtro) {
            throw ValidationException::withMessages([
                $campo => 'Debe quedar al menos un usuario activo que administre usuarios (Super admin).',
            ]);
        }
    }
}
