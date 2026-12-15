<?php

namespace App\Actions\Examenes;

use App\Domain\Plantillas\Respuestas;
use App\Models\Examen;
use App\Support\Examenes\ParametrosClinicos;
use App\Support\Examenes\RevisionRespuestas;
use App\Support\Examenes\WidgetsHistoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda lo que hay escrito en una historia abierta (HC-F3-01; plan §3.4). Nunca se frena por datos incompletos ni
 * mal escritos: guarda los demás y devuelve los errores de los que no se pudieron guardar. Si nada cambió, no
 * escribe (el guardado automático no llena la auditoría).
 *
 * Desde HC-F3-03 guarda también lo de los componentes propios de la plantilla: el audiómetro y los umbrales.
 */
class GuardarBorrador
{
    use HistoriaAbierta;

    /**
     * @param  array<array-key, mixed>  $respuestas
     * @param  array<array-key, mixed>  $widgets  ['equipo_id' => ..., 'umbrales' => ...] (WidgetsHistoria)
     * @return array{examen: Examen, errores: array<string, list<string>>}
     *
     * @throws ValidationException
     */
    public function __invoke(Examen $examen, array $respuestas, int $revision, array $widgets = []): array
    {
        return DB::transaction(function () use ($examen, $respuestas, $revision, $widgets) {
            $vigente = $this->bloquear($examen, $revision);
            $plantilla = $vigente->plantilla()->firstOrFail()->plantilla();
            [$validas, $errores] = RevisionRespuestas::paraBorrador($plantilla, $respuestas);
            [$datos, $erroresWidgets] = WidgetsHistoria::validar($plantilla, $vigente, $widgets, ParametrosClinicos::audiometria());

            // jsonb reordena las claves: se comparan las dos en el orden de la plantilla.
            $cambio = $validas !== Respuestas::limpiar($plantilla, $vigente->respuestas ?? []);
            $cambio = WidgetsHistoria::guardar($vigente, $datos) || $cambio;

            if ($cambio) {
                $vigente->forceFill(['respuestas' => $validas, 'revision' => $vigente->revision + 1, 'guardado_en' => now()])->save();
            }

            return ['examen' => $vigente, 'errores' => $errores + $erroresWidgets];
        });
    }
}
