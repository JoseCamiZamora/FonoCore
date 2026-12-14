<?php

namespace App\Support\Agenda;

use Carbon\CarbonImmutable;

/**
 * Bloque de la agenda: la hora de una cita posible.
 */
final readonly class Bloque
{
    public function __construct(
        public CarbonImmutable $inicio,
        public CarbonImmutable $fin,
    ) {}

    public function seCruzaCon(CarbonImmutable $inicio, CarbonImmutable $fin): bool
    {
        return $this->inicio < $fin && $this->fin > $inicio;
    }

    /**
     * Divide un espacio en bloques seguidos. Si al final sobra un rato menor que un bloque, no se usa.
     *
     * @return list<self>
     */
    public static function dividir(CarbonImmutable $inicio, CarbonImmutable $fin, int $minutos): array
    {
        $bloques = [];

        if ($minutos < 1) {
            return $bloques;
        }

        for ($desde = $inicio; ($hasta = $desde->addMinutes($minutos)) <= $fin; $desde = $hasta) {
            $bloques[] = new self($desde, $hasta);
        }

        return $bloques;
    }
}
