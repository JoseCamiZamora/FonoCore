<?php

namespace App\Support\Agenda;

use App\Models\Cita;
use App\Models\Disponibilidad;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Horas en que se puede poner una cita (HC-F2-01): bloques de los espacios publicados por la profesional que
 * no han empezado y no se cruzan con otra cita programada.
 */
final class BloquesLibres
{
    /**
     * @param  Cita|null  $moviendo  Cita que se está cambiando de hora: la suya no cuenta como ocupada.
     * @return Collection<int, Bloque>
     */
    public static function de(Profesional $profesional, CarbonImmutable $desde, CarbonImmutable $hasta, ?Cita $moviendo = null): Collection
    {
        $citas = Cita::programadas()
            ->where('profesional_id', $profesional->id)
            ->when($moviendo, fn ($q) => $q->whereKeyNot($moviendo?->id))
            ->entre($desde, $hasta)
            ->get();

        return Disponibilidad::where('profesional_id', $profesional->id)
            ->entre($desde, $hasta)
            ->orderBy('inicio')
            ->get()
            ->toBase()
            ->flatMap(fn (Disponibilidad $d) => Bloque::dividir($d->inicio, $d->fin, $d->duracion_minutos))
            ->filter(fn (Bloque $b) => $b->inicio->isFuture()
                && $b->inicio >= $desde
                && $b->fin <= $hasta
                && ! $citas->contains(fn (Cita $c) => $b->seCruzaCon($c->inicio, $c->fin)))
            ->values();
    }

    /**
     * El bloque libre que empieza exactamente a esa hora, o null si ya no está libre.
     */
    public static function queEmpieza(Profesional $profesional, CarbonImmutable $inicio, ?Cita $moviendo = null): ?Bloque
    {
        return self::de($profesional, $inicio->startOfDay(), $inicio->endOfDay(), $moviendo)
            ->first(fn (Bloque $b) => $b->inicio->equalTo($inicio));
    }
}
