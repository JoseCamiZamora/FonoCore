<?php

namespace App\Domain\Plantillas;

/**
 * Lo único que un campo de la plantilla puede llevar al certificado de la empresa (HC-F5-01; CLAUDE.md, regla 4).
 * Un campo que no lo dice, no sale.
 */
enum DatoCertificado: string
{
    case Resultado = 'resultado';
    case Restricciones = 'restricciones';
}
