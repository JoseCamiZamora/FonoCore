<?php

namespace App\Enums;

use App\Models\User;

/**
 * Áreas de la aplicación (grupos de rutas de routes/web.php, plan §3.3).
 * Cada área se abre con cualquiera de sus permisos; nunca por el nombre del rol.
 */
enum Area: string
{
    case Interna = 'interna';
    case Administracion = 'admin';
    case Portal = 'portal';

    /**
     * Permisos que abren el área (basta con uno).
     *
     * @return list<Permiso>
     */
    public function permisos(): array
    {
        return match ($this) {
            self::Interna => [
                Permiso::VerPacientes,
                Permiso::VerAgenda,
                Permiso::VerHistoriaClinica,
            ],
            self::Administracion => [
                Permiso::GestionarUsuarios,
                Permiso::GestionarCatalogos,
                Permiso::VerAuditoria,
            ],
            self::Portal => [
                Permiso::DescargarCertificadosPropios,
            ],
        };
    }

    /**
     * Middleware de spatie que protege el grupo de rutas: "permission:a|b|c".
     */
    public function middleware(): string
    {
        return 'permission:'.implode('|', $this->valoresDePermisos());
    }

    /**
     * Nombre de la ruta de inicio del área.
     */
    public function rutaInicio(): string
    {
        return match ($this) {
            self::Interna => 'inicio',
            self::Administracion => 'admin.inicio',
            self::Portal => 'portal.inicio',
        };
    }

    public function permiteA(User $usuario): bool
    {
        return $usuario->canAny($this->valoresDePermisos());
    }

    /**
     * Primera área a la que el usuario tiene acceso, o null si no tiene ninguna.
     */
    public static function paraUsuario(User $usuario): ?self
    {
        foreach (self::cases() as $area) {
            if ($area->permiteA($usuario)) {
                return $area;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function valoresDePermisos(): array
    {
        return array_map(fn (Permiso $permiso) => $permiso->value, $this->permisos());
    }
}
