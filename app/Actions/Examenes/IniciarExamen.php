<?php

namespace App\Actions\Examenes;

use App\Enums\EstadoExamen;
use App\Models\Examen;
use App\Models\PlantillaExamen;
use App\Models\Profesional;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Abre la historia de un examen Asignado y lo pasa a En proceso (HC-F3-01; plan §3.6). Exige:
 * - que la abra la profesional de la cita, y no antes del día de la cita;
 * - el consentimiento y la autorización de datos firmados (decisión del 14 de diciembre de 2026: sin la firma se
 *   agenda, pero no se atiende);
 * - una plantilla publicada, cuya versión queda fija en el examen.
 */
class IniciarExamen
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Examen $examen, Profesional $profesional): Examen
    {
        return DB::transaction(function () use ($examen, $profesional) {
            $vigente = Examen::whereKey($examen->id)->lockForUpdate()->firstOrFail();

            if ($vigente->estado !== EstadoExamen::Asignado || $vigente->cita === null || $vigente->profesional_id !== $profesional->id) {
                $this->rechazar('Este examen ya no se puede abrir: cambió de estado, de cita o de profesional. Recargue la página.');
            }

            if ($vigente->cita->inicio->startOfDay()->isFuture()) {
                $this->rechazar('La cita es el '.$vigente->cita->cuando().'. La historia se abre desde ese día.');
            }

            if (! $vigente->orden->tieneConsentimiento()) {
                $this->rechazar('Falta firmar el consentimiento de la orden. Sin la firma no se puede abrir la historia.');
            }

            $plantilla = PlantillaExamen::vigente($vigente->tipo_examen_id)
                ?? $this->rechazar("Todavía no hay una plantilla publicada de {$vigente->tipoExamen->nombre}.");

            $vigente->forceFill([
                'estado' => EstadoExamen::EnProceso,
                'plantilla_id' => $plantilla->id,
                'respuestas' => [],
                'iniciado_en' => now(),
            ])->save();

            return $vigente;
        });
    }

    /**
     * @throws ValidationException
     */
    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['examen' => $mensaje]);
    }
}
