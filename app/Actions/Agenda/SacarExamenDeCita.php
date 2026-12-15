<?php

namespace App\Actions\Agenda;

use App\Enums\EstadoExamen;
use App\Models\Cita;
use App\Models\Examen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Saca de su cita un examen que quedó pendiente porque la atención de la cita ya empezó con otro (Tamiz y Voz en el
 * mismo bloque, y el trabajador se fue después del primero). La cita ya no se puede cambiar ni cancelar completa,
 * así que este examen se resuelve solo:
 *
 * - Aplazado: se hará otro día. Queda sin cita ni profesional hasta agendarlo de nuevo.
 * - Cancelado: ya no se hará. Es final; conserva su cita.
 *
 * El motivo es obligatorio y queda reservado en la auditoría.
 */
class SacarExamenDeCita
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Examen $examen, ?string $destino, ?string $motivo): Examen
    {
        $datos = Validator::make(
            ['destino' => $destino, 'motivo' => trim((string) $motivo)],
            [
                'destino' => ['required', Rule::in([EstadoExamen::Aplazado->value, EstadoExamen::Cancelado->value])],
                'motivo' => ['required', 'string', 'max:500'],
            ],
            ['destino.required' => 'Elija qué pasa con el examen.', 'motivo.required' => 'Escriba el motivo.'],
            ['destino' => 'qué pasa con el examen', 'motivo' => 'motivo'],
        )->validate();

        return DB::transaction(function () use ($examen, $datos) {
            Cita::whereKey($examen->cita_id)->lockForUpdate()->first();
            $vigente = Examen::whereKey($examen->id)->lockForUpdate()->firstOrFail();

            if (! $vigente->quedoPendienteEnSuCita()) {
                throw ValidationException::withMessages(['destino' => 'Este examen ya cambió de estado o su cita se puede cambiar completa. Recargue la página.']);
            }

            $vigente->forceFill(EstadoExamen::from($datos['destino']) === EstadoExamen::Aplazado
                ? ['estado' => EstadoExamen::Aplazado, 'cita_id' => null, 'profesional_id' => null, 'motivo_aplazamiento' => $datos['motivo']]
                : ['estado' => EstadoExamen::Cancelado, 'motivo_cancelacion' => $datos['motivo']]
            )->save();

            return $vigente;
        });
    }
}
