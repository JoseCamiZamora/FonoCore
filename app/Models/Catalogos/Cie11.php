<?php

namespace App\Models\Catalogos;

/**
 * Clasificación Internacional de Enfermedades, 11.ª revisión (OMS, linealización MMS en español).
 * Diagnóstico principal; durante la transición de la Res. 1442 de 2024 va junto a su código CIE-10.
 *
 * Licencia de la OMS (CC BY-ND 3.0 IGO): código, título y URI se guardan tal como los publica la OMS.
 */
class Cie11 extends CatalogoOficial
{
    protected $table = 'cie11';

    protected $fillable = ['codigo', 'nombre', 'uri', 'capitulo', 'es_hoja', 'es_residual', 'activo'];

    protected function casts(): array
    {
        return parent::casts() + [
            'es_hoja' => 'boolean',
            'es_residual' => 'boolean',
        ];
    }
}
