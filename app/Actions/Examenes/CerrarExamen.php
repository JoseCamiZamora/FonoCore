<?php

namespace App\Actions\Examenes;

use App\Domain\Plantillas\Respuestas;
use App\Enums\EstadoExamen;
use App\Models\Examen;
use App\Support\Examenes\EncabezadoHistoria;
use App\Support\Examenes\RevisionRespuestas;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cierra la historia (HC-F3-01; plan §3.5 y CLAUDE.md, regla 1). Exige todos los obligatorios y los datos que la
 * firman (registro, especialidad y firma de la profesional). Guarda las respuestas finales y los datos heredados
 * tal como están hoy; desde aquí el examen es inmutable.
 *
 * El PDF con su SHA-256 se encola aquí en F5.
 */
class CerrarExamen
{
    use HistoriaAbierta;

    /**
     * @param  array<array-key, mixed>  $respuestas
     *
     * @throws ValidationException Con los errores por campo, o en "examen" si no depende de una respuesta.
     */
    public function __invoke(Examen $examen, array $respuestas, int $revision): Examen
    {
        return DB::transaction(function () use ($examen, $respuestas, $revision) {
            $vigente = $this->bloquear($examen, $revision);

            if ($vigente->profesional?->datosCompletos() !== true) {
                throw ValidationException::withMessages(['examen' => 'Para cerrar la historia faltan su registro profesional o su firma. Pídale al administrador que los registre en Configuración › Profesionales.']);
            }

            $plantilla = $vigente->plantilla()->firstOrFail()->plantilla();
            $finales = Respuestas::soloLasQueAplican($plantilla, Respuestas::limpiar($plantilla, $respuestas));
            $errores = RevisionRespuestas::errores($plantilla, $finales, cierre: true);

            if ($errores !== []) {
                throw ValidationException::withMessages($errores);
            }

            $vigente->forceFill([
                'respuestas' => $finales,
                'encabezado' => EncabezadoHistoria::de($vigente),
                'revision' => $vigente->revision + 1,
                'guardado_en' => now(),
                'cerrado_en' => now(),
                'estado' => EstadoExamen::Cerrado,
            ])->save();

            return $vigente;
        });
    }
}
