<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\ImportacionPacientes;
use App\Models\User;

/**
 * Importaciones de pacientes desde Excel (HC-F1-07). Importa quien registra pacientes ("pacientes.gestionar":
 * Registrador y Doctora). Cada quien ve sus importaciones y su reporte de rechazos (traen datos personales de
 * las filas rechazadas). No se editan ni se borran: son la traza de lo cargado.
 */
class ImportacionPacientesPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerPacientes->value) && $usuario->can(Permiso::GestionarPacientes->value);
    }

    public function view(User $usuario, ImportacionPacientes $importacion): bool
    {
        return $this->viewAny($usuario) && $importacion->usuario_id === $usuario->id;
    }

    public function create(User $usuario): bool
    {
        return $this->viewAny($usuario);
    }

    public function update(User $usuario, ImportacionPacientes $importacion): bool
    {
        return false;
    }

    public function delete(User $usuario, ImportacionPacientes $importacion): bool
    {
        return false;
    }

    public function restore(User $usuario, ImportacionPacientes $importacion): bool
    {
        return false;
    }

    public function forceDelete(User $usuario, ImportacionPacientes $importacion): bool
    {
        return false;
    }
}
