<?php

namespace App\Actions\Admin\Equivalencias;

use App\Models\EquivalenciaCie;

/** Activa o desactiva una equivalencia CIE-10 → CIE-11 (plan §4.3). Una inactiva deja de proponerse. */
class CambiarEstadoEquivalenciaCie
{
    public function __invoke(EquivalenciaCie $equivalencia, bool $activo): EquivalenciaCie
    {
        if ($equivalencia->activo !== $activo) {
            $equivalencia->forceFill(['activo' => $activo])->save();
        }

        return $equivalencia;
    }
}
