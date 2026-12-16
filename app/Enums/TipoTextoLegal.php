<?php

namespace App\Enums;

/**
 * Documentos que firma el paciente una vez, o su acompañante en cada orden (HC-F1-06): el consentimiento informado del examen y la
 * autorización de tratamiento de datos personales (Ley 1581 de 2012). Sin los dos no se atiende al paciente.
 */
enum TipoTextoLegal: string
{
    case ConsentimientoExamen = 'consentimiento_examen';
    case AutorizacionDatos = 'autorizacion_datos';

    public function etiqueta(): string
    {
        return match ($this) {
            self::ConsentimientoExamen => 'Consentimiento informado',
            self::AutorizacionDatos => 'Autorización de tratamiento de datos',
        };
    }
}
