<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\UmbralAudiometria;
use App\Models\User;

/**
 * Umbrales de la audiometría (HC-F3-03): contenido clínico, lo ve quien ve la historia. Solo lo escriben las Acciones de la historia
 * (App\Actions\Examenes); desde fuera no se crea, no se edita ni se borra.
 */
class UmbralAudiometriaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, UmbralAudiometria $umbral): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, UmbralAudiometria $umbral): bool
    {
        return false;
    }

    public function delete(User $usuario, UmbralAudiometria $umbral): bool
    {
        return false;
    }

    public function restore(User $usuario, UmbralAudiometria $umbral): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, UmbralAudiometria $umbral): bool
    {
        return false;
    }
}
