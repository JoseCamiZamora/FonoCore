<?php

namespace App\Support\Agenda;

use App\Models\Disponibilidad;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Lo que resultó de publicar disponibilidad (F5-10): los espacios creados y, al repetir, los días que se saltaron
 * porque ya tenían horas que se cruzaban.
 */
final readonly class Publicacion
{
    /**
     * @param  Collection<int, Disponibilidad>  $espacios
     * @param  list<CarbonImmutable>  $saltados
     */
    public function __construct(public Collection $espacios, public array $saltados) {}
}
