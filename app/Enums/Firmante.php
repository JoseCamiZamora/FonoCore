<?php

namespace App\Enums;

/**
 * Quién firma el consentimiento de una orden: el paciente o, si la orden requiere acompañante (menor de edad
 * o marcado por el Registrador), el acompañante (HC-F1-06).
 */
enum Firmante: string
{
    case Paciente = 'paciente';
    case Acompanante = 'acompanante';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Paciente => 'paciente',
            self::Acompanante => 'acompañante',
        };
    }
}
