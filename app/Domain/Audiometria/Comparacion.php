<?php

namespace App\Domain\Audiometria;

/** Comparación contra la audiometría base (CUAT: cambio temporal; CUAP: cambio permanente). */
enum Comparacion: string
{
    case SinCambios = 'sin_cambios';
    case Cuat = 'cuat';
    case Cuap = 'cuap';
    case NoSeCompara = 'no_se_compara';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SinCambios => 'Sin cambios',
            self::Cuat => 'CUAT: cambio temporal del umbral',
            self::Cuap => 'CUAP: cambio permanente del umbral',
            self::NoSeCompara => 'No se compara',
        };
    }
}
