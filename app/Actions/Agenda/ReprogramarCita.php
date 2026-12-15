<?php

namespace App\Actions\Agenda;

use App\Models\Cita;
use App\Models\Examen;
use App\Models\Profesional;
use App\Support\Agenda\Bloque;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Cambia una cita de hora, de día o de profesional (HC-F2-01). Se mueve completa, con todos sus exámenes, que
 * siguen Asignados. La hora anterior queda libre y el cambio, en la auditoría.
 */
class ReprogramarCita extends ReservaBloque
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Cita $cita, Profesional $profesional, CarbonImmutable $inicio): Cita
    {
        return $this->reservar($profesional, $inicio, $cita, function (Bloque $bloque) use ($cita, $profesional) {
            $vigente = Cita::whereKey($cita->id)->lockForUpdate()->firstOrFail();
            $vigente->setRelation('examenes', Examen::where('cita_id', $vigente->id)->lockForUpdate()->get());

            if (! $vigente->sePuedeCambiar()) {
                throw ValidationException::withMessages(['cita' => 'Esta cita ya no se puede cambiar: se canceló o la atención empezó.']);
            }

            $vigente->fill(['inicio' => $bloque->inicio, 'fin' => $bloque->fin]);
            $vigente->profesional()->associate($profesional);
            $vigente->save();

            foreach ($vigente->examenes as $examen) {
                $examen->forceFill(['profesional_id' => $profesional->id])->save();
            }

            return $vigente;
        });
    }
}
