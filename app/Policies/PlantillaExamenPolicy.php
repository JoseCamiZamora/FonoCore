<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\PlantillaExamen;
use App\Models\User;

/**
 * Plantillas de examen (HC-F3-01). Las lee quien ve la historia clínica. Se publican desde archivos con
 * "php artisan plantillas:publicar", nunca desde pantalla, y una versión publicada no cambia ni se borra.
 */
class PlantillaExamenPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, PlantillaExamen $plantilla): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, PlantillaExamen $plantilla): bool
    {
        return false;
    }

    public function delete(User $usuario, PlantillaExamen $plantilla): bool
    {
        return false;
    }

    public function restore(User $usuario, PlantillaExamen $plantilla): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, PlantillaExamen $plantilla): bool
    {
        return false;
    }
}
