<?php

namespace App\Enums;

/**
 * Estados del examen y sus transiciones (plan §3.6, CLAUDE.md §5).
 *
 * Asignado → En proceso → Cerrado. Desde Asignado también: No se presentó, Cancelado o Aplazado.
 * Aplazado y No se presentó vuelven a Asignado con una cita nueva (lo segundo, decisión del 14 de diciembre de
 * 2026) o se cancelan si ya no se harán. En proceso puede pasar a Cancelado. Cerrado y Cancelado son finales.
 */
enum EstadoExamen: string
{
    case Asignado = 'asignado';
    case EnProceso = 'en_proceso';
    case Cerrado = 'cerrado';
    case NoSePresento = 'no_se_presento';
    case Cancelado = 'cancelado';
    case Aplazado = 'aplazado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Asignado => 'Asignado',
            self::EnProceso => 'En proceso',
            self::Cerrado => 'Cerrado',
            self::NoSePresento => 'No se presentó',
            self::Cancelado => 'Cancelado',
            self::Aplazado => 'Aplazado',
        };
    }

    /**
     * @return list<self>
     */
    public function siguientes(): array
    {
        return match ($this) {
            self::Asignado => [self::EnProceso, self::NoSePresento, self::Cancelado, self::Aplazado],
            self::EnProceso => [self::Cerrado, self::Cancelado],
            self::Aplazado, self::NoSePresento => [self::Asignado, self::Cancelado],
            self::Cerrado, self::Cancelado => [],
        };
    }

    public function puedeTransicionarA(self $destino): bool
    {
        return in_array($destino, $this->siguientes(), true);
    }

    public function esFinal(): bool
    {
        return $this->siguientes() === [];
    }
}
