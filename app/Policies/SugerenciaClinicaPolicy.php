<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\SugerenciaClinica;
use App\Models\User;

/**
 * Sugerencias clínicas (HC-F3-03): contenido clínico, lo ve quien ve la historia. Solo lo escriben las Acciones de la historia
 * (App\Actions\Examenes); desde fuera no se crea, no se edita ni se borra.
 */
class SugerenciaClinicaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, SugerenciaClinica $sugerencia): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, SugerenciaClinica $sugerencia): bool
    {
        return false;
    }

    public function delete(User $usuario, SugerenciaClinica $sugerencia): bool
    {
        return false;
    }

    public function restore(User $usuario, SugerenciaClinica $sugerencia): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, SugerenciaClinica $sugerencia): bool
    {
        return false;
    }
}
