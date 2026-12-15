<?php

namespace App\Domain\Voz;

enum InterpretacionVhi10: string
{
    case DentroDeLoEsperado = 'dentro_de_lo_esperado';
    case PorEncimaDelCorte = 'por_encima_del_corte';
}
