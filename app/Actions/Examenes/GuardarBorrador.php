<?php

namespace App\Actions\Examenes;

use App\Domain\Plantillas\Respuestas;
use App\Models\Examen;
use App\Support\Examenes\RevisionRespuestas;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda lo que hay escrito en una historia abierta (HC-F3-01; plan §3.4). Nunca se frena por datos incompletos ni
 * mal escritos: guarda los demás y devuelve los errores de los que no se pudieron guardar. Si nada cambió, no
 * escribe (el guardado automático no llena la auditoría).
 */
class GuardarBorrador
{
    use HistoriaAbierta;

    /**
     * @param  array<array-key, mixed>  $respuestas
     * @return array{examen: Examen, errores: array<string, list<string>>}
     *
     * @throws ValidationException
     */
    public function __invoke(Examen $examen, array $respuestas, int $revision): array
    {
        return DB::transaction(function () use ($examen, $respuestas, $revision) {
            $vigente = $this->bloquear($examen, $revision);
            $plantilla = $vigente->plantilla()->firstOrFail()->plantilla();
            [$validas, $errores] = RevisionRespuestas::paraBorrador($plantilla, $respuestas);

            // jsonb reordena las claves: se comparan las dos en el orden de la plantilla.
            if ($validas !== Respuestas::limpiar($plantilla, $vigente->respuestas ?? [])) {
                $vigente->forceFill(['respuestas' => $validas, 'revision' => $vigente->revision + 1, 'guardado_en' => now()])->save();
            }

            return ['examen' => $vigente, 'errores' => $errores];
        });
    }
}
