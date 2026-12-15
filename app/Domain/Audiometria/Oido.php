<?php

namespace App\Domain\Audiometria;

enum Oido: string
{
    case Derecho = 'derecho';
    case Izquierdo = 'izquierdo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Derecho => 'Oído derecho',
            self::Izquierdo => 'Oído izquierdo',
        };
    }
}
