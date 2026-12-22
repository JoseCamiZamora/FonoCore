<?php

namespace App\Actions\Examenes;

use App\Domain\Plantillas\Respuestas;
use App\Domain\Plantillas\Sugerencia;
use App\Enums\EstadoExamen;
use App\Jobs\GenerarDocumentosExamenJob;
use App\Models\Examen;
use App\Support\Documentos\FirmaHistoria;
use App\Support\Examenes\CalculosHistoria;
use App\Support\Examenes\EncabezadoHistoria;
use App\Support\Examenes\EquivalenciasCie;
use App\Support\Examenes\HistoriaAnterior;
use App\Support\Examenes\ParametrosClinicos;
use App\Support\Examenes\RevisionRespuestas;
use App\Support\Examenes\WidgetsHistoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cierra la historia (HC-F3-01; plan §3.5 y CLAUDE.md, regla 1). Exige todos los obligatorios y los datos que la
 * firman (registro, especialidad y firma de la profesional). Guarda las respuestas finales y los datos heredados
 * tal como están hoy; desde aquí el examen es inmutable.
 *
 * Si la plantilla tiene umbrales (HC-F3-03) o VHI-10 (HC-F4-01), exige sus datos completos, y en la misma transacción
 * guarda los cálculos como salieron, lo que sugirió cada regla frente a lo que eligió la profesional
 * (sugerencias_clinicas, regla 7) y, si ella lo decidió, la deja como audiometría base del trabajador. Con los
 * diagnósticos (HC-F3-04) aprende las equivalencias CIE-10 → CIE-11 que todavía no existían.
 *
 * No cierra si queda algo traído de una historia anterior sin confirmar (HC-F5-08).
 *
 * Guarda los datos de quien firma como están hoy y encola la historia en PDF y el certificado (HC-F5-01).
 */
class CerrarExamen
{
    use HistoriaAbierta;

    public function __construct(private CambiarAudiometriaBase $cambiarBase) {}

    /**
     * @param  array<array-key, mixed>  $respuestas
     * @param  array<array-key, mixed>  $widgets  ['equipo_id' => ..., 'umbrales' => ...] (WidgetsHistoria)
     * @param  list<string>|null  $porConfirmar  Lo que sigue por confirmar en la pantalla; null si no cambió
     *
     * @throws ValidationException Con los errores por campo, o en "examen" si no depende de una respuesta.
     */
    public function __invoke(Examen $examen, array $respuestas, int $revision, array $widgets = [], ?array $porConfirmar = null): Examen
    {
        return DB::transaction(function () use ($examen, $respuestas, $revision, $widgets, $porConfirmar) {
            $vigente = $this->bloquear($examen, $revision);

            if ($vigente->profesional?->datosCompletos() !== true) {
                throw ValidationException::withMessages(['examen' => 'Para cerrar la historia faltan su registro profesional o su firma. Pídale al administrador que los registre en Configuración › Profesionales.']);
            }

            $parametros = ParametrosClinicos::audiometria();
            $plantilla = $vigente->plantilla()->firstOrFail()->plantilla();
            $finales = Respuestas::soloLasQueAplican($plantilla, Respuestas::limpiar($plantilla, $respuestas));
            [$datos, $erroresWidgets] = WidgetsHistoria::validar($plantilla, $vigente, $widgets, $parametros);
            $faltan = $vigente->por_confirmar ?? [];
            $faltan = HistoriaAnterior::porConfirmar($plantilla, $porConfirmar === null ? $faltan : array_intersect($faltan, $porConfirmar), $finales);
            $errores = RevisionRespuestas::errores($plantilla, $finales, cierre: true)
                + $erroresWidgets
                + WidgetsHistoria::faltantes($plantilla, $datos, $parametros, $vigente)
                + HistoriaAnterior::faltanConfirmar($plantilla, $faltan);

            if ($errores !== []) {
                throw ValidationException::withMessages($errores);
            }

            WidgetsHistoria::guardar($vigente, $datos);
            $vigente->unsetRelation('equipo');
            ['calculos' => $calculos, 'sugerencias' => $sugeridas] = CalculosHistoria::para($plantilla, $vigente, $datos);

            if ($calculos !== null) {
                foreach ($plantilla->campos as $campo) {
                    if ($campo->sugerencia !== null) {
                        $vigente->sugerencias()->create([
                            'regla' => $campo->sugerencia->value,
                            'sugerido' => $sugeridas[$campo->sugerencia->value]['valor'],
                            'elegido' => $finales[$campo->clave] ?? null,
                            'detalle' => $sugeridas[$campo->sugerencia->value]['detalle'],
                            'parametros_simulados' => $calculos['simulados'],
                        ]);
                    }
                }
            }

            $vigente->forceFill([
                'respuestas' => $finales,
                'por_confirmar' => null,
                'encabezado' => EncabezadoHistoria::de($vigente),
                'calculos' => $calculos,
                'firma' => FirmaHistoria::de($vigente->profesional),
                'revision' => $vigente->revision + 1,
                'guardado_en' => now(),
                'cerrado_en' => now(),
                'estado' => EstadoExamen::Cerrado,
            ])->save();

            EquivalenciasCie::aprender($vigente, $datos['diagnosticos'] ?? []);

            $nuevaBase = $plantilla->campoCon(Sugerencia::NuevaBase);

            if ($nuevaBase !== null && ($finales[$nuevaBase->clave] ?? null) === 'si') {
                ($this->cambiarBase)($vigente);
            }

            GenerarDocumentosExamenJob::dispatch($vigente);

            return $vigente;
        });
    }
}
