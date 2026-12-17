<?php

namespace App\Support\Documentos;

use App\Domain\Plantillas\Campo;
use App\Domain\Plantillas\DatoCertificado;
use App\Domain\Plantillas\TipoCampo;
use App\Domain\Plantillas\Widget;
use App\Domain\Voz\DominioVhi10;
use App\Models\Examen;
use App\Models\SugerenciaClinica;

/**
 * Las respuestas de una historia cerrada, agrupadas como se imprimen (HC-F5-01): los antecedentes en dos renglones
 * (positivos y negativos), los datos cortos en tabla, los textos largos aparte y las filas en su propia tabla. Lo que
 * no se respondió va junto en un renglón, para que conste sin llenar la hoja de casillas vacías.
 *
 * @phpstan-type Par array{etiqueta: string, valor: string}
 * @phpstan-type Grupos array{
 *     positivos: list<string>, negativos: list<string>, cortos: list<Par>, largos: list<Par>, vacios: list<string>,
 *     tablas: list<array{etiqueta: string, columnas: list<string>, filas: list<list<string>>}>,
 * }
 * @phpstan-type Bloque array{
 *     titulo: string|null, widget: Widget|null, preguntas: array<int, array{texto: string, dominio: DominioVhi10}>,
 *     positivos: list<string>, negativos: list<string>, cortos: list<Par>, largos: list<Par>, vacios: list<string>,
 *     tablas: list<array{etiqueta: string, columnas: list<string>, filas: list<list<string>>}>,
 * }
 */
final class ContenidoHistoria
{
    /** Desde cuántos caracteres una respuesta corta deja de caber bien en la tabla. */
    private const LARGO = 60;

    private const VACIO = '—';

    /** @return list<array{titulo: string, bloques: list<Bloque>}> */
    public static function secciones(Examen $examen): array
    {
        $respuestas = $examen->respuestas ?? [];
        $sugeridas = $examen->sugerencias->mapWithKeys(fn (SugerenciaClinica $s) => [$s->regla => $s->sugerido])->all();
        $secciones = [];

        foreach ($examen->plantilla?->plantilla()->secciones ?? [] as $seccion) {
            $bloques = [];

            foreach ($seccion['bloques'] as $bloque) {
                $campos = array_filter($bloque['campos'], fn (Campo $c) => $c->impreso && $c->aplica($respuestas));
                $bloques[] = ['titulo' => $bloque['titulo'], 'widget' => $bloque['widget'], 'preguntas' => $bloque['preguntas']]
                    + self::agrupar($campos, $respuestas, $sugeridas);
            }

            $secciones[] = ['titulo' => $seccion['titulo'], 'bloques' => $bloques];
        }

        return $secciones;
    }

    /**
     * @param  array<int, Campo>  $campos
     * @param  array<string, mixed>  $respuestas
     * @param  array<string, string|null>  $sugeridas
     * @return Grupos
     */
    private static function agrupar(array $campos, array $respuestas, array $sugeridas): array
    {
        $positivos = $negativos = $cortos = $largos = $vacios = $tablas = [];

        foreach ($campos as $campo) {
            $valor = $respuestas[$campo->clave] ?? null;

            if ($campo->tipo === TipoCampo::Filas) {
                $tablas[] = self::tabla($campo, is_array($valor) ? $valor : []);
            } elseif ($campo->enBotones && $valor === 'positivo') {
                $positivos[] = $campo->etiqueta;
            } elseif ($campo->enBotones && $valor === 'negativo') {
                $negativos[] = $campo->etiqueta;
            } elseif ($campo->texto($valor) === null && $campo->certificado !== DatoCertificado::Restricciones) {
                $vacios[] = $campo->etiqueta;
            } else {
                $texto = self::texto($campo, $valor, $sugeridas);
                $par = ['etiqueta' => $campo->etiqueta, 'valor' => $texto];
                $campo->tipo === TipoCampo::TextoLargo || mb_strlen($texto) > self::LARGO ? $largos[] = $par : $cortos[] = $par;
            }
        }

        return compact('positivos', 'negativos', 'cortos', 'largos', 'vacios', 'tablas');
    }

    /** @param  array<string, string|null>  $sugeridas */
    private static function texto(Campo $campo, mixed $valor, array $sugeridas): string
    {
        $texto = $campo->texto($valor) ?? 'Ninguna.'; // Solo las restricciones llegan vacías.
        $sugerida = $campo->sugerencia === null ? null : ($sugeridas[$campo->sugerencia->value] ?? null);

        // CLAUDE.md, regla 7: queda escrito si la profesional cambió lo que sugirió el sistema.
        return $sugerida === null || $sugerida === $valor ? $texto : "{$texto} (el sistema sugirió: {$campo->texto($sugerida)})";
    }

    /**
     * @param  array<array-key, mixed>  $filas
     * @return array{etiqueta: string, columnas: list<string>, filas: list<list<string>>}
     */
    private static function tabla(Campo $campo, array $filas): array
    {
        $celdas = fn (mixed $fila) => array_map(fn (Campo $c) => $c->texto(((array) $fila)[$c->clave] ?? null) ?? self::VACIO, $campo->columnas);

        return [
            'etiqueta' => $campo->etiqueta,
            'columnas' => array_map(fn (Campo $c) => $c->etiqueta, $campo->columnas),
            'filas' => array_map($celdas, array_values($filas)),
        ];
    }
}
