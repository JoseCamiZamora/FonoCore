<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\User;

/**
 * Administración de usuarios (plan §3.3). Solo quien tiene "usuarios.gestionar" (Super admin)
 * los consulta, crea y edita. No hay registro público.
 *
 * Los usuarios nunca se borran, ni por el Super admin ni por sí mismos: firman historias clínicas
 * y aparecen en la auditoría. Se desactivan (HC-F1-03): ver, editar y cambiar el estado de un
 * usuario inactivo exige además "inactivos.gestionar".
 */
class UserPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarUsuarios->value);
    }

    public function view(User $usuario, User $otro): bool
    {
        return $this->viewAny($usuario) && ($otro->activo || $this->gestionaInactivos($usuario));
    }

    public function create(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarUsuarios->value);
    }

    public function update(User $usuario, User $otro): bool
    {
        return $this->view($usuario, $otro);
    }

    public function cambiarEstado(User $usuario, User $otro): bool
    {
        return $this->viewAny($usuario) && $this->gestionaInactivos($usuario);
    }

    public function delete(User $usuario, User $otro): bool
    {
        return false;
    }

    public function restore(User $usuario, User $otro): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, User $otro): bool
    {
        return false;
    }

    private function gestionaInactivos(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarInactivos->value);
    }
}
