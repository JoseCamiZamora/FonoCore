<?php

namespace App\Exports;

use RuntimeException;

/**
 * Un Excel que pasaría del máximo de renglones: se detiene antes de llenar la memoria y se pide acotar los filtros
 * (revisión general del 18 de diciembre de 2026: con volumen, una semana de auditoría agotaba 512 MB).
 */
class ExportacionDemasiadoGrande extends RuntimeException
{
    public function __construct(public readonly int $maximo)
    {
        parent::__construct("El archivo pasaría de {$maximo} renglones.");
    }
}
