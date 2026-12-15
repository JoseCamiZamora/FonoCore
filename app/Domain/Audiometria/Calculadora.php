<?php

namespace App\Domain\Audiometria;

/**
 * Todos los cálculos de una audiometría juntos, como los muestra la historia y los comprueban los casos de
 * tests/Fixtures/audiometria. Cada resultado trae su detalle, para que la profesional vea de dónde salió.
 */
final class Calculadora
{
    /**
     * @return array{
     *     oidos: array<string, array{pta: float|null, sal: Grado|null, eli: Grado|null, larsen: array{grado: string, detalle: string}|null, clasificacion: array{clasificacion: Clasificacion, detalle: string}|null}>,
     *     interpretacion: Interpretacion|null,
     *     comparacion: array{comparacion: Comparacion, cambios: list<array{oido: Oido, frecuencia: int, base: int, actual: int, diferencia: int}>, proponerComoBase: bool, detalle: string},
     *     simulados: bool,
     * }
     */
    public static function calcular(Audiometria $actual, ?Audiometria $base, Parametros $p, ?int $edad, ?string $sexo, bool $esConfirmacion = false): array
    {
        $oidos = [];

        foreach (Oido::cases() as $oido) {
            $oidos[$oido->value] = [
                'pta' => Escalas::pta($actual, $oido, $p),
                'sal' => Escalas::sal($actual, $oido, $p),
                'eli' => Escalas::eli($actual, $oido, $p, $edad, $sexo),
                'larsen' => Escalas::larsen($actual, $oido, $p),
                'clasificacion' => ClasificadorGatisst::oido($actual, $oido, $p),
            ];
        }

        return [
            'oidos' => $oidos,
            'interpretacion' => ClasificadorGatisst::interpretacion(
                $oidos[Oido::Derecho->value]['clasificacion']['clasificacion'] ?? null,
                $oidos[Oido::Izquierdo->value]['clasificacion']['clasificacion'] ?? null,
            ),
            'comparacion' => ComparadorBase::comparar($actual, $base, $p, $esConfirmacion),
            'simulados' => $p->simulados,
        ];
    }
}
