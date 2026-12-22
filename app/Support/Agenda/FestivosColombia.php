<?php

namespace App\Support\Agenda;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Festivos nacionales de Colombia, calculados para cualquier año (F5-10): los de fecha fija, los que la Ley 51 de 1983
 * pasa al lunes siguiente y los que dependen de la Pascua. Si una ley agrega o quita uno, se cambia aquí.
 */
final class FestivosColombia
{
    /** Mes y día => nombre. No se trasladan. */
    private const FIJOS = [
        '01-01' => 'Año Nuevo',
        '05-01' => 'Día del Trabajo',
        '07-20' => 'Día de la Independencia',
        '08-07' => 'Batalla de Boyacá',
        '12-08' => 'Inmaculada Concepción',
        '12-25' => 'Navidad',
    ];

    /** Mes y día => nombre. Si no caen en lunes, pasan al lunes siguiente. */
    private const TRASLADABLES = [
        '01-06' => 'Reyes Magos',
        '03-19' => 'San José',
        '06-29' => 'San Pedro y San Pablo',
        '08-15' => 'Asunción de la Virgen',
        '10-12' => 'Día de la Diversidad Étnica y Cultural',
        '11-01' => 'Todos los Santos',
        '11-11' => 'Independencia de Cartagena',
    ];

    /** Días desde el Domingo de Pascua => nombre; los tres últimos ya cuentan el traslado al lunes. */
    private const DE_PASCUA = [
        -3 => 'Jueves Santo',
        -2 => 'Viernes Santo',
        43 => 'Ascensión del Señor',
        64 => 'Corpus Christi',
        71 => 'Sagrado Corazón',
    ];

    /** La Ley 2578 de 2026 creó el festivo del 9 de julio, que también pasa al lunes. */
    private const CHIQUINQUIRA_DESDE = 2026;

    /** @var array<int, array<string, string>> */
    private static array $porAnio = [];

    /** Nombre del festivo que cae en esa fecha, o null si no es festivo. */
    public static function nombre(CarbonInterface $fecha): ?string
    {
        return self::delAnio($fecha->year)[$fecha->format('Y-m-d')] ?? null;
    }

    /** @return array<string, string> Fecha (Y-m-d) => nombre, en orden. */
    public static function delAnio(int $anio): array
    {
        return self::$porAnio[$anio] ??= self::calcular($anio);
    }

    /** @return array<string, string> */
    private static function calcular(int $anio): array
    {
        $festivos = [];

        foreach (self::FIJOS as $dia => $nombre) {
            $festivos["{$anio}-{$dia}"] = $nombre;
        }

        $trasladables = self::TRASLADABLES + ($anio >= self::CHIQUINQUIRA_DESDE ? ['07-09' => 'Virgen de Chiquinquirá'] : []);

        foreach ($trasladables as $dia => $nombre) {
            $fecha = CarbonImmutable::parse("{$anio}-{$dia}");
            $lunes = $fecha->isMonday() ? $fecha : $fecha->next(CarbonInterface::MONDAY);
            $festivos[$lunes->format('Y-m-d')] = $nombre;
        }

        foreach (self::DE_PASCUA as $dias => $nombre) {
            $festivos[self::pascua($anio)->addDays($dias)->format('Y-m-d')] = $nombre;
        }

        ksort($festivos);

        return $festivos;
    }

    /** Domingo de Pascua del calendario gregoriano (algoritmo de Meeus, Jones y Butcher). */
    private static function pascua(int $anio): CarbonImmutable
    {
        $a = $anio % 19;
        $b = intdiv($anio, 100);
        $c = $anio % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $n = $h + $l - 7 * $m + 114;

        return CarbonImmutable::parse(sprintf('%04d-%02d-%02d', $anio, intdiv($n, 31), $n % 31 + 1));
    }
}
