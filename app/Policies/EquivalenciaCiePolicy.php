<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\EquivalenciaCie;
use App\Models\User;

/**
 * Equivalencias CIE-10 → CIE-11 propias (HC-F3-04). Las administra quien administra catálogos (Super admin) en
 * /admin/equivalencias-cie; las aprendidas las crea CerrarExamen. Desactivar y reactivar exige además
 * "inactivos.gestionar". Borrar: nunca.
 */
class EquivalenciaCiePolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarCatalogos->value);
    }

    public function view(User $usuario, EquivalenciaCie $equivalencia): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario);
    }

    public function update(User $usuario, EquivalenciaCie $equivalencia): bool
    {
        return $this->viewAny($usuario);
    }

    public function cambiarEstado(User $usuario, EquivalenciaCie $equivalencia): bool
    {
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarInactivos->value);
    }

    public function delete(User $usuario, EquivalenciaCie $equivalencia): bool
    {
        return false;
    }

    public function restore(User $usuario, EquivalenciaCie $equivalencia): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, EquivalenciaCie $equivalencia): bool
    {
        return false;
    }
}
