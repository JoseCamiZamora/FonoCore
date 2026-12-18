<?php

namespace App\Support\Usuarios;

use App\Enums\Permiso;
use App\Enums\Rol;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Limpieza y reglas de nombre, correo, roles y empresa de un usuario (HC-F1-03).
 * Reglas de roles: uno o varios; el rol Empresa va solo y exige una empresa activa.
 */
final class DatosUsuario
{
    /**
     * @param  array<string, mixed>  $datos
     * @return array{name: string, email: string, roles: list<string>, empresa_id: int|null}
     */
    public static function normalizar(array $datos): array
    {
        $roles = is_array($datos['roles'] ?? null) ? $datos['roles'] : [];
        $empresa = $datos['empresa_id'] ?? null;

        return [
            'name' => trim((string) preg_replace('/\s+/u', ' ', (string) ($datos['name'] ?? ''))),
            'email' => mb_strtolower(trim((string) ($datos['email'] ?? ''))),
            'roles' => array_values(array_unique(array_map('strval', $roles))),
            'empresa_id' => is_numeric($empresa) ? (int) $empresa : null,
        ];
    }

    /**
     * @param  list<string>  $roles  roles elegidos (ya normalizados)
     * @return array<string, list<mixed>>
     */
    public static function reglas(array $roles, ?User $ignorar = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:255', Rule::unique('users', 'email')->ignore($ignorar)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::enum(Rol::class)],
            'empresa_id' => in_array(Rol::Empresa->value, $roles, true)
                ? ['required', 'integer', Rule::exists('empresas', 'id')->where('activo', true)]
                : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(): array
    {
        return [
            'roles.required' => 'Elija al menos un rol.',
            'empresa_id.required' => 'Elija la empresa del usuario del portal.',
            'empresa_id.prohibited' => 'Solo los usuarios con rol Empresa llevan empresa.',
            'empresa_id.exists' => 'La empresa no existe o está inactiva.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function atributos(): array
    {
        return ['name' => 'nombre', 'email' => 'correo', 'roles' => 'roles', 'empresa_id' => 'empresa'];
    }

    /**
     * El rol Empresa no se combina con otros (el portal no puede ver nada interno).
     *
     * @param  list<string>  $roles
     */
    public static function empresaCombinada(array $roles): bool
    {
        return in_array(Rol::Empresa->value, $roles, true) && count($roles) > 1;
    }

    /**
     * Si alguno de los roles da el permiso (según la matriz de Rol::permisos()).
     *
     * @param  list<string>  $roles
     */
    public static function otorgan(array $roles, Permiso $permiso): bool
    {
        foreach ($roles as $rol) {
            if (in_array($permiso, Rol::tryFrom($rol)?->permisos() ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Roles para el formulario: valor => [etiqueta, ayuda]. Las pantallas no usan el enum Rol.
     *
     * @return array<string, array{etiqueta: string, ayuda: string}>
     */
    public static function opcionesDeRoles(): array
    {
        $ayudas = [
            Rol::SuperAdmin->value => 'Configuración, usuarios, catálogos y auditoría. No ve la historia clínica.',
            Rol::Registrador->value => 'Registra pacientes, empresas y órdenes, y agenda.',
            Rol::Profesional->value => 'Única que ve, diligencia y cierra la historia clínica.',
            Rol::Empresa->value => 'Portal de certificados. Va solo: no se combina con otros roles.',
        ];

        $opciones = [];
        foreach (Rol::cases() as $rol) {
            $opciones[$rol->value] = ['etiqueta' => $rol->etiqueta(), 'ayuda' => $ayudas[$rol->value]];
        }

        return $opciones;
    }

    public static function etiquetaDeRol(string $rol): string
    {
        return Rol::tryFrom($rol)?->etiqueta() ?? $rol;
    }

    public static function rolEmpresa(): string
    {
        return Rol::Empresa->value;
    }
}
