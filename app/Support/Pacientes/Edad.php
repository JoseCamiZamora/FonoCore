<?php

namespace App\Support\Pacientes;

use DateTimeInterface;

/**
 * Edad cumplida en años, calculada en el servidor (HC-F1-04).
 *
 * Se cuenta por año, mes y día (no por días transcurridos), así que el cumpleaños de hoy ya cuenta.
 * Quien nació un 29 de febrero cumple años el 1 de marzo en los años que no son bisiestos.
 */
final class Edad
{
    public static function enAnios(DateTimeInterface $nacimiento, DateTimeInterface $hoy): int
    {
        $anios = (int) $hoy->format('Y') - (int) $nacimiento->format('Y');

        if ($hoy->format('md') < $nacimiento->format('md')) {
            $anios--;
        }

        return max(0, $anios);
    }
}
