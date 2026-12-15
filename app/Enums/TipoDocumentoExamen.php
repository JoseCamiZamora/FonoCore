<?php

namespace App\Enums;

/** Los dos PDF de un examen cerrado (plan §3.8). */
enum TipoDocumentoExamen: string
{
    // Completa y reservada: para el trabajador y el archivo.
    case Historia = 'historia';
    // Para la empresa: sin antecedentes, respuestas ni diagnósticos.
    case Certificado = 'certificado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Historia => 'Historia clínica',
            self::Certificado => 'Certificado para la empresa',
        };
    }
}
