<?php

namespace App\Enums;

/** Origen de un diagnóstico (opciones de la historia de SIMEON; HC-F3-04). */
enum OrigenDiagnostico: string
{
    case Comun = 'comun';
    case Laboral = 'laboral';
    case AccidenteTrabajo = 'accidente_trabajo';
    case AccidenteComun = 'accidente_comun';
    case NoAplica = 'no_aplica';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Comun => 'Común',
            self::Laboral => 'Laboral',
            self::AccidenteTrabajo => 'Accidente de trabajo',
            self::AccidenteComun => 'Accidente común',
            self::NoAplica => 'No aplica',
        };
    }
}
