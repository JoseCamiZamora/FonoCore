<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\TextoLegal;
use App\Models\User;

/**
 * Textos legales (HC-F1-06). Los lee quien muestra o consulta consentimientos ("pacientes.ver"). Se publican
 * desde archivos con TextosLegalesSeeder, nunca desde pantalla, y una versión publicada no cambia ni se borra.
 */
class TextoLegalPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerPacientes->value);
    }

    public function view(User $usuario, TextoLegal $texto): bool
    {
        return $this->viewAny($usuario);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, TextoLegal $texto): bool
    {
        return false;
    }

    public function delete(User $usuario, TextoLegal $texto): bool
    {
        return false;
    }

    public function restore(User $usuario, TextoLegal $texto): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, TextoLegal $texto): bool
    {
        return false;
    }
}
