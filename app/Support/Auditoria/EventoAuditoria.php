<?php

namespace App\Support\Auditoria;

use App\Models\User;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Events\AuditCustom;

/**
 * Deja en la tabla auditoria un evento con nombre propio (asignó un rol, cambió la contraseña) que no sale de una
 * columna del modelo (CLAUDE.md §2.5).
 */
final class EventoAuditoria
{
    /**
     * @param  array<string, mixed>  $anterior
     * @param  array<string, mixed>  $nuevo
     */
    public static function registrar(User $modelo, string $evento, array $anterior, array $nuevo): void
    {
        $modelo->auditEvent = $evento;
        $modelo->isCustomEvent = true;
        $modelo->auditCustomOld = $anterior;
        $modelo->auditCustomNew = $nuevo;

        try {
            Event::dispatch(new AuditCustom($modelo));
        } finally {
            // Se limpia para que la siguiente auditoría del modelo vuelva a ser normal.
            $modelo->isCustomEvent = false;
            $modelo->auditCustomOld = null;
            $modelo->auditCustomNew = null;
        }
    }
}
