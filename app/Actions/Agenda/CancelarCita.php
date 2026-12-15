<?php

namespace App\Actions\Agenda;

use App\Enums\EstadoCita;
use App\Enums\EstadoExamen;
use App\Models\Cita;
use App\Models\Examen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Cancela una cita, con su motivo (obligatorio; decisión del 14 de diciembre de 2026), y libera su hora
 * (HC-F2-01). Los exámenes quedan como se elija (plan §3.6):
 *
 * - Aplazado: se harán otro día. Quedan sin cita ni profesional hasta agendarlos de nuevo.
 * - Cancelado: ya no se harán. Es final; conservan su última cita.
 */
class CancelarCita
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Cita $cita, ?string $destino, ?string $motivo): Cita
    {
        $datos = Validator::make(
            ['destino' => $destino, 'motivo' => trim((string) $motivo)],
            [
                'destino' => ['required', Rule::in([EstadoExamen::Aplazado->value, EstadoExamen::Cancelado->value])],
                'motivo' => ['required', 'string', 'max:500'],
            ],
            [
                'destino.required' => 'Elija qué pasa con los exámenes.',
                'motivo.required' => 'Escriba el motivo.',
            ],
            ['destino' => 'qué pasa con los exámenes', 'motivo' => 'motivo'],
        )->validate();

        $estado = EstadoExamen::from($datos['destino']);

        return DB::transaction(function () use ($cita, $estado, $datos) {
            $vigente = Cita::whereKey($cita->id)->lockForUpdate()->firstOrFail();
            $vigente->setRelation('examenes', Examen::where('cita_id', $vigente->id)->lockForUpdate()->get());

            if (! $vigente->sePuedeCambiar()) {
                throw ValidationException::withMessages(['cita' => 'Esta cita ya no se puede cancelar: se canceló antes o la atención empezó.']);
            }

            $vigente->forceFill(['estado' => EstadoCita::Cancelada, 'motivo_cancelacion' => $datos['motivo']])->save();

            foreach ($vigente->examenes as $examen) {
                $examen->forceFill(
                    ['estado' => $estado] + ($estado === EstadoExamen::Aplazado ? ['cita_id' => null, 'profesional_id' => null] : [])
                )->save();
            }

            return $vigente;
        });
    }
}
