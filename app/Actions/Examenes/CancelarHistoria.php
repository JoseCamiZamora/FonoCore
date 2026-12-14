<?php

namespace App\Actions\Examenes;

use App\Enums\EstadoExamen;
use App\Models\Examen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cancela una historia abierta que no se va a terminar (HC-F3-01; decisión del 14 de diciembre de 2026): se abrió
 * por error o el trabajador se fue. Exige el motivo y es final: para hacer el examen se crea otra orden. Lo que se
 * había escrito se conserva y se puede consultar, pero no cambiar.
 */
class CancelarHistoria
{
    /**
     * @throws ValidationException
     */
    public function __invoke(Examen $examen, ?string $motivo): Examen
    {
        $datos = Validator::make(
            ['motivo' => trim((string) $motivo)],
            ['motivo' => ['required', 'string', 'max:500']],
            ['motivo.required' => 'Escriba el motivo.'],
            ['motivo' => 'motivo'],
        )->validate();

        return DB::transaction(function () use ($examen, $datos) {
            $vigente = Examen::whereKey($examen->id)->lockForUpdate()->firstOrFail();

            if ($vigente->estado !== EstadoExamen::EnProceso) {
                throw ValidationException::withMessages(['motivo' => "Esta historia ya no se puede cancelar: está en estado {$vigente->estado->etiqueta()}."]);
            }

            $vigente->forceFill(['estado' => EstadoExamen::Cancelado, 'motivo_cancelacion' => $datos['motivo']])->save();

            return $vigente;
        });
    }
}
