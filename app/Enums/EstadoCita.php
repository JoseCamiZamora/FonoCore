<?php

namespace App\Enums;

/**
 * Estado de una cita (HC-F2-01). Cómo terminó la atención lo dice el estado de sus exámenes (EstadoExamen).
 */
enum EstadoCita: string
{
    case Programada = 'programada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Programada => 'Programada',
            self::Cancelada => 'Cancelada',
        };
    }
}
