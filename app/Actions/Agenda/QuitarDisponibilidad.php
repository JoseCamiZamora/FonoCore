<?php

namespace App\Actions\Agenda;

use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Profesional;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quita un espacio publicado que no tiene citas programadas (HC-F2-01). Queda en la auditoría.
 */
class QuitarDisponibilidad
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Disponibilidad $disponibilidad): void
    {
        DB::transaction(function () use ($disponibilidad) {
            Profesional::whereKey($disponibilidad->profesional_id)->lockForUpdate()->firstOrFail();
            $disponibilidad->refresh();

            $citas = Cita::programadas()
                ->where('profesional_id', $disponibilidad->profesional_id)
                ->entre($disponibilidad->inicio, $disponibilidad->fin)
                ->count();

            if ($citas > 0) {
                throw ValidationException::withMessages([
                    'disponibilidad' => 'Este espacio tiene '.($citas === 1 ? '1 cita' : "{$citas} citas").'. Cámbielas de hora o cancélelas primero.',
                ]);
            }

            $disponibilidad->delete();
        });
    }
}
