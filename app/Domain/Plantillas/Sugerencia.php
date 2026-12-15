<?php

namespace App\Domain\Plantillas;

use App\Domain\Audiometria\Clasificacion;
use App\Domain\Audiometria\Comparacion;
use App\Domain\Audiometria\Interpretacion;
use App\Domain\Voz\InterpretacionVhi10;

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
    case InterpretacionVhi10 = 'interpretacion_vhi10';

    /** El componente de donde salen los datos para sugerir; debe ir en la misma plantilla. */
    public function necesita(): Widget
    {
        return $this === self::InterpretacionVhi10 ? Widget::Vhi10 : Widget::Umbrales;
    }

    /** @return list<string> */
    public function valores(): array
    {
        return match ($this) {
            self::ClasificacionDerecho, self::ClasificacionIzquierdo => array_column(Clasificacion::cases(), 'value'),
            self::Interpretacion => array_column(Interpretacion::cases(), 'value'),
            self::ComparacionBase => array_column(Comparacion::cases(), 'value'),
            self::NuevaBase => ['si', 'no'],
            self::InterpretacionVhi10 => array_column(InterpretacionVhi10::cases(), 'value'),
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
            self::InterpretacionVhi10 => 'Interpretación del VHI-10',
        };
    }
}
