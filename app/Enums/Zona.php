<?php

namespace App\Enums;

/**
 * Zona de residencia del paciente. Decisión del 10 de diciembre de 2026: solo urbana o rural
 * (SISPRO distingue además "centro poblado", que aquí cuenta como rural).
 */
enum Zona: string
{
    case Urbana = 'urbana';
    case Rural = 'rural';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Urbana => 'Urbana',
            self::Rural => 'Rural',
        };
    }
}
