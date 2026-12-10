<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use OwenIt\Auditing\Events\AuditCustom;
use Spatie\Permission\Contracts\Role as RolContrato;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Spatie\Permission\Models\Role;

/**
 * Deja en la tabla auditoria cada asignación y retiro de rol (CLAUDE.md §2.5).
 * Laravel lo registra solo por descubrimiento de eventos (métodos handle*).
 */
class AuditarCambioDeRol
{
    public function handleRolAsignado(RoleAttachedEvent $evento): void
    {
        $this->auditar($evento->model, 'rol_asignado', [], ['roles' => $this->nombres($evento->rolesOrIds)]);
    }

    public function handleRolRetirado(RoleDetachedEvent $evento): void
    {
        $this->auditar($evento->model, 'rol_retirado', ['roles' => $this->nombres($evento->rolesOrIds)], []);
    }

    /**
     * @param  array<string, mixed>  $anterior
     * @param  array<string, mixed>  $nuevo
     */
    private function auditar(Model $modelo, string $evento, array $anterior, array $nuevo): void
    {
        // Solo User tiene roles (HasRoles) y es auditable con el trait que trae estas propiedades.
        if (! $modelo instanceof User) {
            return;
        }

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

    /**
     * @return list<string>
     */
    private function nombres(mixed $rolesOIds): array
    {
        $items = Collection::wrap($rolesOIds instanceof Collection ? $rolesOIds->all() : $rolesOIds);

        $ids = $items->map(fn ($r) => $r instanceof RolContrato ? $r->getKey() : $r)->filter()->all();

        return Role::query()->whereKey($ids)->orderBy('name')->pluck('name')->all();
    }
}
