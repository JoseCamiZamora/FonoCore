<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Equipo;
use App\Models\User;

/**
 * Audiómetros (HC-F3-03): los administra quien tiene "equipos.gestionar" (Super admin). La profesional elige uno
 * activo al diligenciar la historia (ExamenPolicy::diligenciar), sin administrarlos. Desactivar y reactivar exige
 * además "inactivos.gestionar". Borrar: nunca.
 */
class EquipoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarEquipos->value);
    }

    public function view(User $usuario, Equipo $equipo): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario);
    }

    public function update(User $usuario, Equipo $equipo): bool
    {
        return $this->viewAny($usuario);
    }

    public function cambiarEstado(User $usuario, Equipo $equipo): bool
    {
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarInactivos->value);
    }

    public function delete(User $usuario, Equipo $equipo): bool
    {
        return false;
    }

    public function restore(User $usuario, Equipo $equipo): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Equipo $equipo): bool
    {
        return false;
    }
}
