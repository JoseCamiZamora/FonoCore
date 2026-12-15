<?php

namespace App\Domain\Plantillas;

/** El resultado de la evaluación como lo ve la empresa, sin detalle clínico. */
enum ResultadoCertificado: string
{
    case Normal = 'normal';
    case Anormal = 'anormal';
    case NoConcluyente = 'no_concluyente';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Anormal => 'Anormal',
            self::NoConcluyente => 'No concluyente',
        };
    }
}
