<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Orden;
use App\Models\User;

/**
 * Órdenes (HC-F1-05).
 *
 * - Ver las órdenes de un paciente: quien ve pacientes ("pacientes.ver": Registrador y Doctora).
 * - Crear: además "ordenes.gestionar" (Registrador). La Doctora no crea órdenes si no tiene el permiso.
 * - El Super admin y la Empresa no ven órdenes (la Empresa verá solo sus certificados, en F4).
 * - Editar y borrar: no en el piloto; una orden no se borra.
 */
class OrdenPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerPacientes->value);
    }

    public function view(User $usuario, Orden $orden): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario) && $usuario->can(Permiso::GestionarOrdenes->value);
    }

    public function update(User $usuario, Orden $orden): bool
    {
        return false;
    }

    public function delete(User $usuario, Orden $orden): bool
    {
        return false;
    }

    public function restore(User $usuario, Orden $orden): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Orden $orden): bool
    {
        return false;
    }
}
