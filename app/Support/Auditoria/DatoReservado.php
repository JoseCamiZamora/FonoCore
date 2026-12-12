<?php

namespace App\Support\Auditoria;

use OwenIt\Auditing\Contracts\AttributeRedactor;

/**
 * Oculta en la auditoría el valor de un dato sensible (Ley 1581 de 2012): queda constancia de que
 * alguien lo cambió y cuándo, pero no del valor. El Super admin ve la auditoría y no debe conocerlo.
 */
class DatoReservado implements AttributeRedactor
{
    public const TEXTO = '[dato reservado]';

    public static function redact($value): string
    {
        return self::TEXTO;
    }
}
