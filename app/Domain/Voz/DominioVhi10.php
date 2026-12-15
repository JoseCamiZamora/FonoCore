<?php

namespace App\Domain\Voz;

/** Dominio de cada pregunta del VHI-10. */
enum DominioVhi10: string
{
    case Funcional = 'funcional';
    case Fisico = 'fisico';
    case Emocional = 'emocional';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Funcional => 'Funcional',
            self::Fisico => 'Físico',
            self::Emocional => 'Emocional',
        };
    }
}
