<?php

namespace App\Support\Examenes;

use App\Domain\Plantillas\Plantilla;
use App\Domain\Voz\CalculadoraVhi10;
use App\Domain\Voz\DominioVhi10;
use App\Models\Examen;
use App\Models\RespuestaVhi10;

/**
 * VHI-10 de una historia (HC-F4-01): cómo lo escribe la pantalla, cómo se valida y cómo se guarda en
 * vhi10_respuestas. Las preguntas y su dominio vienen de la plantilla, así que quedan versionadas con ella.
 */
final class Vhi10Historia
{
    /** @return array<int, string> pregunta => puntaje, o '' si no se ha respondido */
    public static function formulario(Examen $examen): array
    {
        $guardadas = self::deExamen($examen);
        $formulario = [];

        foreach (range(1, CalculadoraVhi10::PREGUNTAS) as $item) {
            $formulario[$item] = (string) ($guardadas[$item] ?? '');
        }

        return $formulario;
    }

    /** @return array<int, int> */
    public static function deExamen(Examen $examen): array
    {
        return $examen->respuestasVhi10()->pluck('puntaje', 'item')->all();
    }

    /**
     * @param  array<array-key, mixed>  $respuestas
     * @return array{0: array<int, int>, 1: array<string, list<string>>} Válidas, y errores ("vhi10.3")
     */
    public static function validar(array $respuestas): array
    {
        $validas = [];
        $errores = [];

        foreach (range(1, CalculadoraVhi10::PREGUNTAS) as $item) {
            $valor = $respuestas[$item] ?? null;

            if ($valor === null || $valor === '') {
                continue;
            }

            $puntaje = filter_var($valor, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);

            $puntaje !== null && isset(CalculadoraVhi10::ESCALA[$puntaje])
                ? $validas[$item] = $puntaje
                : $errores["vhi10.{$item}"] = ["Elija una respuesta de 0 a 4 en la pregunta {$item} del VHI-10."];
        }

        return [$validas, $errores];
    }

    /**
     * @param  array<int, int>  $validas
     * @return array<string, list<string>>
     */
    public static function faltantes(array $validas): array
    {
        $faltan = [];

        foreach (range(1, CalculadoraVhi10::PREGUNTAS) as $item) {
            if (! isset($validas[$item])) {
                $faltan["vhi10.{$item}"] = ["Falta responder la pregunta {$item} del VHI-10."];
            }
        }

        return $faltan;
    }

    /**
     * Deja guardadas exactamente estas respuestas. Devuelve si cambió algo.
     *
     * @param  array<int, int>  $validas
     */
    public static function guardar(Examen $examen, array $validas): bool
    {
        if (self::deExamen($examen) === $validas) {
            return false;
        }

        $dominios = self::dominios($examen->plantilla()->firstOrFail()->plantilla());
        $examen->respuestasVhi10()->whereNotIn('item', array_keys($validas))->get()->each(fn (RespuestaVhi10 $r) => $r->delete());

        foreach ($validas as $item => $puntaje) {
            $examen->respuestasVhi10()->updateOrCreate(['item' => $item], ['dominio' => $dominios[$item], 'puntaje' => $puntaje]);
        }

        return true;
    }

    /** @return array<int, DominioVhi10> */
    public static function dominios(Plantilla $plantilla): array
    {
        return array_map(fn (array $p) => $p['dominio'], $plantilla->preguntasVhi10());
    }
}
