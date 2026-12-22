<?php

namespace App\Actions\Examenes;

use App\Domain\Plantillas\Respuestas;
use App\Models\Examen;
use App\Support\Examenes\HistoriaAnterior;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trae a una historia abierta los antecedentes y trabajos anteriores de la última cerrada del mismo paciente y examen
 * (HC-F5-08; decisión del 22 de diciembre de 2026). Solo llena lo que está sin responder, y queda por confirmar: la
 * historia no se cierra hasta que la profesional lo confirme o lo cambie. La historia anterior no se toca.
 */
class TraerHistoriaAnterior
{
    use HistoriaAbierta;

    /** @throws ValidationException */
    public function __invoke(Examen $examen, int $revision): Examen
    {
        return DB::transaction(function () use ($examen, $revision) {
            $vigente = $this->bloquear($examen, $revision);
            $plantilla = $vigente->plantilla()->firstOrFail()->plantilla();
            $anterior = HistoriaAnterior::de($vigente);
            $traidas = $anterior === null ? [] : HistoriaAnterior::disponibles($plantilla, $vigente->respuestas ?? [], $anterior);

            if ($anterior === null || $traidas === []) {
                throw ValidationException::withMessages(['examen' => 'No hay antecedentes de una historia anterior para traer.']);
            }

            $vigente->forceFill([
                'respuestas' => Respuestas::limpiar($plantilla, $traidas + ($vigente->respuestas ?? [])),
                'por_confirmar' => array_values(array_unique([...$vigente->por_confirmar ?? [], ...array_keys($traidas)])),
                'traido_de_id' => $anterior->id,
                'revision' => $vigente->revision + 1,
                'guardado_en' => now(),
            ])->save();

            return $vigente;
        });
    }
}
