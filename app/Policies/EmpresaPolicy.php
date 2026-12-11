<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Empresa;
use App\Models\User;

/**
 * Empresas (HC-F1-02).
 *
 * - Listar, crear y editar: "empresas.gestionar" (Super admin, Registrador y profesional).
 * - Una empresa inactiva solo la ve y la edita quien gestiona lo inactivo (Super admin).
 * - Desactivar y reactivar: solo "inactivos.gestionar".
 * - Borrar: nunca (plan §4.3).
 */
class EmpresaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarEmpresas->value);
    }

    public function view(User $usuario, Empresa $empresa): bool
    {
        return $this->viewAny($usuario) && ($empresa->activo || $this->verInactivas($usuario));
    }

    public function create(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarEmpresas->value);
    }

    public function update(User $usuario, Empresa $empresa): bool
    {
        return $this->view($usuario, $empresa);
    }

    public function cambiarEstado(User $usuario, Empresa $empresa): bool
    {
        return $this->viewAny($usuario) && $this->verInactivas($usuario);
    }

    public function delete(User $usuario, Empresa $empresa): bool
    {
        return false;
    }

    public function restore(User $usuario, Empresa $empresa): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Empresa $empresa): bool
    {
        return false;
    }

    private function verInactivas(User $usuario): bool
    {
        return $usuario->can(Permiso::GestionarInactivos->value);
    }
}
