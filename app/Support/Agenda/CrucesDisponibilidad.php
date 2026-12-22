<?php

namespace App\Support\Agenda;

use App\Models\Disponibilidad;
use App\Models\Profesional;
use Carbon\CarbonImmutable;

/**
 * Separa los espacios que se pueden publicar de los que se cruzan con otro ya publicado (F5-10). Lo usan la Acción,
 * al publicar, y la pantalla, para decir antes qué días se van a saltar.
 */
final class CrucesDisponibilidad
{
    /** Fechas que se nombran en un mensaje; de las demás se dice cuántas son. */
    private const FECHAS_EN_MENSAJE = 6;

    /**
     * @param  non-empty-list<array{inicio: CarbonImmutable, fin: CarbonImmutable, duracion_minutos: int}>  $espacios  En orden de fecha.
     * @return array{libres: list<array{inicio: CarbonImmutable, fin: CarbonImmutable, duracion_minutos: int}>, cruzados: list<CarbonImmutable>}
     */
    public static function separar(Profesional $profesional, array $espacios): array
    {
        // Una sola consulta para todo el rango: al repetir pueden ser más de cien espacios.
        $publicados = Disponibilidad::where('profesional_id', $profesional->id)
            ->entre($espacios[0]['inicio'], $espacios[count($espacios) - 1]['fin'])
            ->get();

        $libres = $cruzados = [];

        foreach ($espacios as $espacio) {
            if ($publicados->contains(fn (Disponibilidad $d) => $d->inicio < $espacio['fin'] && $d->fin > $espacio['inicio'])) {
                $cruzados[] = $espacio['inicio'];
            } else {
                $libres[] = $espacio;
            }
        }

        return ['libres' => $libres, 'cruzados' => $cruzados];
    }

    /** @param  list<CarbonImmutable>  $fechas */
    public static function enumerar(array $fechas): string
    {
        $nombradas = implode(', ', array_map(fn (CarbonImmutable $f) => $f->format('d/m/Y'), array_slice($fechas, 0, self::FECHAS_EN_MENSAJE)));
        $demas = count($fechas) - self::FECHAS_EN_MENSAJE;

        return $demas > 0 ? "{$nombradas} y {$demas} más" : $nombradas;
    }
}
