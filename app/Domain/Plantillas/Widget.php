<?php

namespace App\Domain\Plantillas;

/**
 * Componentes propios que una plantilla pone en un bloque (plan §3.4), además de sus campos. Sus datos no van en
 * examenes.respuestas: el audiómetro en examenes.equipo_id y los umbrales en audiometria_umbrales (HC-F3-03).
 * Cada uno va una sola vez por plantilla.
 */
enum Widget: string
{
    case Equipo = 'equipo';
    case Umbrales = 'umbrales';
    case ResultadosAudiometria = 'resultados_audiometria';
    case ComparacionBase = 'comparacion_base';

    /** Necesita los umbrales en la misma plantilla. */
    public function necesitaUmbrales(): bool
    {
        return $this === self::ResultadosAudiometria || $this === self::ComparacionBase;
    }
}
