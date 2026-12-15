<?php

namespace App\Actions\Agenda;

use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Models\Cita;
use App\Models\Examen;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El trabajador no se presentó a la cita (HC-F2-02). Solo desde la hora de la cita y si la atención no empezó.
 * La cita queda Incumplida y sus exámenes, en No se presentó; después se pueden volver a agendar con la misma
 * orden (decisión del 14 de diciembre de 2026).
 */
class MarcarNoSePresento
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Cita $cita): Cita
    {
        return DB::transaction(function () use ($cita) {
            $vigente = Cita::whereKey($cita->id)->lockForUpdate()->firstOrFail();
            $vigente->setRelation('examenes', Examen::where('cita_id', $vigente->id)->lockForUpdate()->get());

            if (! $vigente->sePuedeMarcarIncumplida()) {
                throw ValidationException::withMessages([
                    'cita' => $vigente->inicio->isFuture()
                        ? 'Todavía no es la hora de la cita.'
                        : 'Esta cita ya no se puede marcar: cambió de estado o la atención empezó. Recargue la página.',
                ]);
            }

            $vigente->forceFill(['estado' => EstadoCita::Incumplida])->save();

            foreach ($vigente->examenes as $examen) {
                $examen->forceFill(['estado' => EstadoExamen::NoSePresento])->save();
            }

            return $vigente;
        });
    }
}
