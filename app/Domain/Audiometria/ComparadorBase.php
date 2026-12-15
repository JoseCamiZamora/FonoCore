<?php

namespace App\Domain\Audiometria;

/**
 * Compara la audiometría actual con la base del trabajador (plan §3.7; decisión del 14 de diciembre de 2026):
 *
 * - Sin base: no se compara, y esta se propone como base.
 * - Un cambio (empeora) de cambio_significativo_db o más en alguna frecuencia de comparación: la primera vez es CUAT.
 * - Si esta es la audiometría de confirmación y el cambio sigue: CUAP, y se propone como nueva base.
 */
final class ComparadorBase
{
    /**
     * @return array{comparacion: Comparacion, cambios: list<array{oido: Oido, frecuencia: int, base: int, actual: int, diferencia: int}>, proponerComoBase: bool, detalle: string}
     */
    public static function comparar(Audiometria $actual, ?Audiometria $base, Parametros $p, bool $esConfirmacion): array
    {
        if ($base === null) {
            return ['comparacion' => Comparacion::NoSeCompara, 'cambios' => [], 'proponerComoBase' => true, 'detalle' => 'El trabajador no tiene audiometría base: esta puede serlo.'];
        }

        $cambios = [];
        foreach (Oido::cases() as $oido) {
            foreach ($p->frecuenciasComparacion as $frecuencia) {
                $antes = $base->db($oido, $frecuencia);
                $ahora = $actual->db($oido, $frecuencia);

                if ($antes !== null && $ahora !== null && $ahora - $antes >= $p->cambioSignificativo) {
                    $cambios[] = ['oido' => $oido, 'frecuencia' => $frecuencia, 'base' => $antes, 'actual' => $ahora, 'diferencia' => $ahora - $antes];
                }
            }
        }

        if ($cambios === []) {
            return ['comparacion' => Comparacion::SinCambios, 'cambios' => [], 'proponerComoBase' => false, 'detalle' => 'Ningún cambio de '.Escalas::numero($p->cambioSignificativo).' dB o más frente a la base.'];
        }

        $donde = implode('; ', array_map(fn (array $c) => $actual->sinRespuesta($c['oido'], $c['frecuencia'])
            ? "{$c['oido']->etiqueta()} {$c['frecuencia']} Hz sin respuesta (base {$c['base']} dB)"
            : "{$c['oido']->etiqueta()} {$c['frecuencia']} Hz +{$c['diferencia']} dB", $cambios));

        return $esConfirmacion
            ? ['comparacion' => Comparacion::Cuap, 'cambios' => $cambios, 'proponerComoBase' => true, 'detalle' => "La confirmación mantiene el cambio: {$donde}."]
            : ['comparacion' => Comparacion::Cuat, 'cambios' => $cambios, 'proponerComoBase' => false, 'detalle' => "Cambio frente a la base: {$donde}. Confirme con otra audiometría después de reposo auditivo."];
    }
}
