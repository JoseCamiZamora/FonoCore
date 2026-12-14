<?php

namespace App\Enums;

/**
 * Estado de una cita (HC-F2-01). Incumplida: el trabajador no se presentó (HC-F2-02). Cómo terminó la atención lo dice el estado de sus exámenes (EstadoExamen).
 */
enum EstadoCita: string
{
    case Programada = 'programada';
    case Cancelada = 'cancelada';
    case Incumplida = 'incumplida';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Programada => 'Programada',
            self::Cancelada => 'Cancelada',
            self::Incumplida => 'No se presentó',
        };
    }
}
