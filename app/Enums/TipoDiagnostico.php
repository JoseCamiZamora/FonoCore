<?php

namespace App\Enums;

/** Tipo de un diagnóstico (opciones de la historia de SIMEON; HC-F3-04). */
enum TipoDiagnostico: string
{
    case ImpresionDiagnostica = 'impresion_diagnostica';
    case ConfirmadoNuevo = 'confirmado_nuevo';
    case ConfirmadoRepetido = 'confirmado_repetido';

    public function etiqueta(): string
    {
        return match ($this) {
            self::ImpresionDiagnostica => 'Impresión diagnóstica',
            self::ConfirmadoNuevo => 'Confirmado nuevo',
            self::ConfirmadoRepetido => 'Confirmado repetido',
        };
    }
}
