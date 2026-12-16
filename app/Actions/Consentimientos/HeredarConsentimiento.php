<?php

namespace App\Actions\Consentimientos;

use App\Models\Consentimiento;
use App\Models\Orden;

/**
 * Pasa a una orden la firma única del paciente (decisión del 16 de diciembre de 2026): copia lo firmado, con la misma
 * versión del texto, la misma imagen y la misma fecha, para que la orden conserve qué la respalda.
 *
 * No hace nada si la orden ya está firmada, si requiere acompañante (firma el acompañante, en cada orden) o si el
 * paciente no ha firmado la versión vigente de los dos textos. La llaman CrearOrden y RegistrarConsentimiento,
 * dentro de su transacción.
 */
class HeredarConsentimiento
{
    private const COPIADOS = [
        'tipo', 'texto_legal_id', 'firmante', 'firmante_nombre', 'firmante_documento',
        'firma_ruta', 'firma_sha256', 'firmado_en', 'registrado_por',
    ];

    public function __invoke(Orden $orden): void
    {
        if ($orden->requiere_acompanante || $orden->consentimientos()->exists()) {
            return;
        }

        $orden->paciente->firmaVigente()->each(function (Consentimiento $firmado) use ($orden) {
            $copia = new Consentimiento($firmado->only(self::COPIADOS));
            $copia->origen()->associate($firmado);
            $orden->consentimientos()->save($copia);
        });
    }
}
