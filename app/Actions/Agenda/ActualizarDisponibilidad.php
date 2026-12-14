<?php

namespace App\Actions\Agenda;

use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Profesional;
use App\Support\Agenda\DatosDisponibilidad;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambia la fecha, las horas o la duración de un espacio (HC-F2-01). Las citas ya puestas en él no se mueven,
 * así que deben seguir cabiendo.
 */
class ActualizarDisponibilidad
{
    /**
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException
     */
    public function __invoke(Disponibilidad $disponibilidad, array $datos): Disponibilidad
    {
        $espacio = DatosDisponibilidad::espacios(['repite' => false] + $datos)[0];

        return DB::transaction(function () use ($disponibilidad, $espacio) {
            Profesional::whereKey($disponibilidad->profesional_id)->lockForUpdate()->firstOrFail();
            $disponibilidad->refresh();

            $quedaFuera = Cita::programadas()
                ->where('profesional_id', $disponibilidad->profesional_id)
                ->entre($disponibilidad->inicio, $disponibilidad->fin)
                ->where(fn ($q) => $q->where('inicio', '<', $espacio['inicio'])->orWhere('fin', '>', $espacio['fin']))
                ->orderBy('inicio')
                ->first();

            if ($quedaFuera !== null) {
                throw ValidationException::withMessages([
                    'desde' => "La cita del {$quedaFuera->cuando()} quedaría por fuera. Cámbiela de hora o cancélela primero.",
                ]);
            }

            $seCruza = Disponibilidad::where('profesional_id', $disponibilidad->profesional_id)
                ->whereKeyNot($disponibilidad->id)
                ->entre($espacio['inicio'], $espacio['fin'])
                ->exists();

            if ($seCruza) {
                throw ValidationException::withMessages(['desde' => 'Ya tiene otro espacio publicado que se cruza con este horario.']);
            }

            $disponibilidad->fill($espacio)->save();

            return $disponibilidad;
        });
    }
}
