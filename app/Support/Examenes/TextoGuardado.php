<?php

namespace App\Support\Examenes;

use Carbon\CarbonImmutable;

/**
 * Cuándo se guardó el borrador de una historia, como lo lee la profesional: solo la hora si fue hoy; con la fecha
 * si fue otro día, para que un borrador de hace días no parezca recién guardado.
 */
final class TextoGuardado
{
    public static function de(CarbonImmutable $guardadoEn): string
    {
        $local = $guardadoEn->timezone((string) config('app.timezone'));

        return $local->isToday()
            ? 'Guardado a las '.$local->format('H:i')
            : 'Guardado el '.$local->format('d/m/Y').' a las '.$local->format('H:i');
    }
}
