<?php

namespace App\Actions\Agenda;

use App\Enums\EstadoExamen;
use App\Models\Cita;
use App\Models\Examen;
use App\Models\Orden;
use App\Models\Profesional;
use App\Support\Agenda\Bloque;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Pone una cita a uno o varios exámenes de una orden, en un bloque libre (HC-F2-01). Se agendan los Asignados
 * sin cita, y los Aplazados y No se presentó, que vuelven a Asignado. No exige el consentimiento: se puede firmar el día de la
 * cita (decisión del 14 de diciembre de 2026).
 */
class AgendarExamenes extends ReservaBloque
{
    /**
     * @param  list<int>  $examenes  Ids de los exámenes de la orden.
     *
     * @throws ValidationException
     */
    public function __invoke(Orden $orden, array $examenes, Profesional $profesional, CarbonImmutable $inicio): Cita
    {
        $examenes = array_values(array_unique($examenes));

        if ($examenes === []) {
            throw ValidationException::withMessages(['examenes' => 'Elija al menos un examen.']);
        }

        return $this->reservar($profesional, $inicio, null, function (Bloque $bloque) use ($orden, $examenes, $profesional) {
            $porAgendar = Examen::where('orden_id', $orden->id)->whereKey($examenes)->lockForUpdate()->get();

            if ($porAgendar->count() !== count($examenes) || ! $porAgendar->every(fn (Examen $e) => $e->sePuedeAgendar())) {
                throw ValidationException::withMessages(['examenes' => 'Alguno de los exámenes ya tiene cita o no se puede agendar. Recargue la página.']);
            }

            $cita = new Cita(['inicio' => $bloque->inicio, 'fin' => $bloque->fin]);
            $cita->orden()->associate($orden);
            $cita->profesional()->associate($profesional);
            $cita->save();

            foreach ($porAgendar as $examen) {
                $examen->forceFill([
                    'cita_id' => $cita->id,
                    'profesional_id' => $profesional->id,
                    'estado' => EstadoExamen::Asignado,
                ])->save();
            }

            return $cita->load('examenes');
        });
    }
}
