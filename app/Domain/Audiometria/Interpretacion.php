<?php

namespace App\Domain\Audiometria;

enum Interpretacion: string
{
    case NormalBilateral = 'normal_bilateral';
    case DescensoUnilateral = 'descenso_unilateral';
    case DescensoBilateral = 'descenso_bilateral';

    public function etiqueta(): string
    {
        return match ($this) {
            self::NormalBilateral => 'Normal bilateral',
            self::DescensoUnilateral => 'Descenso unilateral',
            self::DescensoBilateral => 'Descenso bilateral',
        };
    }
}
