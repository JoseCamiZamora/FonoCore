<?php

namespace App\Actions\Agenda;

use App\Enums\EstadoExamen;
use App\Models\Examen;
use App\Models\Orden;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cancela exámenes de una orden que no tienen una cita vigente (HC-F2-02): Asignados sin agendar, Aplazados o
 * No se presentó. Por ejemplo, una orden creada por error. Exige el motivo y es final. Los que sí tienen cita
 * se cancelan desde ella (CancelarCita), para liberar la hora.
 */
class CancelarExamenes
{
    /**
     * @param  list<int>  $examenes  Ids de los exámenes de la orden.
     *
     * @throws ValidationException
     */
    public function __invoke(Orden $orden, array $examenes, ?string $motivo): void
    {
        $examenes = array_values(array_unique($examenes));

        $datos = Validator::make(
            ['examenes' => $examenes, 'motivo' => trim((string) $motivo)],
            ['examenes' => ['required', 'array'], 'motivo' => ['required', 'string', 'max:500']],
            ['examenes.required' => 'Elija al menos un examen.', 'motivo.required' => 'Escriba el motivo.'],
            ['examenes' => 'exámenes', 'motivo' => 'motivo'],
        )->validate();

        DB::transaction(function () use ($orden, $examenes, $datos) {
            $porCancelar = Examen::where('orden_id', $orden->id)->whereKey($examenes)->lockForUpdate()->get();

            if ($porCancelar->count() !== count($examenes) || ! $porCancelar->every(fn (Examen $e) => $e->sePuedeAgendar())) {
                throw ValidationException::withMessages(['examenes' => 'Alguno de los exámenes ya tiene cita o cambió de estado. Recargue la página.']);
            }

            foreach ($porCancelar as $examen) {
                $examen->forceFill(['estado' => EstadoExamen::Cancelado, 'motivo_cancelacion' => $datos['motivo']])->save();
            }
        });
    }
}
