<?php

namespace App\Domain\Audiometria;

/** Clasificación de un oído según GATISST (opciones de la historia de SIMEON). */
enum Clasificacion: string
{
    case Normal = 'normal';
    case NormalZonaLenguajeConDescensos = 'normal_zona_lenguaje_con_descensos';
    case FuncionalZonaLenguajeConDescensos = 'funcional_zona_lenguaje_con_descensos';
    case Hipoacusia = 'hipoacusia';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Normal => 'Audición normal',
            self::NormalZonaLenguajeConDescensos => 'Normal para zona de lenguaje, con descensos',
            self::FuncionalZonaLenguajeConDescensos => 'Funcional en zona de lenguaje, con descensos',
            self::Hipoacusia => 'Hipoacusia no especificada',
        };
    }
}
