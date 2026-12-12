<?php

namespace App\Enums;

/**
 * Modalidad de atención de la orden. SIMEON tiene intramural, extramural y telesalud, pero el piloto solo
 * atiende intramural (CLAUDE.md §7; decisión del 11 de diciembre de 2026). Para sumar otra se agrega aquí
 * y se amplía el CHECK ordenes_modalidad_check con una migración nueva.
 */
enum Modalidad: string
{
    case Intramural = 'intramural';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Intramural => 'Intramural',
        };
    }
}
