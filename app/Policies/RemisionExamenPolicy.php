<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\RemisionExamen;
use App\Models\User;

/**
 * Remisiones de un examen (HC-F4-01): contenido clínico, lo ve quien ve la historia. Solo lo escriben las Acciones de la historia
 * (App\Actions\Examenes); desde fuera no se crea, no se edita ni se borra.
 */
class RemisionExamenPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, RemisionExamen $remision): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, RemisionExamen $remision): bool
    {
        return false;
    }

    public function delete(User $usuario, RemisionExamen $remision): bool
    {
        return false;
    }

    public function restore(User $usuario, RemisionExamen $remision): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, RemisionExamen $remision): bool
    {
        return false;
    }
}
