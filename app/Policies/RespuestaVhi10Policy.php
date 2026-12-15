<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\RespuestaVhi10;
use App\Models\User;

/**
 * Respuestas del VHI-10 (HC-F4-01): contenido clínico, lo ve quien ve la historia. Solo lo escriben las Acciones de la historia
 * (App\Actions\Examenes); desde fuera no se crea, no se edita ni se borra.
 */
class RespuestaVhi10Policy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerHistoriaClinica->value);
    }

    public function view(User $usuario, RespuestaVhi10 $respuesta): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, RespuestaVhi10 $respuesta): bool
    {
        return false;
    }

    public function delete(User $usuario, RespuestaVhi10 $respuesta): bool
    {
        return false;
    }

    public function restore(User $usuario, RespuestaVhi10 $respuesta): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, RespuestaVhi10 $respuesta): bool
    {
        return false;
    }
}
