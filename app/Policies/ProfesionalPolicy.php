<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Profesional;
use App\Models\User;

/**
 * Profesionales (HC-F1-03): los administra quien tiene "profesionales.gestionar" (Super admin).
 * La firma la ven quien los administra y la propia profesional (para revisar cómo saldrá en la HC).
 * Desactivar y reactivar exige además "inactivos.gestionar". Borrar: nunca.
 */
class ProfesionalPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarProfesionales->value);
    }

    public function view(User $usuario, Profesional $profesional): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario);
    }

    public function update(User $usuario, Profesional $profesional): bool
    {
        return $this->viewAny($usuario);
    }

    public function verFirma(User $usuario, Profesional $profesional): bool
    {
        return $this->viewAny($usuario) || $profesional->usuario_id === $usuario->id;
    }

    public function cambiarEstado(User $usuario, Profesional $profesional): bool
    {
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarInactivos->value);
    }

    public function delete(User $usuario, Profesional $profesional): bool
    {
        return false;
    }

    public function restore(User $usuario, Profesional $profesional): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Profesional $profesional): bool
    {
        return false;
    }
}
