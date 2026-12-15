<?php

namespace App\Support\Examenes;

use App\Domain\Audiometria\Parametros;
use App\Domain\Voz\ParametrosVhi10;

/** Lee los parámetros clínicos de config/clinico.php para las clases de dominio, que no leen la configuración. */
final class ParametrosClinicos
{
    public static function audiometria(): Parametros
    {
        return Parametros::desde((array) config('clinico.audiometria'));
    }

    public static function vhi10(): ParametrosVhi10
    {
        return ParametrosVhi10::desde((array) config('clinico.vhi10'));
    }
}
