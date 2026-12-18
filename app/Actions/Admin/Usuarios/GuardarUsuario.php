<?php

namespace App\Actions\Admin\Usuarios;

use App\Enums\Permiso;
use App\Models\User;
use App\Support\Usuarios\DatosUsuario;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Validación común de CrearUsuario y ActualizarUsuario, y la regla de no dejar el sistema
 * sin quien administre usuarios (también la usa CambiarEstadoUsuario).
 */
abstract class GuardarUsuario
{
    /**
     * Valida datos y contraseña juntos, para mostrar todos los errores de una vez. La contraseña sigue la
     * política de siempre (Password::defaults()): al crear es obligatoria; al editar, vacía no cambia (null).
     *
     * @param  array<string, mixed>  $datos
     * @return array{name: string, email: string, roles: list<string>, empresa_id: int|null, password: string|null}
     *
     * @throws ValidationException
     */
    protected function validar(array $datos, ?User $usuario, bool $contrasenaObligatoria): array
    {
        $limpios = DatosUsuario::normalizar($datos);
        $contrasena = (string) ($datos['password'] ?? '');
        $cambiaContrasena = $contrasenaObligatoria || $contrasena !== '';

        $reglas = DatosUsuario::reglas($limpios['roles'], $usuario);
        if ($cambiaContrasena) {
            $reglas['password'] = ['required', 'string', 'confirmed', Password::defaults()];
        }

        $validador = Validator::make(
            $limpios + ['password' => $contrasena, 'password_confirmation' => (string) ($datos['password_confirmation'] ?? '')],
            $reglas,
            DatosUsuario::mensajes(),
            DatosUsuario::atributos() + ['password' => 'contraseña'],
        );

        $validador->after(function ($validador) use ($limpios) {
            if (DatosUsuario::empresaCombinada($limpios['roles'])) {
                $validador->errors()->add('roles', 'El rol Empresa va solo: no se combina con otros roles.');
            }
        });

        $validador->validate();

        return $limpios + ['password' => $cambiaContrasena ? $contrasena : null];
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
