<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\Diagnostico;
use App\Models\User;

/**
 * Diagnósticos del examen (HC-F3-04): contenido clínico, lo ve quien ve la historia. Solo lo escriben las Acciones de la historia
 * (App\Actions\Examenes); desde fuera no se crea, no se edita ni se borra.
 */
class DiagnosticoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, Diagnostico $diagnostico): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, Diagnostico $diagnostico): bool
    {
        return false;
    }

    public function delete(User $usuario, Diagnostico $diagnostico): bool
    {
        return false;
    }

    public function restore(User $usuario, Diagnostico $diagnostico): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, Diagnostico $diagnostico): bool
    {
        return false;
    }
}
