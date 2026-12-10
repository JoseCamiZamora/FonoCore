<?php

namespace App\Policies;

use App\Enums\Permiso;
use App\Models\User;
use OwenIt\Auditing\Models\Audit;

/**
 * Registros de la tabla "auditoria" (owen-it/laravel-auditing).
 * Se consultan con "auditoria.ver" (Super admin) y nadie los crea, edita ni borra a mano:
 * los escribe solo el paquete al guardar un modelo auditable.
 *
 * Pendiente para F3: cuando se auditen exámenes, los valores anterior y nuevo traerán contenido
 * clínico, que el Super admin no puede ver (ver riesgos del plan).
 */
class AuditoriaPolicy
{
    public function viewAny(User $usuario): bool
    {
        return $usuario->can(Permiso::VerAuditoria->value);
    }

    public function view(User $usuario, Audit $registro): bool
    {
        return $usuario->can(Permiso::VerAuditoria->value);
    }

    public function create(User $usuario): bool
    {
        return false;
    }

    public function update(User $usuario, Audit $registro): bool
    {
        return false;
    }

    public function delete(User $usuario, Audit $registro): bool
    {
        return false;
    }
}
