<?php

namespace App\Support\Examenes;

use App\Domain\Plantillas\Plantilla;
use App\Domain\Plantillas\ReglasValidacion;
use App\Domain\Plantillas\Respuestas;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/**
 * Aplica a unas respuestas las reglas de su plantilla (HC-F3-01). Lo usan las Acciones y la pantalla, para que lo
 * que se muestra como pendiente sea exactamente lo que impide cerrar.
 */
final class RevisionRespuestas
{
    /**
     * @param  array<string, mixed>  $respuestas  Ya limpias (Respuestas::limpiar)
     * @return array<string, list<string>> Errores por campo ("reposo_horas", "trabajos_anteriores.0.cargo")
     */
    public static function errores(Plantilla $plantilla, array $respuestas, bool $cierre): array
    {
        $nombres = [];

        foreach ($plantilla->campos as $campo) {
            $nombres[$campo->clave] = $nombres["{$campo->clave}.*"] = "«{$campo->etiqueta}»";
            foreach ($campo->columnas as $columna) {
                $nombres["{$campo->clave}.*.{$columna->clave}"] = "«{$columna->etiqueta}»";
            }
        }

        return Validator::make(
            $respuestas,
            ReglasValidacion::para($plantilla, $respuestas, $cierre),
            ['required' => 'Falta responder: :attribute.'],
            $nombres,
        )->errors()->messages();
    }

    /**
     * Lo que se puede guardar en borrador: todo menos los valores que no son válidos, que se devuelven aparte.
     *
     * @param  array<array-key, mixed>  $respuestas
     * @return array{array<string, mixed>, array<string, list<string>>}
     */
    public static function paraBorrador(Plantilla $plantilla, array $respuestas): array
    {
        $limpias = Respuestas::limpiar($plantilla, $respuestas);
        $errores = self::errores($plantilla, $limpias, cierre: false);

        Arr::forget($limpias, array_keys($errores));

        return [Respuestas::limpiar($plantilla, $limpias), $errores];
    }

    /**
     * Lo que falta o hay que corregir en cada sección para poder cerrar.
     *
     * @param  array<array-key, mixed>  $respuestas
     * @return array<string, array<string, string>> sección => campo => mensaje
     */
    public static function pendientes(Plantilla $plantilla, array $respuestas): array
    {
        $errores = self::errores($plantilla, Respuestas::limpiar($plantilla, $respuestas), cierre: true);
        $pendientes = [];

        foreach (array_keys($plantilla->secciones) as $seccion) {
            $claves = array_map(fn ($campo) => $campo->clave, $plantilla->camposDe($seccion));
            $pendientes[$seccion] = [];

            foreach ($errores as $campo => $mensajes) {
                if (in_array(explode('.', $campo)[0], $claves, true)) {
                    $pendientes[$seccion][$campo] = $mensajes[0];
                }
            }
        }

        return $pendientes;
    }
}
