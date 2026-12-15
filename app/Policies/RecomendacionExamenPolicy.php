<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\RecomendacionExamen;
use App\Models\User;

/**
 * Recomendaciones marcadas en un examen (HC-F3-04): contenido clínico, lo ve quien ve la historia. Solo lo escriben las Acciones de la historia
 * (App\Actions\Examenes); desde fuera no se crea, no se edita ni se borra.
 */
class RecomendacionExamenPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, RecomendacionExamen $recomendacion): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, RecomendacionExamen $recomendacion): bool
    {
        return false;
    }

    public function delete(User $usuario, RecomendacionExamen $recomendacion): bool
    {
        return false;
    }

    public function restore(User $usuario, RecomendacionExamen $recomendacion): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, RecomendacionExamen $recomendacion): bool
    {
        return false;
    }
}
