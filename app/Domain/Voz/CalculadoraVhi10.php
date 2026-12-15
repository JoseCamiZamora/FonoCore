<?php

namespace App\Domain\Voz;

use InvalidArgumentException;

/**
 * Puntaje del VHI-10 (plan §3.7): 10 preguntas de 0 (nunca) a 4 (siempre), total de 0 a 40 y por dominio. Solo se
 * interpreta cuando están las 10 respuestas: un total parcial no dice nada.
 *
 * @phpstan-type Resultado array{
 *     total: int,
 *     respondidas: int,
 *     dominios: array<string, array{puntaje: int, maximo: int}>,
 *     interpretacion: InterpretacionVhi10|null,
 *     detalle: string,
 * }
 */
final class CalculadoraVhi10
{
    public const PREGUNTAS = 10;

    public const MAXIMO = 40;

    /** Puntaje => respuesta. */
    public const ESCALA = [0 => 'Nunca', 1 => 'Casi nunca', 2 => 'A veces', 3 => 'Casi siempre', 4 => 'Siempre'];

    /**
     * @param  array<int, int>  $puntajes  pregunta (1 a 10) => puntaje; las que faltan no van
     * @param  array<int, DominioVhi10>  $dominios  pregunta (1 a 10) => dominio
     * @return Resultado
     */
    public static function calcular(array $puntajes, array $dominios, ParametrosVhi10 $p): array
    {
        if (array_keys($dominios) !== range(1, self::PREGUNTAS)) {
            throw new InvalidArgumentException('El VHI-10 tiene 10 preguntas, numeradas de 1 a 10.');
        }

        foreach ($puntajes as $pregunta => $puntaje) {
            if (! isset($dominios[$pregunta], self::ESCALA[$puntaje])) {
                throw new InvalidArgumentException("Respuesta no válida en la pregunta {$pregunta} del VHI-10.");
            }
        }

        $porDominio = [];
        foreach (DominioVhi10::cases() as $dominio) {
            $suyas = array_filter($dominios, fn (DominioVhi10 $d) => $d === $dominio);
            $porDominio[$dominio->value] = [
                'puntaje' => array_sum(array_intersect_key($puntajes, $suyas)),
                'maximo' => count($suyas) * max(array_keys(self::ESCALA)),
            ];
        }

        $total = array_sum($puntajes);
        $faltan = self::PREGUNTAS - count($puntajes);

        return [
            'total' => $total,
            'respondidas' => count($puntajes),
            'dominios' => $porDominio,
            'interpretacion' => match (true) {
                $faltan > 0 => null,
                $total > $p->corte => InterpretacionVhi10::PorEncimaDelCorte,
                default => InterpretacionVhi10::DentroDeLoEsperado,
            },
            'detalle' => match (true) {
                $faltan === 1 => 'Falta 1 respuesta para sugerir.',
                $faltan > 1 => "Faltan {$faltan} respuestas para sugerir.",
                default => "{$total} de ".self::MAXIMO." puntos; el corte es más de {$p->corte}.",
            },
        ];
    }
}
