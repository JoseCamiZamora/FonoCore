<?php

namespace App\Enums;

use App\Models\Catalogos\Afp;
use App\Models\Catalogos\Arl;
use App\Models\Catalogos\CatalogoOficial;
use App\Models\Catalogos\Cie10;
use App\Models\Catalogos\Ciuo08;
use App\Models\Catalogos\Eps;

/**
 * Catálogos oficiales que acepta "php artisan catalogos:importar".
 */
enum CatalogoImportable: string
{
    case Cie10 = 'cie10';
    case Ciuo08 = 'ciuo08';
    case Eps = 'eps';
    case Arl = 'arl';
    case Afp = 'afp';

    /** @return class-string<CatalogoOficial> */
    public function modelo(): string
    {
        return match ($this) {
            self::Cie10 => Cie10::class,
            self::Ciuo08 => Ciuo08::class,
            self::Eps => Eps::class,
            self::Arl => Arl::class,
            self::Afp => Afp::class,
        };
    }

    public function llevaNit(): bool
    {
        return in_array($this, [self::Eps, self::Arl, self::Afp], true);
    }

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
