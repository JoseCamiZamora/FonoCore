<?php

namespace App\Domain\Plantillas;

use App\Domain\Audiometria\Clasificacion;
use App\Domain\Audiometria\Comparacion;
use App\Domain\Audiometria\Interpretacion;

/**
 * Reglas que sugieren la respuesta de un campo de opción (CLAUDE.md, regla 7): el sistema propone, la profesional
 * confirma o elige otra, y al cerrar queda en sugerencias_clinicas si cambió. Las opciones del campo deben ser
 * exactamente los valores que la regla puede sugerir.
 */
enum Sugerencia: string
{
    case ClasificacionDerecho = 'clasificacion_derecho';
    case ClasificacionIzquierdo = 'clasificacion_izquierdo';
    case Interpretacion = 'interpretacion';
    case ComparacionBase = 'comparacion_base';
    case NuevaBase = 'nueva_base';

    /** @return list<string> */
    public function valores(): array
    {
        return match ($this) {
            self::ClasificacionDerecho, self::ClasificacionIzquierdo => array_column(Clasificacion::cases(), 'value'),
            self::Interpretacion => array_column(Interpretacion::cases(), 'value'),
            self::ComparacionBase => array_column(Comparacion::cases(), 'value'),
            self::NuevaBase => ['si', 'no'],
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::ClasificacionDerecho => 'Clasificación del oído derecho',
            self::ClasificacionIzquierdo => 'Clasificación del oído izquierdo',
            self::Interpretacion => 'Interpretación',
            self::ComparacionBase => 'Comparación con la base',
            self::NuevaBase => 'Usar como audiometría base',
        };
    }
}
