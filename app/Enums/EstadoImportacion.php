<?php

namespace App\Enums;

/**
 * Estado de una importación de pacientes desde Excel (HC-F1-07).
 */
enum EstadoImportacion: string
{
    case Pendiente = 'pendiente';
    case Procesando = 'procesando';
    case Terminada = 'terminada';
    case Fallida = 'fallida';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'En espera',
            self::Procesando => 'Importando',
            self::Terminada => 'Terminada',
            self::Fallida => 'Falló',
        };
    }

    public function enCurso(): bool
    {
        return in_array($this, [self::Pendiente, self::Procesando], true);
    }
}
