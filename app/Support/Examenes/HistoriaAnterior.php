<?php

namespace App\Support\Examenes;

use App\Domain\Plantillas\Campo;
use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\Respuestas;
use App\Enums\EstadoExamen;
use App\Models\Examen;

/**
 * Lo que se puede traer de la última historia cerrada del mismo paciente y el mismo examen (HC-F5-08; maqueta aprobada
 * el 22 de diciembre de 2026): antecedentes y trabajos anteriores (Plantilla::camposQueSeTraen). Nunca lo que se mide o
 * se concluye en cada evaluación. Todo llega «por confirmar».
 */
final class HistoriaAnterior
{
    public static function de(Examen $examen): ?Examen
    {
        return Examen::query()
            ->with('plantilla')
            ->withCount('notas')
            ->whereKeyNot($examen->id)
            ->where('tipo_examen_id', $examen->tipo_examen_id)
            ->where('estado', EstadoExamen::Cerrado)
            ->whereHas('orden', fn ($q) => $q->where('paciente_id', $examen->orden->paciente_id))
            ->latest('cerrado_en')
            ->latest('id')
            ->first();
    }

    /**
     * Las respuestas de la anterior que sirven en esta: solo las de campos sin responder, que en las dos plantillas
     * preguntan lo mismo (igual tipo y etiqueta) y que son válidas en la de ahora.
     *
     * @param  array<array-key, mixed>  $respuestas  Las de la historia de ahora
     * @return array<string, mixed>
     */
    public static function disponibles(Plantilla $plantilla, array $respuestas, Examen $anterior): array
    {
        $suya = $anterior->plantilla?->plantilla();

        if ($suya === null) {
            return [];
        }

        $actuales = Respuestas::limpiar($plantilla, $respuestas);
        $traidas = [];

        foreach ($plantilla->camposQueSeTraen() as $campo) {
            $antes = $suya->campos[$campo->clave] ?? null;
            $valor = $anterior->respuestas[$campo->clave] ?? null;

            if ($valor !== null && ! isset($actuales[$campo->clave]) && $antes?->tipo === $campo->tipo && $antes->etiqueta === $campo->etiqueta) {
                $traidas[$campo->clave] = $valor;
            }
        }

        [$validas] = RevisionRespuestas::paraBorrador($plantilla, $traidas + $actuales);
        $traidas = array_intersect_key($validas, $traidas);

        // «¿Cuál otro?» no se trae si la respuesta de la que depende ya es otra.
        return array_filter($traidas, fn (string $clave) => $plantilla->campos[$clave]->aplica($validas), ARRAY_FILTER_USE_KEY);
    }

    /**
     * De las claves por confirmar, las que siguen teniendo respuesta y aplican.
     *
     * @param  array<array-key, mixed>  $claves
     * @param  array<array-key, mixed>  $respuestas
     * @return list<string>
     */
    public static function porConfirmar(Plantilla $plantilla, array $claves, array $respuestas): array
    {
        $limpias = Respuestas::limpiar($plantilla, $respuestas);

        return array_values(array_map(
            fn (Campo $campo) => $campo->clave,
            array_filter($plantilla->campos, fn (Campo $campo) => in_array($campo->clave, $claves, true) && isset($limpias[$campo->clave]) && $campo->aplica($limpias)),
        ));
    }

    /**
     * @param  list<string>  $claves
     * @return array<string, list<string>> clave => mensaje, como los errores de la plantilla
     */
    public static function faltanConfirmar(Plantilla $plantilla, array $claves): array
    {
        $errores = [];

        foreach ($claves as $clave) {
            $errores[$clave] = ["Falta confirmar: «{$plantilla->campos[$clave]->etiqueta}»."];
        }

        return $errores;
    }
}
